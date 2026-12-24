<?php

declare(strict_types=1);

namespace Config;

use Pterodactyl\Models\Server;

/** All descriptions: the ones that come with the extension and the ones of the owner, which win when both have the same id. */
final class Catalogue
{
    /** @var array<string, Description>|null */
    private ?array $all = null;

    /** @return array<string, Description> */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }
        $all = $this->built();
        foreach (Game::query()->orderBy('key')->get() as $row) {
            $body = json_decode($row->body, true);
            // It was checked when it came in. A later version of the extension may know better.
            if (Description::problems($body) === []) {
                $all[$body['id']] = new Description($body, true);
            }
        }

        return $this->all = $all;
    }

    /** @return array<string, Description> */
    public function built(): array
    {
        $all = [];
        foreach (glob(dirname(__DIR__).'/games/*.json') ?: [] as $file) {
            $body = json_decode((string) file_get_contents($file), true);
            $all[$body['id']] = new Description($body);
        }

        return $all;
    }

    public function get(string $id): Description
    {
        return $this->all()[$id] ?? throw new Refused('gone', status: 404);
    }

    /**
     * The settings files a server has.
     *
     * @return list<array{game: Description, path: string, state: string}> state: ready, or missing when the page can begin the file
     */
    public function on(Server $server, ServerFiles $files): array
    {
        $found = $marked = [];
        foreach ($this->all() as $game) {
            if ($game->startup()) {
                continue;
            }
            $here = $files->like($game->all['paths']);
            foreach ($here as $path) {
                $marked[$path][] = $game;
            }
            if ($here === []) {
                $path = $this->missing($game, $files);
                $path === null || $found[] = ['game' => $game, 'path' => $path, 'state' => 'missing'];
            }
        }
        foreach ($marked as $path => $games) {
            $game = $this->fitting($games, (string) $path, $files);
            $game === null || $found[] = ['game' => $game, 'path' => (string) $path, 'state' => 'ready'];
        }
        $order = array_flip(array_keys($this->all()));
        // The file most people look for comes first: for Minecraft the one the icon belongs to.
        $place = fn (array $one): array => [$one['state'] === 'missing', ! ($one['game']->all['icon'] ?? false), $order[$one['game']->id], $one['path']];
        usort($found, fn (array $a, array $b): int => $place($a) <=> $place($b));

        return $found;
    }

    /** The start options of a game that has no file. */
    public function startup(Server $server): ?Description
    {
        foreach ($this->all() as $game) {
            if ($game->startup() && array_filter($game->all['eggs'], fn (string $egg): bool => mb_stripos((string) $server->egg?->name, $egg) !== false) !== []) {
                return $game;
            }
        }

        return null;
    }

    /** Where the page may begin a file that is not there: beside the example of the game, or in a folder that is there already. */
    private function missing(Description $game, ServerFiles $files): ?string
    {
        if (isset($game->all['template'])) {
            // The folder of the last path is not always there yet. The node makes it.
            return $files->has($game->all['template']) ? $game->all['paths'][0] : null;
        }
        if (! ($game->all['begin'] ?? false)) {
            return null;
        }
        foreach ($game->all['paths'] as $path) {
            foreach ($files->like([dirname($path)], folders: true) as $folder) {
                return $folder.'/'.basename($path);
            }
        }

        return null;
    }

    /**
     * Two games can have a file of the same name. A description with marks fits only when the file has one of them.
     *
     * @param  list<Description>  $games
     */
    private function fitting(array $games, string $path, ServerFiles $files): ?Description
    {
        $plain = array_values(array_filter($games, fn (Description $game): bool => ! isset($game->all['marks'])));
        $marked = array_filter($games, fn (Description $game): bool => isset($game->all['marks']));
        if ($marked !== []) {
            try {
                $bytes = $files->read($path);
            } catch (Refused) {
                return $plain[0] ?? null;
            }
            foreach ($marked as $game) {
                try {
                    $sheet = Document::open($bytes, $game->format())->sheet;
                } catch (Refused) {
                    continue;
                }
                foreach ($game->all['marks'] as $mark) {
                    if ($sheet->find($mark) !== null) {
                        return $game;
                    }
                }
            }
        }

        // The last one is the owner's, when there are two without marks.
        return $plain === [] ? null : $plain[count($plain) - 1];
    }
}
