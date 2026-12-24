<?php

declare(strict_types=1);

namespace Config;

use Pterodactyl\Contracts\Files\WritesFileContents;
use Pterodactyl\Exceptions\Http\Connection\DaemonConnectionException;
use Pterodactyl\Exceptions\Http\Server\FileSizeTooLargeException;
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

    /** The panel writes it, and its activity log says so. */
    public function write(string $path, string $bytes): void
    {
        app(WritesFileContents::class)->write($this->server, '/'.$path, $bytes);
        $this->seen = [];
    }

    public function remove(string $path): void
    {
        $this->files->deleteFiles('/', [$path]);
        $this->seen = [];
    }
}
