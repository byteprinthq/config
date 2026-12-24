<?php

declare(strict_types=1);

namespace Config;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** Settings nobody but an administrator changes here, and those the panel writes itself at every start. */
final readonly class Locks
{
    public function __construct(private ExtensionRepository $extensions, private Catalogue $catalogue) {}

    /** @return list<array{game: string, key: string, reason: string}> */
    public function all(): array
    {
        return array_values(array_filter((array) $this->extensions->settings('config')->get('locks', []), is_array(...)));
    }

    /**
     * @return array<string, array{by: string, reason: string}> key in small letters => who locked it and why
     */
    public function on(Server $server, Description $game, string $path, User $user): array
    {
        $locks = [];
        if (! $user->root_admin) {
            foreach ($this->all() as $lock) {
                // Two games can share a file name. A lock holds for the file, whichever of them somebody asks for.
                $of = $this->catalogue->all()[$lock['game']] ?? null;
                if ($lock['game'] === $game->id || ($path !== '' && $of?->covers($path))) {
                    $locks[strtolower($lock['key'])] = ['by' => 'owner', 'reason' => $lock['reason']];
                }
            }
        }
        // The egg tells the node which lines to write before each start. Whatever a person writes there is gone then.
        $files = json_decode((string) $server->egg?->inherit_config_files, true);
        foreach (is_array($files) ? $files : [] as $name => $file) {
            if (ltrim((string) $name, '/') !== $path || ! is_array($file['find'] ?? null)) {
                continue;
            }
            $written = array_map(fn ($key): string => $this->flat((string) $key), array_keys($file['find']));
            foreach (array_keys($game->fields) as $key) {
                if (in_array($this->flat((string) $key), $written, true)) {
                    $locks[strtolower((string) $key)] = ['by' => 'panel', 'reason' => ''];
                }
            }
        }

        return $locks;
    }

    /** "[A.b]key" and "[A.b].key" are the same setting. */
    private function flat(string $key): string
    {
        return strtolower(str_replace('..', '.', str_replace(['[', ']'], ['', '.'], $key)));
    }
}
