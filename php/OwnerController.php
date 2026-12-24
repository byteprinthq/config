<?php

declare(strict_types=1);

namespace Config;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Pterodactyl\Services\Extensions\ExtensionRepository;

/** The administrator's page: which files the panel knows, own descriptions, and locked settings. */
final class OwnerController
{
    public function __construct(private readonly Locks $locks, private readonly ExtensionRepository $extensions) {}

    public function index(Request $request): JsonResponse
    {
        $words = new Words($request->user()->language);
        $catalogue = new Catalogue;
        $built = $catalogue->built();
        $rows = Game::query()->get()->keyBy('key');
        $games = [];
        foreach ($catalogue->all() as $game) {
            $fields = [];
            foreach ($game->fields as $key => $field) {
                $fields[] = ['key' => (string) $key, 'name' => $words->say($field['name'] ?? null)];
            }
            $games[] = [
                'id' => $game->id, 'of' => $game->all['game'], 'name' => $words->say($game->all['name']), 'paths' => $game->all['paths'] ?? [], 'fields' => $fields, 'own' => $game->own,
                'replaces' => $game->own && isset($built[$game->id]), 'by' => $game->own ? $rows[$game->id]->user_name : null, 'at' => $game->own ? $rows[$game->id]->updated_at?->toIso8601String() : null,
            ];
        }

        return new JsonResponse(['games' => $games, 'locks' => $this->locks->all(), 'keep' => (int) $this->extensions->settings('config')->get('keep', 20)]);
    }

    /** Takes a description, or only says what is wrong with it. */
    public function add(Request $request): JsonResponse
    {
        $text = $request->input('text');
        if (! is_string($text) || strlen($text) > Description::LARGEST) {
            return $this->wrong([['at' => '', 'why' => 'large']]);
        }
        $body = json_decode($text, true, 12);
        $problems = $body === null ? [['at' => json_last_error_msg(), 'why' => 'json']] : Description::problems($body);
        if ($problems !== []) {
            return $this->wrong($problems);
        }
        if (! $request->boolean('check')) {
            Game::query()->updateOrCreate(['key' => $body['id']], ['body' => $text, 'user_name' => $request->user()->username]);
        }

        return $this->index($request);
    }

    public function download(string $id): Response
    {
        $game = (new Catalogue)->all()[$id] ?? abort(404);
        $text = $game->own ? Game::query()->where('key', $id)->value('body') : file_get_contents(dirname(__DIR__)."/games/$id.json");

        return new Response($text, 200, ['Content-Type' => 'application/json', 'Content-Disposition' => "attachment; filename=\"$id.json\""]);
    }

    public function remove(Request $request, string $id): JsonResponse
    {
        abort_if(Game::query()->where('key', $id)->delete() === 0, 404);

        return $this->index($request);
    }

    public function lock(Request $request): JsonResponse
    {
        $values = $request->validate(['locks' => ['present', 'array', 'max:300'], 'locks.*.game' => ['required', 'string'], 'locks.*.key' => ['required', 'string', 'max:200'], 'locks.*.reason' => ['nullable', 'string', 'max:300']]);
        $games = (new Catalogue)->all();
        $all = [];
        foreach ($values['locks'] as $n => $lock) {
            abort_unless(isset($games[$lock['game']]->fields[$lock['key']]), 422);
            $all[$lock['game'].' '.$lock['key']] = ['game' => $lock['game'], 'key' => $lock['key'], 'reason' => trim((string) ($lock['reason'] ?? ''))];
        }
        $this->extensions->settings('config')->set('locks', array_values($all));

        return $this->index($request);
    }

    /** @param  list<array{at: string, why: string}>  $problems */
    private function wrong(array $problems): JsonResponse
    {
        return new JsonResponse(['problems' => $problems], 422);
    }
}
