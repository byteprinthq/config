<?php

declare(strict_types=1);

namespace Config;

use Config\Formats\Entry;
use Config\Formats\Sheet;

/** Brings a file and its description together: what the page shows, and what the answers of a person mean for the file. */
final readonly class Form
{
    /** Pairs that mean on and off. A file keeps the pair it uses. */
    private const array PAIRS = [['true', 'false'], ['True', 'False'], ['TRUE', 'FALSE'], ['1', '0'], ['on', 'off'], ['yes', 'no'], ['On', 'Off'], ['Yes', 'No'], ['ON', 'OFF'], ['YES', 'NO']];

    private const int MOST = 1500;

    private const string SECRET = '/passw|secret|token|licen[cs]e_?key|api_?key|webhook/i';

    /** What is sent instead of a secret. */
    private const string DOTS = '••••••';

    /** @param  array<string, array{by: string, reason: string}>  $locks  key => who locked it and why */
    public function __construct(private Description $game, private Sheet $sheet, private array $locks = []) {}

    /** true, false, or null when it is neither. */
    public static function on(string $value): ?bool
    {
        foreach (self::PAIRS as [$on, $off]) {
            if ($value === $on || $value === $off) {
                return $value === $on;
            }
        }

        return null;
    }

    /** @return array<string, mixed> */
    public function shown(Words $words): array
    {
        $said = $this->remarks();
        $seen = [];
        $groups = [];
        foreach ($this->game->all['groups'] as $group) {
            $fields = [];
            foreach ($group['fields'] as $key => $field) {
                $id = $this->sheet->find((string) $key);
                if ($id === null && $this->game->startup()) {
                    continue;
                }
                $id !== null && $seen[$id] = true;
                $fields[] = $this->field((string) $key, $field, $id === null ? null : $this->sheet->entries[$id], $words, $said);
            }
            $fields === [] || $groups[] = ['name' => $words->say($group['name']), 'fields' => $fields];
        }
        $other = [];
        $more = 0;
        foreach ($this->sheet->entries as $id => $entry) {
            // Zrzur is offered as a messenger, no other: a game's settings for Discord stay in the file, as they are.
            if (isset($seen[$id]) || self::remark((string) $id) !== null || stripos((string) $id, 'discord') !== false) {
                continue;
            }
            if (count($other) >= self::MOST) {
                $more++;

                continue;
            }
            $other[] = $this->field((string) $id, ['kind' => $this->guess((string) $id, $entry)], $entry, $words, $said);
        }
        $other === [] || $groups[] = ['name' => null, 'fields' => $other];

        return [
            'groups' => $groups,
            'more' => $more,
            'sets' => array_map(fn (array $set): array => ['name' => $words->say($set['name']), 'about' => $words->say($set['about']), 'values' => array_map(fn ($key, $value): array => ['key' => (string) $key, 'value' => $this->plain($value, $this->game->fields[$key]['kind'])], array_keys($set['values']), $set['values'])], $this->game->all['sets'] ?? []),
        ];
    }

    /**
     * The answers as the file wants them. What is the same as before is left out.
     *
     * @param  array<array-key, mixed>  $answers  key => a text, or a list of texts
     * @return array<string, array{value: string|list<string>, type: string}>
     */
    public function changes(array $answers): array
    {
        $all = [];
        foreach ($answers as $key => $answer) {
            $key = (string) $key;
            $entry = $this->sheet->get($key);
            $field = $this->described($key);
            if ($entry === null && $field === null) {
                throw new Refused('gone', ['key' => $key]);
            }
            $field ??= ['kind' => $this->guess($key, $entry)];
            $fine = is_string($answer) || (is_array($answer) && array_is_list($answer) && array_filter($answer, fn ($one): bool => ! is_string($one)) === []);
            if (! $fine || is_array($answer) !== ($field['kind'] === 'list')) {
                throw new Refused('value', ['key' => $key]);
            }
            if ($entry !== null && $this->same($answer, $entry, $field)) {
                continue;
            }
            if ($entry?->closed !== null) {
                throw new Refused('closed', ['key' => $key]);
            }
            if (isset($this->locks[strtolower($key)])) {
                throw new Refused('locked', ['key' => $key], 403);
            }
            $all[$key] = $this->change($key, $answer, $entry, $field);
        }

        return $all;
    }

    /**
     * What becomes of each setting. A secret shows that it is there, not what it is.
     *
     * @param  array<array-key, string|list<string>>  $values  key => what it shall be
     * @return list<array{key: string, before: string|list<string>|null, after: string|list<string>}>
     */
    public function listed(array $values): array
    {
        $all = [];
        foreach ($values as $key => $value) {
            $entry = $this->sheet->get((string) $key);
            $hide = fn (string|array|null $one): string|array|null => $one === null || $one === '' || $one === [] || ! $this->secret((string) $key, $entry) ? $one : self::DOTS;
            $all[] = ['key' => (string) $key, 'before' => $hide($entry?->value), 'after' => $hide($value)];
        }

        return $all;
    }

    /** The value of one secret, for somebody who asked to see it. */
    public function reveal(string $key): string
    {
        $entry = $this->sheet->get($key);
        throw_unless($entry !== null && is_string($entry->value) && $this->secret($key, $entry), Refused::class, 'gone', ['key' => $key], 404);

        return $entry->value;
    }

    /** @return list<string> ids in the file whose value nobody should read over a shoulder */
    public function secrets(): array
    {
        return array_values(array_map(strval(...), array_filter(array_keys($this->sheet->entries), fn ($id): bool => $this->secret((string) $id, $this->sheet->entries[$id]))));
    }

    private function secret(string $key, ?Entry $entry): bool
    {
        return ($this->described($key)['kind'] ?? ($entry === null ? '' : $this->guess($key, $entry))) === 'secret';
    }

    /** @param  string|list<string>  $value */
    private function plain(string|array $value, string $kind): string|array
    {
        $on = $kind === 'switch' && is_string($value) ? self::on($value) : null;

        return $on === null ? $value : ($on ? 'true' : 'false');
    }

    /** @return array<string, mixed>|null */
    private function described(string $key): ?array
    {
        if (isset($this->game->fields[$key])) {
            return $this->game->fields[$key];
        }
        foreach ($this->sheet->caseless ? $this->game->fields : [] as $name => $field) {
            if (strcasecmp((string) $name, $key) === 0) {
                return $field;
            }
        }

        return null;
    }

    private function guess(string $id, Entry $entry): string
    {
        return match (true) {
            $entry->type === 'bool' => 'switch',
            preg_match(self::SECRET, $id) === 1 => 'secret',
            $entry->type === 'list' => 'list',
            $entry->type === 'number' => 'number',
            is_string($entry->value) && in_array($entry->value, ['true', 'false', 'True', 'False'], true) => 'switch',
            default => 'text',
        };
    }

    /** @return array<string, mixed> */
    private function field(string $key, array $field, ?Entry $entry, Words $words, array $said): array
    {
        $kind = $field['kind'];
        $value = $entry?->value;
        // The page learns that a secret is there. What it is has a request of its own.
        $set = $kind === 'secret' && $value !== null && $value !== '' && $value !== [];
        if ($set || $kind === 'secret' && is_array($value)) {
            $entry = is_array($value) ? $entry->closed('shape') : $entry;
            $value = $set ? null : '';
        }
        if ($kind === 'list' && is_string($value)) {
            $value = $value === '' ? [] : [$value];
        } elseif ($kind !== 'list' && is_array($value)) {
            [$kind, $field] = ['list', array_diff_key($field, ['default' => 0, 'choices' => 0])];
        }
        // A value the description does not expect is shown as it is, never bent into shape.
        if ($kind === 'switch' && is_string($value) && self::on($value) === null) {
            [$kind, $field] = ['text', array_diff_key($field, ['default' => 0])];
        }
        if (in_array($kind, ['int', 'number'], true) && is_string($value) && $value !== '' && ! is_numeric($value) && ! in_array($value, $field['words'] ?? [], true)) {
            [$kind, $field] = ['text', array_diff_key($field, ['min' => 0, 'max' => 0, 'unit' => 0])];
        }
        $lock = $this->locks[strtolower($key)] ?? null;
        $choices = null;
        if ($kind === 'choice') {
            $choices = [];
            foreach ($field['choices'] as $choice => $name) {
                $choices[] = ['value' => (string) $choice, 'name' => $words->say($name)];
            }
            if (is_string($value) && ! in_array($value, array_column($choices, 'value'), true)) {
                $choices[] = ['value' => $value, 'name' => $value];
            }
        }

        return array_filter([
            'key' => $key,
            'name' => $words->say($field['name'] ?? null),
            'help' => $words->say($field['help'] ?? null),
            'kind' => $kind,
            'value' => $value === null ? null : $this->plain($value, $kind),
            'set' => $set ?: null,
            'default' => array_key_exists('default', $field) ? $this->plain($field['default'], $kind) : null,
            'choices' => $choices,
            'closed' => $entry?->closed,
            'lock' => $lock,
            'said' => $kind === 'secret' ? null : $said[$entry->id ?? ''] ?? (($entry->said ?? '') === '' ? null : $entry->said),
        ] + array_intersect_key($field, ['min' => 0, 'max' => 0, 'unit' => 0, 'words' => 0, 'since' => 0, 'until' => 0, 'pattern' => 0, 'long' => 0, 'filled' => 0]), fn ($one): bool => $one !== null);
    }

    /** Some games write what a setting means as a setting of its own: "_comment_max_players". */
    private function remarks(): array
    {
        $all = [];
        foreach ($this->sheet->entries as $id => $entry) {
            $of = self::remark((string) $id);
            if ($of !== null && $of !== '') {
                $all[$of] = mb_substr(implode(' ', (array) $entry->value), 0, 600);
            }
        }

        return $all;
    }

    private static function remark(string $id): ?string
    {
        return preg_match('/^(.*?)(?:^|(?<=\.))_comment_?([^.]*)$/D', $id, $found) ? $found[1].$found[2] : null;
    }

    /** @param  string|list<string>  $answer */
    private function same(string|array $answer, Entry $entry, array $field): bool
    {
        if (is_array($answer)) {
            return $answer === ($entry->value === '' ? [] : (array) $entry->value);
        }
        if ($field['kind'] === 'switch' && is_string($entry->value) && self::on($entry->value) !== null) {
            return self::on($entry->value) === self::on($answer);
        }

        return $answer === $entry->value;
    }

    /**
     * @param  string|list<string>  $answer
     * @return array{value: string|list<string>, type: string}
     */
    private function change(string $key, string|array $answer, ?Entry $entry, array $field): array
    {
        $no = fn (string $why, array $more = []): Refused => new Refused($why, ['key' => $key, ...$more]);
        if (is_array($answer)) {
            throw_if(count($answer) > 500 || array_filter($answer, fn (string $one): bool => mb_strlen($one) > 500) !== [], $no('long'));

            return ['value' => $answer, 'type' => 'list'];
        }
        $kind = $field['kind'];
        if (is_array($entry?->value)) {
            throw $no('value');
        }
        $old = $entry?->value;
        if ($kind === 'switch' && ($old === null || $old === '' || self::on($old) !== null)) {
            $on = self::on($answer) ?? throw $no('value');
            $pair = $this->pair($old === null || $old === '' ? null : $old, $field);

            return ['value' => $pair[$on ? 0 : 1], 'type' => match (true) {
                in_array($pair[0], ['true', 'True', 'TRUE'], true) => 'bool',
                $pair[0] === '1' => 'number',
                default => $entry?->type === 'text' ? 'text' : 'word',
            }];
        }
        if ($kind === 'int' || $kind === 'number') {
            if (in_array($answer, $field['words'] ?? [], true)) {
                return ['value' => $answer, 'type' => $this->game->all['format'] === 'json' ? 'text' : 'word'];
            }
            throw_unless(preg_match($kind === 'int' && (isset($field['name']) || isset($field['min']) || isset($field['default'])) ? '/^-?\d{1,18}$/D' : '/^-?\d{1,18}(\.\d{1,12})?([eE][+-]?\d{1,3})?$/D', $answer), $no('number'));
            if ((isset($field['min']) && (float) $answer < $field['min']) || (isset($field['max']) && (float) $answer > $field['max'])) {
                throw $no('range', ['min' => $field['min'] ?? null, 'max' => $field['max'] ?? null]);
            }

            return ['value' => $answer, 'type' => $entry?->type === 'text' && $old !== '' && $this->quotes() ? 'text' : 'number'];
        }
        if ($kind === 'choice') {
            throw_unless(array_key_exists($answer, $field['choices']), $no('value'));
            $number = is_numeric($answer) && ($entry === null ? is_numeric($field['default'] ?? '') : $entry->type === 'number');

            return ['value' => $answer, 'type' => $number ? 'number' : (isset($this->game->all['tuple']) ? 'word' : ($entry?->type === 'bool' && self::on($answer) !== null ? 'bool' : 'text'))];
        }
        $lines = substr_count($answer, "\n");
        throw_if($lines > ($kind === 'motd' ? 1 : ($entry !== null && is_string($entry->value) && str_contains($entry->value, "\n") ? 20 : 0)) || str_contains($answer, "\r"), $no('characters'));
        throw_if(mb_strlen($answer) > ($field['long'] ?? 2000), $no('long'));
        throw_if(($field['filled'] ?? false) && trim($answer) === '', $no('empty'));
        throw_if($answer !== '' && isset($field['pattern']) && ! preg_match(Description::pattern($field['pattern']), $answer), $no('pattern'));

        return ['value' => $answer, 'type' => 'text'];
    }

    /** Formats in which "5" and 5 are two different things. */
    private function quotes(): bool
    {
        return in_array($this->game->all['format'], ['json', 'yaml', 'toml'], true);
    }

    /** @return array{string, string} */
    private function pair(?string $old, array $field): array
    {
        if ($old === null && isset($field['on'], $field['off'])) {
            return [$field['on'], $field['off']];
        }
        $like = $old ?? $field['default'] ?? (isset($this->game->all['tuple']) ? 'True' : 'true');
        foreach (self::PAIRS as $pair) {
            if (in_array($like, $pair, true)) {
                return $pair;
            }
        }

        return ['true', 'false'];
    }
}
