<?php

declare(strict_types=1);

namespace Config;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Extensions\ExtensionRepository;

final class ConfigController
{
    private const string ICON = 'server-icon.png';

    /** What the start options are called among the saved versions. No file can have this name. */
    private const string STARTUP = '/startup';

    public function __construct(
        private readonly Catalogue $catalogue,
        private readonly Locks $locks,
        private readonly ExtensionRepository $extensions,
    ) {}

    public function page(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read');

        return $this->answer(function () use ($request, $server): array {
            $words = new Words($request->user()->language);
            $can = fn (string $right): bool => $request->user()->can($right, $server);
            $found = $this->catalogue->on($server, new ServerFiles($server));
            $start = $can('startup.read') ? $this->catalogue->startup($server) : null;
            $files = array_map(fn (array $one): array => [
                'game' => $one['game']->id, 'of' => $one['game']->all['game'], 'name' => $words->say($one['game']->all['name']), 'path' => $one['path'], 'state' => $one['state'],
                'template' => isset($one['game']->all['template']),
            ], $found);
            $start === null || array_unshift($files, ['game' => $start->id, 'of' => $start->all['game'], 'name' => $words->say($start->all['name']), 'path' => '', 'state' => 'ready', 'template' => false]);

            return [
                'files' => $files,
                'icon' => array_filter($found, fn (array $one): bool => $one['state'] === 'ready' && ($one['game']->all['icon'] ?? false)) !== [],
                'can' => ['read' => $can('file.read-content'), 'change' => $can('ext.config.change'), 'write' => $can('file.update'), 'create' => $can('file.create'), 'delete' => $can('file.delete'), 'startup' => $can('startup.update')],
            ];
        });
    }

    public function file(Request $request, Server $server): JsonResponse
    {
        return $this->answer(function () use ($request, $server): array {
            [$game, $path] = $this->asked($request, $server, 'view');

            return $this->shown($request, $server, $game, $path);
        });
    }

    /** One password somebody wants to see. The activity log says who looked at which, never what it is. */
    public function secret(Request $request, Server $server): JsonResponse
    {
        return $this->answer(function () use ($request, $server): array {
            [$game, $path] = $this->asked($request, $server, 'view');
            $key = $request->input('key');
            throw_unless(is_string($key), Refused::class, 'gone', status: 404);
            $value = $this->open($request, $server, $game, $path)[0]->reveal($key);
            $this->log($server, 'show', $path, [$key]);

            return ['value' => $value];
        });
    }

    /** What saving would do, without doing it. */
    public function compare(Request $request, Server $server): JsonResponse
    {
        return $this->answer(function () use ($request, $server): array {
            [$game, $path] = $this->asked($request, $server, 'change');
            [$form, $now, $options] = $this->open($request, $server, $game, $path);
            $changes = $form->changes($this->values($request));

            // The egg may refuse a value the description allows.
            $options?->with($changes);

            return ['changes' => $form->listed(array_map(fn (array $change): string|array => $change['value'], $changes)), 'lines' => $options === null ? $this->lines($game, $now, $now->with($changes)) : []];
        });
    }

    public function save(Request $request, Server $server): JsonResponse
    {
        return $this->answer(function () use ($request, $server): array {
            [$game, $path] = $this->asked($request, $server, 'change');

            return $this->alone($server, $path, function () use ($request, $server, $game, $path): array {
                [$form, $now, $options] = $this->open($request, $server, $game, $path);
                $before = $options?->text() ?? $now->bytes();
                $this->fresh($request, $before);
                $changes = $form->changes($this->values($request));
                if ($changes !== []) {
                    $values = $options?->with($changes);
                    $after = $options === null ? $now->with($changes)->bytes() : '';
                    $this->keep($request, $server, $path, $before, 'change', array_keys($changes));
                    $options === null ? (new ServerFiles($server))->write($path, $after, $before) : $options->store($values);
                    $this->log($server, 'change', $path, array_keys($changes));
                }

                return $this->shown($request, $server->refresh(), $game, $path);
            });
        });
    }

    /** Begins a file that is not there, or that is still empty, with the example of the game. */
    public function begin(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'change', 'file.read-content', 'file.update', 'file.create');

        return $this->answer(function () use ($request, $server): array {
            $game = $this->catalogue->get((string) $request->input('game'));
            $files = new ServerFiles($server);
            $path = (string) $request->input('path');
            $there = array_filter($this->catalogue->on($server, $files), fn (array $one): bool => $one['game']->id === $game->id && $one['path'] === $path);
            throw_if($there === [], Refused::class, 'gone', status: 404);

            return $this->alone($server, $path, function () use ($request, $server, $game, $files, $path, $there): array {
                if (reset($there)['state'] === 'ready') {
                    throw_unless(isset($game->all['template']) && trim($files->read($path)) === '', Refused::class, 'there', status: 409);
                }
                $files->write($path, isset($game->all['template']) ? $files->read($game->all['template']) : '');
                $this->log($server, 'begin', $path);

                return $this->shown($request, $server, $game, $path);
            });
        });
    }

    public function versions(Request $request, Server $server): JsonResponse
    {
        return $this->answer(function () use ($request, $server): array {
            [, $path] = $this->asked($request, $server, 'view');

            return ['versions' => Version::query()->where('server_id', $server->id)->where('path', $this->stored($path))->latest('id')->limit(200)->get(['id', 'path', 'way', 'user_name', 'changed', 'size', 'created_at'])->map(fn (Version $one): array => $one->shown())];
        });
    }

    /** What going back to a saved version would change. */
    public function version(Request $request, Server $server, int $version): JsonResponse
    {
        return $this->answer(function () use ($request, $server, $version): array {
            [$game, $path] = $this->asked($request, $server, 'view');
            $kept = $this->kept($server, $version, $path);
            [$form, $now, $options] = $this->open($request, $server, $game, $path);
            $locks = $this->locks->on($server, $game, $path, $request->user());
            if ($options !== null) {
                return $kept->shown() + ['changes' => $form->listed($this->older($kept, $options, $locks)), 'lines' => []];
            }
            $old = Document::open($kept->bytes(), $game->format());
            try {
                $old = $this->unlocked($old, $now, $locks);
            } catch (Refused) {
                // Going back says why it cannot be done. Looking at it still can.
            }

            return $kept->shown() + ['changes' => [], 'lines' => $this->lines($game, $now, $old)];
        });
    }

    public function back(Request $request, Server $server, int $version): JsonResponse
    {
        return $this->answer(function () use ($request, $server, $version): array {
            [$game, $path] = $this->asked($request, $server, 'change');
            $kept = $this->kept($server, $version, $path);

            return $this->alone($server, $path, function () use ($request, $server, $game, $path, $kept): array {
                [, $now, $options] = $this->open($request, $server, $game, $path);
                $before = $options?->text() ?? $now->bytes();
                $this->fresh($request, $before);
                $locks = $this->locks->on($server, $game, $path, $request->user());
                if ($options !== null) {
                    $new = $this->older($kept, $options, $locks);
                    $values = $options->with(array_map(fn (string $value): array => ['value' => $value, 'type' => 'text'], $new));
                    $this->keep($request, $server, $path, $before, 'back', array_keys($new));
                    $options->store($values);
                } else {
                    $old = $this->unlocked(Document::open($kept->bytes(), $game->format()), $now, $locks);
                    $this->keep($request, $server, $path, $before, 'back', []);
                    (new ServerFiles($server))->write($path, $old->bytes(), $before);
                }
                $this->log($server, 'back', $path);

                return $this->shown($request, $server->refresh(), $game, $path);
            });
        });
    }

    public function icon(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read-content');

        return $this->answer(fn (): array => $this->iconNow($server));
    }

    public function putIcon(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'change', 'file.read-content', 'file.update', 'file.create');
        $request->validate(['picture' => ['required', 'file', 'max:4096']]);

        return $this->answer(fn (): array => $this->newIcon($request, $server, Icon::of($request->file('picture')->getRealPath())));
    }

    public function dropIcon(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'change', 'file.read-content', 'file.update', 'file.delete');

        return $this->answer(fn (): array => $this->newIcon($request, $server, null));
    }

    /** The icon before the last change of it. */
    public function oldIcon(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'change', 'file.read-content', 'file.update', 'file.create', 'file.delete');

        return $this->answer(function () use ($request, $server): array {
            $last = Version::query()->where('server_id', $server->id)->where('path', self::ICON)->latest('id')->first() ?? throw new Refused('gone', status: 404);

            return $this->newIcon($request, $server, $last->size === 0 ? null : $last->bytes());
        });
    }

    /** @return array{icon: string|null, back: bool} */
    private function iconNow(Server $server): array
    {
        $files = new ServerFiles($server);
        $bytes = $files->has(self::ICON) ? $files->read(self::ICON) : null;

        return [
            'icon' => $bytes !== null && str_starts_with($bytes, "\x89PNG") && strlen($bytes) < 200_000 ? base64_encode($bytes) : null,
            'back' => Version::query()->where('server_id', $server->id)->where('path', self::ICON)->exists(),
        ];
    }

    /** @return array{icon: string|null, back: bool} */
    private function newIcon(Request $request, Server $server, ?string $png): array
    {
        return $this->alone($server, self::ICON, function () use ($request, $server, $png): array {
            $files = new ServerFiles($server);
            $there = $files->has(self::ICON);
            if (! $there && $png === null) {
                return $this->iconNow($server);
            }
            $this->keep($request, $server, self::ICON, $there ? $files->read(self::ICON) : '', 'icon', []);
            $png === null ? $files->remove(self::ICON) : $files->write(self::ICON, $png);
            $this->log($server, 'icon', self::ICON);

            return $this->iconNow($server);
        });
    }

    /**
     * The file somebody asks for, when they may.
     *
     * @return array{Description, string}
     */
    private function asked(Request $request, Server $server, string $what): array
    {
        $this->may($request, $server, $what);
        $id = $request->input('game');
        $path = $request->input('path');
        throw_unless(is_string($id) && (is_string($path) || $path === null), Refused::class, 'gone', status: 404);
        $game = $this->catalogue->get($id);
        if ($game->startup()) {
            $this->may($request, $server, $what, ...($what === 'change' ? ['startup.read', 'startup.update'] : ['startup.read']));
            throw_unless($this->catalogue->startup($server)?->id === $game->id, Refused::class, 'gone', status: 404);

            return [$game, ''];
        }
        $this->may($request, $server, $what, ...($what === 'change' ? ['file.read-content', 'file.update'] : ['file.read-content']));
        throw_unless($game->covers((string) $path), Refused::class, 'gone', status: 404);

        return [$game, (string) $path];
    }

    /** @return array{Form, Document|null, StartOptions|null} */
    private function open(Request $request, Server $server, Description $game, string $path): array
    {
        $locks = $this->locks->on($server, $game, $path, $request->user());
        if ($game->startup()) {
            $options = new StartOptions($server, $game);

            return [new Form($game, $options->sheet, $locks), null, $options];
        }
        $now = Document::open((new ServerFiles($server))->read($path), $game->format());

        return [new Form($game, $now->sheet, $locks), $now, null];
    }

    /** @return array<string, mixed> */
    private function shown(Request $request, Server $server, Description $game, string $path): array
    {
        [$form, $now, $options] = $this->open($request, $server, $game, $path);
        $words = new Words($request->user()->language);
        $last = Version::query()->where('server_id', $server->id)->where('path', $this->stored($path))->latest('id')->first(['id', 'created_at']);

        return [
            'game' => $game->id, 'of' => $game->all['game'], 'name' => $words->say($game->all['name']), 'path' => $path, 'about' => $words->say($game->all['about'] ?? null),
            'stopped' => $game->all['stopped'] ?? false, 'own' => $game->own, 'sources' => $game->all['sources'] ?? [],
            'empty' => $options === null && trim($now->bytes()) === '' && isset($game->all['template']),
            'hash' => hash('sha256', $options?->text() ?? $now->bytes()), 'saved_ago' => $last === null ? null : max(0, now()->getTimestamp() - $last->created_at->getTimestamp()),
        ] + $form->shown($words);
    }

    /**
     * The start options of an earlier version that differ from now and may be changed.
     *
     * @param  array<string, array{by: string, reason: string}>  $locks
     * @return array<string, string>
     */
    private function older(Version $kept, StartOptions $options, array $locks): array
    {
        $new = [];
        foreach ((array) json_decode($kept->bytes(), true) as $key => $value) {
            $entry = $options->sheet->entries[$key] ?? null;
            if ($entry !== null && $entry->closed === null && $entry->value !== $value && ! isset($locks[strtolower($key)])) {
                $new[$key] = (string) $value;
            }
        }

        return $new;
    }

    /** @return list<array{line: int, before: list<string>, after: list<string>}> */
    private function lines(Description $game, Document $before, Document $after): array
    {
        // A changed password shows as a changed line, but not what it is.
        $dots = fn (Document $one, Document $other, int $many): string => $one->masked((new Form($game, $one->sheet))->secrets(), str_repeat('•', $many), $other);

        return Lines::between($dots($before, $after, 6), $dots($after, $before, 8));
    }

    /**
     * The old file with the locked settings as they are now.
     *
     * @param  array<string, array{by: string, reason: string}>  $locks  key in small letters => who locked it
     */
    private function unlocked(Document $old, Document $now, array $locks): Document
    {
        $find = fn (Document $one, string $key): ?Formats\Entry => Arr::first($one->sheet->entries, fn (Formats\Entry $entry): bool => strtolower($entry->id) === $key);
        foreach ($locks as $key => $lock) {
            [$was, $is] = [$find($old, (string) $key), $find($now, (string) $key)];
            if ($was?->value === $is?->value) {
                continue;
            }
            try {
                throw_if($is === null || $was?->closed !== null, Refused::class, 'locked', ['key' => $key], 403);
                $old = $old->with([$was->id ?? $is->id => ['value' => $is->value, 'type' => $is->type === 'null' ? 'text' : $is->type]]);
            } catch (Refused $problem) {
                // What the panel writes at every start is right again then anyway.
                throw_if($lock['by'] === 'owner', $problem);
            }
        }

        return $old;
    }

    private function fresh(Request $request, string $bytes): void
    {
        $hash = $request->input('hash');
        throw_unless(is_string($hash) && hash_equals(hash('sha256', $bytes), $hash), Refused::class, 'changed', status: 409);
    }

    /** @return array<array-key, mixed> */
    private function values(Request $request): array
    {
        // The body as it was sent: the panel cuts blanks off texts, and some of them are there on purpose.
        $values = json_decode($request->getContent(), true)['values'] ?? null;
        throw_unless(is_array($values) && count($values) <= 2000, Refused::class, 'value');
        $all = [];
        foreach ($values as $one) {
            throw_unless(is_array($one) && is_string($one['key'] ?? null) && mb_strlen($one['key']) <= 400, Refused::class, 'value');
            $all[$one['key']] = $one['value'] ?? null;
        }

        return $all;
    }

    private function kept(Server $server, int $id, string $path): Version
    {
        return Version::query()->where('server_id', $server->id)->where('path', $this->stored($path))->find($id) ?? throw new Refused('gone', status: 404);
    }

    private function stored(string $path): string
    {
        return $path === '' ? self::STARTUP : $path;
    }

    /** @param  list<string>  $changed */
    private function keep(Request $request, Server $server, string $path, string $bytes, string $way, array $changed): void
    {
        Version::keep($server, $request->user(), $this->stored($path), $bytes, $way, array_map(strval(...), $changed), max(1, (int) $this->extensions->settings('config')->get('keep', 20)));
    }

    /** @param  list<string>  $keys */
    private function log(Server $server, string $what, string $path, array $keys = []): void
    {
        $shown = implode(', ', array_slice($keys, 0, 12)).(count($keys) > 12 ? ' ...' : '');
        Activity::event("server:config.$what")->subject($server)->property(['file' => $path === '' ? 'startup' : $path, 'keys' => $shown])->log();
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    private function alone(Server $server, string $path, Closure $do): mixed
    {
        return Cache::lock("config:$server->id:".md5($path), 30)->block(10, $do);
    }

    private function may(Request $request, Server $server, string $what, string ...$rights): void
    {
        foreach (["ext.config.$what", ...$rights] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
    }

    /** @param  Closure(): array<string, mixed>  $do */
    private function answer(Closure $do): JsonResponse
    {
        try {
            return new JsonResponse($do());
        } catch (Refused $problem) {
            return new JsonResponse(['stop' => $problem->why] + $problem->more, $problem->status);
        }
    }
}
