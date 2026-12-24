<?php

declare(strict_types=1);

namespace Config;

use Config\Formats\Entry;
use Config\Formats\Sheet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Pterodactyl\Contracts\Servers\UpdatesServerVariable;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;

/** Games without a settings file: the variables of the start command, shown like a file. */
final readonly class StartOptions
{
    /** @var array<string, EggVariable> */
    private array $variables;

    public Sheet $sheet;

    public function __construct(private Server $server, Description $game)
    {
        $variables = [];
        $this->sheet = new Sheet;
        foreach ($server->variables()->where('user_viewable', true)->get() as $variable) {
            if (isset($game->fields[$variable->env_variable])) {
                $variables[$variable->env_variable] = $variable;
                $this->sheet->add(new Entry($variable->env_variable, 0, 0, (string) ($variable->server_value ?? $variable->default_value), closed: $variable->user_editable ? null : 'fixed'));
            }
        }
        $this->variables = $variables;
    }

    /** @return array<string, string> */
    public function values(): array
    {
        return array_map(fn (Entry $entry): string => (string) $entry->value, $this->sheet->entries);
    }

    public function text(): string
    {
        return (string) json_encode($this->values(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @param  array<string, array{value: string|list<string>, type: string}>  $changes
     * @return array<string, string> the values as they will be
     *
     * @throws Refused rule, when the egg does not allow a value
     */
    public function with(array $changes): array
    {
        $values = $this->values();
        foreach ($changes as $key => ['value' => $value]) {
            $variable = $this->variables[$key] ?? throw new Refused('gone', ['key' => $key]);
            throw_unless($variable->user_editable, Refused::class, 'closed', ['key' => $key]);
            throw_if(Validator::make(['value' => $value], ['value' => $variable->rules])->fails(), Refused::class, 'rule', ['key' => $key]);
            $values[$key] = (string) $value;
        }

        return $values;
    }

    /** @param  array<string, string>  $values */
    public function store(array $values): void
    {
        $now = $this->values();
        DB::transaction(function () use ($values, $now): void {
            foreach ($values as $key => $value) {
                if ($now[$key] !== $value) {
                    app(UpdatesServerVariable::class)->update($this->server, $this->variables[$key]->id, $value);
                }
            }
        });
    }
}
