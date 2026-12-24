<?php

declare(strict_types=1);

namespace Config;

use Config\Formats\Format;

/** What a settings file is about, told by a small JSON file. Data only: nothing in it is ever run. */
final readonly class Description
{
    public const array KINDS = ['switch', 'int', 'number', 'text', 'secret', 'choice', 'list', 'motd'];

    public const array LANGUAGES = ['en', 'ar', 'de', 'fr', 'es', 'ru', 'zh-Hans'];

    public const int LARGEST = 400_000;

    private const array TOP = ['id', 'game', 'name', 'about', 'paths', 'marks', 'format', 'comments', 'caseless', 'tuple', 'ways', 'template', 'begin', 'stopped', 'icon', 'eggs', 'sources', 'groups', 'sets'];

    private const array FIELD = ['name', 'help', 'kind', 'default', 'min', 'max', 'unit', 'words', 'choices', 'pattern', 'long', 'filled', 'on', 'off', 'since', 'until'];

    private const array UNITS = ['seconds', 'minutes', 'hours', 'days', 'ticks', 'ms', 'blocks', 'chunks'];

    public string $id;

    /** @var array<string, array<string, mixed>> key => field, of all groups */
    public array $fields;

    /** @param  array<string, mixed>  $all  checked with problems() before */
    public function __construct(public array $all, public bool $own = false)
    {
        $this->id = $all['id'];
        $this->fields = array_merge(...array_column($all['groups'], 'fields'));
    }

    public function format(): Format
    {
        return Format::named($this->all['format'], array_intersect_key($this->all, ['comments' => 0, 'caseless' => 0, 'tuple' => 0, 'ways' => 0]));
    }

    public function startup(): bool
    {
        return $this->all['format'] === 'startup';
    }

    /** Is this a file the description speaks about? */
    public function covers(string $path): bool
    {
        foreach ($this->all['paths'] ?? [] as $pattern) {
            if (preg_match('~^'.str_replace('\*', '[^/]+', preg_quote($pattern, '~')).'$~D', $path) && ! str_contains($path, '..')) {
                return true;
            }
        }

        return false;
    }

    /**
     * What is wrong with a description, with the place, so that its author finds it.
     *
     * @return list<array{at: string, why: string}>
     */
    public static function problems(mixed $all): array
    {
        $found = [];
        $say = function (string $at, string $why) use (&$found): void {
            count($found) < 40 && $found[] = ['at' => mb_substr($at, 0, 160), 'why' => $why];
        };
        if (! is_array($all) || $all === [] || array_is_list($all)) {
            return [['at' => '', 'why' => 'object']];
        }
        $known = function (array $has, array $may, string $at) use ($say): void {
            foreach (array_diff(array_keys($has), $may) as $key) {
                $say(ltrim("$at.$key", '.'), 'unknown');
            }
        };
        $known($all, self::TOP, '');
        is_string($all['id'] ?? null) && preg_match('/^[a-z][a-z0-9-]{1,39}$/D', $all['id']) || $say('id', 'id');
        self::text($all['name'] ?? null) || $say('name', 'text');
        self::line($all['game'] ?? null, 60) || $say('game', 'text');
        array_key_exists('about', $all) && ! self::text($all['about']) && $say('about', 'text');
        foreach (['caseless', 'begin', 'stopped', 'icon'] as $key) {
            array_key_exists($key, $all) && ! is_bool($all[$key]) && $say($key, 'switch');
        }
        $startup = ($all['format'] ?? null) === 'startup';
        $startup || in_array($all['format'] ?? null, Format::NAMES, true) || $say('format', 'format');
        array_key_exists('comments', $all) && ! in_array($all['comments'], ['above', 'below', 'none'], true) && $say('comments', 'choice');
        array_key_exists('tuple', $all) && ! self::line($all['tuple'], 80) && $say('tuple', 'text');
        array_key_exists('template', $all) && ! self::path($all['template'], false) && $say('template', 'path');
        foreach (['paths' => ! $startup, 'marks' => false, 'eggs' => $startup, 'sources' => false] as $key => $needed) {
            $list = $all[$key] ?? null;
            if ($list === null && ! $needed) {
                continue;
            }
            if (! is_array($list) || ! array_is_list($list) || $list === [] || count($list) > 12) {
                $say($key, 'list');

                continue;
            }
            foreach ($list as $n => $one) {
                $fine = match ($key) {
                    'paths' => self::path($one, true),
                    'sources' => self::line($one, 300) && str_starts_with($one, 'https://'),
                    default => self::line($one, 200),
                };
                $fine || $say("$key.$n", $key === 'paths' ? 'path' : 'text');
            }
        }
        if (array_key_exists('ways', $all)) {
            is_array($all['ways']) && array_filter($all['ways'], is_string(...)) === $all['ways'] && array_diff($all['ways'], ['set', 'sets', 'setr', 'seta', 'setu']) === [] || $say('ways', 'choice');
        }
        $keys = [];
        $groups = $all['groups'] ?? null;
        if (! is_array($groups) || ! array_is_list($groups) || $groups === [] || count($groups) > 60) {
            $say('groups', 'list');
            $groups = [];
        }
        foreach ($groups as $n => $group) {
            if (! is_array($group)) {
                $say("groups.$n", 'object');

                continue;
            }
            $known($group, ['name', 'fields'], "groups.$n");
            self::text($group['name'] ?? null) || $say("groups.$n.name", 'text');
            if (! is_array($group['fields'] ?? null) || $group['fields'] === [] || count($group['fields']) > 500) {
                $say("groups.$n.fields", 'object');

                continue;
            }
            foreach ($group['fields'] as $key => $field) {
                $at = "groups.$n.fields.$key";
                self::line((string) $key, 200) && ! isset($keys[$key]) || $say($at, 'key');
                if (! is_array($field)) {
                    $say($at, 'object');

                    continue;
                }
                $keys[$key] = $field;
                $known($field, self::FIELD, $at);
                self::field($field, $at, $say);
            }
        }
        $sets = $all['sets'] ?? [];
        if (! is_array($sets) || ! array_is_list($sets) || count($sets) > 20) {
            $say('sets', 'list');
            $sets = [];
        }
        foreach ($sets as $n => $set) {
            if (! is_array($set) || ! is_array($set['values'] ?? null) || $set['values'] === []) {
                $say("sets.$n", 'object');

                continue;
            }
            $known($set, ['name', 'about', 'values'], "sets.$n");
            self::text($set['name'] ?? null) || $say("sets.$n.name", 'text');
            self::text($set['about'] ?? null) || $say("sets.$n.about", 'text');
            foreach ($set['values'] as $key => $value) {
                if (! isset($keys[$key]) || ! in_array($keys[$key]['kind'] ?? '', self::KINDS, true)) {
                    $say("sets.$n.values.$key", 'key');
                } elseif (! self::value($value, $keys[$key])) {
                    $say("sets.$n.values.$key", 'value');
                }
            }
        }

        return $found;
    }

    /** @param  array<string, mixed>  $field */
    private static function field(array $field, string $at, callable $say): void
    {
        $kind = $field['kind'] ?? null;
        in_array($kind, self::KINDS, true) || $say("$at.kind", 'kind');
        foreach (['name', 'help'] as $key) {
            array_key_exists($key, $field) && ! self::text($field[$key]) && $say("$at.$key", 'text');
        }
        foreach (['min', 'max', 'long'] as $key) {
            array_key_exists($key, $field) && ! is_int($field[$key]) && ! is_float($field[$key]) && $say("$at.$key", 'number');
        }
        array_key_exists('filled', $field) && ! is_bool($field['filled']) && $say("$at.filled", 'switch');
        array_key_exists('unit', $field) && ! in_array($field['unit'], self::UNITS, true) && $say("$at.unit", 'unit');
        foreach (['on', 'off', 'since', 'until'] as $key) {
            array_key_exists($key, $field) && ! self::line($field[$key], 20) && $say("$at.$key", 'text');
        }
        if (array_key_exists('pattern', $field) && (! self::line($field['pattern'], 200) || @preg_match(self::pattern($field['pattern']), '') === false)) {
            $say("$at.pattern", 'pattern');
        }
        if (array_key_exists('words', $field) && (! is_array($field['words']) || ! array_is_list($field['words']) || array_filter($field['words'], fn ($word) => ! self::line($word, 40)) !== [])) {
            $say("$at.words", 'list');
        }
        if ($kind === 'choice') {
            $choices = $field['choices'] ?? null;
            if (! is_array($choices) || $choices === [] || count($choices) > 200) {
                $say("$at.choices", 'choices');
            } else {
                foreach ($choices as $value => $name) {
                    self::text($name) && self::line((string) $value, 100) || $say("$at.choices.$value", 'text');
                }
            }
        } elseif (array_key_exists('choices', $field)) {
            $say("$at.choices", 'unknown');
        }
        if (array_key_exists('default', $field) && in_array($kind, self::KINDS, true) && ! self::value($field['default'], $field)) {
            $say("$at.default", 'value');
        }
    }

    /** Would this be a value for the field? Defaults and ready sets must be. */
    private static function value(mixed $value, array $field): bool
    {
        if ($field['kind'] === 'list') {
            return is_array($value) && array_is_list($value) && array_filter($value, fn ($one) => ! is_string($one)) === [];
        }

        return is_string($value) && match ($field['kind']) {
            'switch' => Form::on($value) !== null,
            'int' => preg_match('/^-?\d{1,18}$/D', $value) === 1 || in_array($value, (array) ($field['words'] ?? []), true),
            'number' => preg_match('/^-?\d{1,18}(\.\d{1,12})?$/D', $value) === 1 || in_array($value, (array) ($field['words'] ?? []), true),
            'choice' => is_array($field['choices'] ?? null) && array_key_exists($value, $field['choices']),
            default => mb_strlen($value) <= 2000,
        };
    }

    public static function pattern(string $pattern): string
    {
        return '~'.str_replace('~', '\~', $pattern).'~Du';
    }

    private static function line(mixed $text, int $longest): bool
    {
        return is_string($text) && $text !== '' && mb_check_encoding($text, 'UTF-8') && mb_strlen($text) <= $longest && ! preg_match('/[\x00-\x1F\x7F]/', $text);
    }

    /** English, or an object with "en" and any of the other languages. */
    private static function text(mixed $text): bool
    {
        if (! is_array($text)) {
            return self::line($text, 400);
        }

        return isset($text['en']) && array_diff(array_keys($text), self::LANGUAGES) === [] && array_filter($text, fn ($one) => ! self::line($one, 400)) === [];
    }

    private static function path(mixed $path, bool $stars): bool
    {
        return self::line($path, 200) && preg_match('~^[^/\\\\]+(/[^/\\\\]+)*$~D', $path) && ! preg_match('~(^|/)\.{1,2}(/|$)~', $path) && ($stars || ! str_contains($path, '*'));
    }
}
