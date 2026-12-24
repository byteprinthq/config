<?php

declare(strict_types=1);

namespace Config\Formats;

use Config\Refused;

final class Toml extends Nested
{
    private const string KEY = '(?:[A-Za-z0-9_-]+|"(?:[^"\\\\\r\n]|\\\\.)*"|\'[^\'\r\n]*\')';

    private const string TEXT = '(?:"(?:[^"\\\\\r\n]|\\\\.)*"|\'[^\'\r\n]*\')';

    public function read(string $text): Sheet
    {
        $sheet = $this->sheet();
        $sheet->places[''] = ['at' => 0, 'indent' => ''];
        [$group, $at, $size, $said, $many] = ['', 0, strlen($text), [], []];
        while ($at < $size) {
            if (preg_match('/\G[ \t]*(?:(#[^\r\n]*))?(?:\r\n|\n|\r|$)/D', $text, $found, 0, $at) && $found[0] !== '') {
                $said = ($found[1] ?? '') === '' ? [] : [...$said, $found[1]];
                $at += strlen($found[0]);

                continue;
            }
            $comment = self::said($said);
            $said = [];
            if (preg_match('/\G[ \t]*(\[\[?)[ \t]*('.self::KEY.'(?:[ \t]*\.[ \t]*'.self::KEY.')*)[ \t]*]]?[ \t]*(?:#[^\r\n]*)?(?=[\r\n]|$)/D', $text, $found, 0, $at)) {
                $group = $this->path($found[2]);
                if ($found[1] === '[[') {
                    // The first, second, third … of a kind.
                    $many[$group] = ($many[$group] ?? 0) + 1;
                    $group .= '.#'.$many[$group];
                }
                $at += strlen($found[0]);
                $sheet->places[$group] = ['at' => $at, 'indent' => ''];
            } elseif (preg_match('/\G([ \t]*)('.self::KEY.'(?:[ \t]*\.[ \t]*'.self::KEY.')*)[ \t]*=[ \t]*/', $text, $found, 0, $at)) {
                $start = $at + strlen($found[0]);
                $raw = $this->value($text, $start);
                $at = $start + strlen($raw);
                $id = $this->path($found[2]);
                $sheet->add($this->entry($group === '' ? $id : "$group.$id", $start, $raw, $comment));
                throw_unless(preg_match('/\G[ \t]*(?:#[^\r\n]*)?(?=[\r\n]|$)/D', $text, $rest, 0, $at), Refused::class, 'broken');
                $at += strlen($rest[0]);
                $sheet->places[$group] = ['at' => $at, 'indent' => $found[1]];
            } else {
                throw new Refused('broken');
            }
            preg_match('/\G(?:\r\n|\n|\r)?/', $text, $found, 0, $at);
            $at += strlen($found[0]);
        }

        return $sheet;
    }

    public function write(string|array $value, string $type, ?Entry $entry): string
    {
        if (is_array($value)) {
            return self::brackets(array_map(self::quote(...), $value), $entry->style ?? '', "\n");
        }
        if ($type === 'number' || $type === 'bool') {
            throw_unless(preg_match($type === 'bool' ? '/^(true|false)$/D' : self::NUMBER, $value), Refused::class, $type);

            // A number with a point stays one; for TOML that is another kind of number.
            return $type === 'number' && is_string($entry?->value) && str_contains($entry->value, '.') && ctype_digit(ltrim($value, '-')) ? "$value.0" : $value;
        }

        return self::quote($value);
    }

    public function insert(string $text, Sheet $sheet, string $id, string|array $value, string $type): string
    {
        [$group, $key] = self::split($id);
        $plain = fn (string $name): string => preg_match('/^[A-Za-z0-9_-]+$/D', $name) ? $name : self::quote($name);
        $key = $plain($key);
        $place = $sheet->places[$group] ?? null;
        if ($place === null) {
            // A new part at the end of the file.
            [$there, $names] = self::reach($sheet, $group);
            while ($there !== '') {
                [$there, $name] = self::split($there);
                array_unshift($names, $name);
            }
            $eol = self::eol($text);

            return $text.($text === '' || preg_match('/[\r\n]$/D', $text) ? '' : $eol).(trim($text) === '' ? '' : $eol).'['.implode('.', array_map($plain, $names)).']'.$eol.$key.' = '.$this->write($value, $type, null).$eol;
        }

        return self::put($text, $place, $place['indent'].$key.' = '.$this->write($value, $type, null));
    }

    private static function quote(string $value): string
    {
        self::line(str_replace(["\n", "\t"], '', $value));

        return '"'.strtr($value, ['\\' => '\\\\', '"' => '\"', "\n" => '\n', "\t" => '\t']).'"';
    }

    private function path(string $keys): string
    {
        preg_match_all('/'.self::KEY.'/', $keys, $found);

        return array_reduce($found[0], fn (string $way, string $key): string => self::join($way, in_array($key[0], ['"', "'"], true) ? $this->plain($key) : $key), '');
    }

    /** The value that begins here, over as many lines as it takes. */
    private function value(string $text, int $at): string
    {
        $first = substr($text, $at, 3);
        if ($first === '"""' || $first === "'''") {
            $pattern = $first === '"""' ? '/\G"""(?:[^\\\\]|\\\\.)*?"""{0,2}/s' : "/\G'''.*?'''/s";
        } elseif ($first !== '' && ($first[0] === '[' || $first[0] === '{')) {
            $pattern = '/\G(\[(?:[^\[\]{}"\'#]|#[^\r\n]*|'.self::TEXT.'|(?1))*]|\{(?:[^\[\]{}"\'#]|#[^\r\n]*|'.self::TEXT.'|(?1))*\})/';
        } else {
            $pattern = '/\G(?:'.self::TEXT.'|[^\s#"\'\[\]{},=]+(?: \d\d:[\d:.+\-Z]+)?)/';
        }
        throw_unless(preg_match($pattern, $text, $found, 0, $at), Refused::class, 'broken');

        return $found[0];
    }

    private function entry(string $id, int $start, string $raw, string $said): Entry
    {
        $size = strlen($raw);
        $first = $raw[0];
        if ($first === '[') {
            $simple = preg_match('/^\[\s*(?:'.self::TEXT.'\s*(?:,\s*'.self::TEXT.'\s*)*,?\s*)?]$/D', $raw) === 1;
            preg_match_all('/'.self::TEXT.'/', $raw, $found);

            return new Entry($id, $start, $size, $simple ? array_map($this->plain(...), $found[0]) : [], 'list', $raw, $simple ? null : 'shape', $said);
        }
        if ($first === '{' || str_starts_with($raw, '"""') || str_starts_with($raw, "'''")) {
            return new Entry($id, $start, $size, $raw, 'text', '', 'shape', $said);
        }
        if ($first === '"' || $first === "'") {
            return new Entry($id, $start, $size, $this->plain($raw), 'text', $first, null, $said);
        }
        $type = in_array($raw, ['true', 'false'], true) ? 'bool' : (preg_match(self::NUMBER, $raw) ? 'number' : 'text');

        // Dates, numbers with _ or in other systems: readable, but ours to look at only.
        return new Entry($id, $start, $size, $raw, $type, '', $type === 'text' ? 'shape' : null, $said);
    }

    private function plain(string $raw): string
    {
        if ($raw[0] === "'") {
            return substr($raw, 1, -1);
        }

        return preg_replace_callback('/\\\\(?:u([0-9a-fA-F]{4})|U([0-9a-fA-F]{8})|(.))/s', fn (array $found): string => isset($found[3])
            ? ['b' => "\x08", 't' => "\t", 'n' => "\n", 'f' => "\f", 'r' => "\r", 'e' => "\e"][$found[3]] ?? $found[3]
            : (string) mb_chr((int) hexdec(($found[2] ?? '') ?: $found[1]), 'UTF-8'), substr($raw, 1, -1)) ?? '';
    }
}
