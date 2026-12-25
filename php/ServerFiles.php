<?php

declare(strict_types=1);

namespace Config;

use Pterodactyl\Contracts\Files\WritesFileContents;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Http\Server\FileSizeTooLargeException;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\FilesClient;

/** The files of one server, through its node. */
final class ServerFiles
{
    /** So many folders are looked into for one page at most. */
    private const int MOST = 60;

    private readonly FilesClient $files;

    /** @var array<string, array<string, bool>> folder => name => is it a folder */
    private array $seen = [];

    public function __construct(private readonly Server $server)
    {
        $this->files = Daemon::server($server)->files();
    }

    /** @return array<string, bool> name => is it a folder; empty when the folder is not there */
    private function in(string $folder): array
    {
        if (isset($this->seen[$folder]) || count($this->seen) >= self::MOST) {
            return $this->seen[$folder] ?? [];
        }
        $all = [];
        try {
            Listing::each($this->server, '/'.$folder, function (array $file) use (&$all): void {
                $all[$file['name']] = ! ($file['file'] ?? true);
            });
        } catch (DaemonConnectionException $problem) {
            if (! $this->missing($problem, $folder)) {
                throw $problem;
            }
        }

        // A write that broke off between its two steps left only the file it had moved away. It goes back.
        foreach (array_keys($all) as $name) {
            $name = (string) $name;
            if (str_ends_with($name, '.byp-old') && ! isset($all[$was = substr($name, 0, -8)])) {
                $this->files->renameFiles('/', [['from' => ltrim("$folder/$name", '/'), 'to' => ltrim("$folder/$was", '/')]]);
                $all[$was] = $all[$name];
                unset($all[$name]);
            }
        }

        return $this->seen[$folder] = $all;
    }

    /**
     * Files (or folders) that are there and look like one of the paths. "*" stands for one name.
     *
     * @param  list<string>  $patterns
     * @return list<string>
     */
    public function like(array $patterns, bool $folders = false): array
    {
        $all = [];
        foreach ($patterns as $pattern) {
            $parts = explode('/', $pattern);
            $last = array_pop($parts);
            $places = [''];
            foreach ($parts as $part) {
                $places = array_merge(...array_map(fn (string $place): array => $this->named($place, $part, true), $places));
                $places = array_slice($places, 0, 10);
            }
            foreach ($places as $place) {
                $all = [...$all, ...$this->named($place, $last, $folders)];
            }
        }

        return array_slice(array_values(array_unique($all)), 0, 12);
    }

    public function has(string $path): bool
    {
        return $this->like([$path]) !== [];
    }

    /** @return list<string> */
    private function named(string $place, string $pattern, bool $folders): array
    {
        $all = [];
        foreach ($this->in($place) as $name => $folder) {
            if ($folder === $folders && preg_match('~^'.str_replace('\*', '.+', preg_quote($pattern, '~')).'$~Du', (string) $name)) {
                $all[] = ltrim("$place/$name", '/');
            }
        }

        return $all;
    }

    /** @throws Refused gone or large */
    public function read(string $path): string
    {
        try {
            return $this->files->getContent('/'.$path, Document::LARGEST);
        } catch (FileSizeTooLargeException) {
            throw new Refused('large');
        } catch (DaemonConnectionException $problem) {
            throw $this->missing($problem, $path) ? new Refused('gone', status: 404) : $problem;
        }
    }

    /** Wings 1.13 answers 500, not 404, for a file or folder that is not there. The folder above says whether it is. */
    private function missing(DaemonConnectionException $problem, string $path): bool
    {
        if ($problem->getStatusCode() !== 500 || $path === '') {
            return in_array($problem->getStatusCode(), [400, 404], true);
        }
        // Looked anew: it may have been listed before it was deleted.
        $this->seen = [];
        $above = dirname($path);

        return ! array_key_exists(basename($path), $this->in($above === '.' ? '' : $above));
    }

    /**
     * Never leaves a cut file: the new one is written beside the old one, measured, and only then takes its place.
     * The panel's activity log says that it was written.
     *
     * @param  string|null  $expect  what the file is thought to hold: when it holds something else by then, nothing is written
     *
     * @throws Refused disk_full or changed
     */
    public function write(string $path, string $bytes, ?string $expect = null): void
    {
        // Puts back what a write that broke off left behind, before anything is measured.
        $this->seen = [];
        $this->in(dirname($path) === '.' ? '' : dirname($path));
        $there = $this->entry($path);
        // A link to a file elsewhere has to stay a link.
        if ($there['symlink'] ?? false) {
            app(WritesFileContents::class)->write($this->server, '/'.$path, $bytes);
            $this->seen = [];

            return;
        }
        $new = "$path.byp-new";
        $old = "$path.byp-old";
        try {
            $this->files->putContent('/'.$new, $bytes);
        } catch (DaemonConnectionException) {
            // A full disk answers like any other fault. Whether the node still answers is seen by asking for the size.
        }
        if (($this->entry($new)['size'] ?? null) !== strlen($bytes)) {
            rescue(fn () => $this->files->deleteFiles('/', [$new]), report: false);
            throw new Refused('disk_full', status: 507);
        }
        // The last look before the old one is moved away: the game or a person may have written meanwhile.
        if ($expect !== null && ($there === null ? '' : $this->files->getContent('/'.$path, Document::LARGEST)) !== $expect) {
            rescue(fn () => $this->files->deleteFiles('/', [$new]), report: false);
            throw new Refused('changed', status: 409);
        }
        if ($there !== null) {
            rescue(fn () => $this->files->deleteFiles('/', [$old]), report: false);
            $this->files->renameFiles('/', [['from' => $path, 'to' => $old]]);
        }
        try {
            $this->files->renameFiles('/', [['from' => $new, 'to' => $path]]);
        } catch (DaemonConnectionException $problem) {
            if ($there !== null) {
                $this->files->renameFiles('/', [['from' => $old, 'to' => $path]]);
            }
            throw $problem;
        }
        if ($there !== null) {
            rescue(fn () => $this->files->deleteFiles('/', [$old]), report: false);
        }
        Activity::event('server:file.write')->subject($this->server)->property('file', '/'.$path)->log();
        $this->seen = [];
    }

    /** @return array<string, mixed>|null what the node says about one file; null when it is not there */
    private function entry(string $path): ?array
    {
        $found = null;
        $folder = dirname($path);
        try {
            Listing::each($this->server, $folder === '.' ? '/' : "/$folder", function (array $file) use (&$found, $path): void {
                if ($file['name'] === basename($path)) {
                    $found = $file;
                }
            });
        } catch (DaemonConnectionException $problem) {
            if (! $this->missing($problem, $folder === '.' ? '' : $folder)) {
                throw $problem;
            }
        }

        return $found;
    }

    public function remove(string $path): void
    {
        $this->files->deleteFiles('/', [$path]);
        $this->seen = [];
    }
}
