<?php

declare(strict_types=1);

namespace Config\Formats;

use Config\Refused;

/** The part of YAML that settings files are made of. Whatever goes beyond it is shown and stays closed. */
final class Yaml extends Nested
{
    private const string QUOTED = '(?:"(?:[^"\\\\]|\\\\.)*"|\'(?:[^\']|\'\')*\')';

    public function read(string $text): Sheet
    {
        $sheet = $this->sheet();
        /** @var list<array{string, int}> $lines */
        $lines = [];
        foreach (self::lines($text) as $at => $line) {
            $lines[] = [$line, $at];
        }
        /** @var list<array{int, string}> $open the groups we stand in: how far in, and their name */
        $open = [[-1, '']];
        $sheet->places[''] = ['at' => strlen(rtrim($text)), 'indent' => ''];
        [$said, $deep] = [[], null];
        for ($n = 0; $n < count($lines); $n++) {
            [$line, $at] = $lines[$n];
            if (trim($line) === '' || $line[0] === '%') {
                $said = [];

                continue;
            }
            if (preg_match('/^\s*#/', $line)) {
                $said[] = $line;

                continue;
            }
            if (preg_match('/^---\s*(?:#.*)?$/', $line) && $deep === null) {
                continue;
            }
            $comment = self::said($said);
            $said = [];
            if (! preg_match('/^( *)('.self::QUOTED.'|[^\s#\-?:,\[\]{}&*!|>\'"%@`][^#]*?|[\-?:](?=[^\s])[^#]*?)[ \t]*:(?=[ \t]|$)[ \t]*(.*)$/s', $line, $found)) {
                throw new Refused('broken');
            }
            $in = strlen($found[1]);
            while (end($open)[0] >= $in) {
                array_pop($open);
            }
            throw_if($deep !== null && $in > $deep && end($open)[0] !== $deep, Refused::class, 'broken');
            throw_if($open === [], Refused::class, 'broken');
            $group = end($open)[1];
            $key = in_array($found[2][0], ['"', "'"], true) ? $this->plain($found[2]) : $found[2];
            $id = self::join($group, $key);
            $value = $found[3];
            $start = $at + strlen($line) - strlen($value);
            $deep = $in;
            $sheet->places[$group] = ['at' => $at, 'indent' => $found[1]];
            $this->grow($sheet, $open, $lines[$n]);
            if ($value === '' || $value[0] === '#') {
                $next = $this->next($lines, $n);
                if ($next !== null && preg_match('/^( *)-(?:[ \t]|$)/', $lines[$next][0], $dash) && strlen($dash[1]) >= $in) {
                    $n = $this->items($sheet, $id, $lines, $n, strlen($dash[1]), $value !== '', $comment);
                    $this->grow($sheet, $open, $lines[$n]);

                    continue;
                }
                if ($next !== null && strspn($lines[$next][0], ' ') > $in) {
                    $open[] = [$in, $id];

                    continue;
                }
                $sheet->add(new Entry($id, $at + strlen($found[1].$found[2]) + strpos(substr($line, strlen($found[1].$found[2])), ':') + 1, 0, '', 'null', ' ', $value === '' ? null : 'shape', $comment));

                continue;
            }
            $n = $this->scalar($sheet, $id, $lines, $n, $start, $value, $in, $text, $comment);
            $this->grow($sheet, $open, $lines[$n]);
        }

        return $sheet;
    }

    public function write(string|array $value, string $type, ?Entry $entry): string
    {
        $style = $entry->style ?? '';
        if (is_array($value)) {
            $parts = array_map(fn (string $one): string => $this->scalarText($one, '', true), $value);
            if ($parts !== [] && str_starts_with($style, '-')) {
                [, $eol, $indent] = explode('|', $style);

                return implode('', array_map(fn (string $part): string => "$eol$indent- $part", $parts));
            }

            return ($style === ' ' || str_starts_with($style, '-') ? ' ' : '').'['.implode(', ', $parts).']';
        }
        if ($type === 'number' || $type === 'bool') {
            throw_unless(preg_match($type === 'bool' ? '/^(true|false)$/D' : self::NUMBER, $value), Refused::class, $type);
            $raw = $value;
        } else {
            $raw = $this->scalarText($value, $style, $type === 'text');
        }

        return ($style === ' ' ? ' ' : '').$raw;
    }

    public function insert(string $text, Sheet $sheet, string $id, string|array $value, string $type): string
    {
        [$group, $key] = self::split($id);
        [$group, $missing] = self::reach($sheet, $group);
        $place = $sheet->places[$group];
        $line = '';
        foreach ($missing as $deep => $name) {
            $line .= $place['indent'].str_repeat('  ', $deep).$this->scalarText($name, '', true).':'.self::eol($text);
        }
        $line .= $place['indent'].str_repeat('  ', count($missing)).$this->scalarText($key, '', true).': '.$this->write($value, $type, null);

        return $group === '' && trim($text) === '' ? $text.$line.self::eol($text) : self::put($text, $place, $line);
    }

    /**
     * @param  list<array{string, int}>  $lines
     */
    private function next(array $lines, int $n): ?int
    {
        for ($n++; $n < count($lines); $n++) {
            if (! preg_match('/^\s*(?:#|$)/', $lines[$n][0])) {
                return $n;
            }
        }

        return null;
    }

    /**
     * Every group around a value that ends here goes at least this far.
     *
     * @param  list<array{int, string}>  $open
     * @param  array{string, int}  $line
     */
    private function grow(Sheet $sheet, array $open, array $line): void
    {
        foreach ($open as [, $group]) {
            $sheet->places[$group]['at'] = $line[1] + strlen($line[0]);
        }
    }

    /**
     * A list below its key, one line each.
     *
     * @param  list<array{string, int}>  $lines
     * @return int the last line that belongs to it
     */
    private function items(Sheet $sheet, string $id, array $lines, int $n, int $in, bool $commented, string $said): int
    {
        [$line, $at] = $lines[$n];
        $start = $at + strlen(rtrim($line));
        [$parts, $simple, $last] = [[], ! $commented, $n];
        for ($i = $n + 1; $i < count($lines); $i++) {
            $one = $lines[$i][0];
            if (preg_match('/^\s*(?:#|$)/', $one)) {
                // A comment between two of them: a new list would lose it.
                $between = $this->next($lines, $i);
                if ($between === null || ! preg_match('/^ {'.$in.'}(?:-(?:\s|$)| )/', $lines[$between][0])) {
                    break;
                }
                $simple = false;

                continue;
            }
            $depth = strspn($one, ' ');
            if ($depth === $in && preg_match('/^ *-(?:[ \t]+(.*))?$/s', $one, $found)) {
                $raw = rtrim($found[1] ?? '');
                $whole = preg_match('/^(?:'.self::QUOTED.'|[^\s"\'\[\]{}&*!|>%@`#,?:\-][^#]*|-[^\s#][^#]*)$/sD', $raw) === 1;
                $simple = $simple && $whole && ! preg_match('/^[^"\'].*:(?:\s|$)/s', $raw);
                $parts[] = $whole ? $this->plain($raw) : $raw;
            } elseif ($depth > $in) {
                $simple = false;
            } else {
                break;
            }
            $last = $i;
        }
        $end = $lines[$last][1] + strlen(rtrim($lines[$last][0]));
        $eol = $lines[$n + 1][1] - $at - strlen($line) === 2 ? "\r\n" : "\n";
        $sheet->add(new Entry($id, $start, $end - $start, $parts, 'list', '-|'.$eol.'|'.str_repeat(' ', $in), $simple ? null : 'shape', $said));

        return $last;
    }

    /**
     * @param  list<array{string, int}>  $lines
     * @return int the last line that belongs to it
     */
    private function scalar(Sheet $sheet, string $id, array $lines, int $n, int $start, string $value, int $in, string $text, string $said): int
    {
        $first = $value[0];
        $last = $n;
        // Lines further in belong to this value, however it is written.
        while (isset($lines[$last + 1]) && (trim($lines[$last + 1][0]) === '' || strspn($lines[$last + 1][0], ' ') > $in)) {
            $last++;
        }
        while ($last > $n && preg_match('/^\s*(?:#|$)/', $lines[$last][0]) && $first !== '|' && $first !== '>') {
            $last--;
        }
        $long = $last > $n;
        if ($first === '"' || $first === "'") {
            if (preg_match('/\G'.self::QUOTED.'/s', $text, $found, 0, $start) !== 1) {
                throw new Refused('broken');
            }
            $raw = $found[0];
            $simple = strpbrk($raw, "\r\n") === false;
            for ($last = $n; isset($lines[$last + 1]) && $lines[$last + 1][1] <= $start + strlen($raw); $last++);
            $rest = substr($lines[$last][0], $start + strlen($raw) - $lines[$last][1]);
            throw_unless(preg_match('/^\s*(?:#.*)?$/s', $rest), Refused::class, 'broken');
            $sheet->add(new Entry($id, $start, strlen($raw), $this->plain($raw), 'text', $first, $simple ? null : 'shape', $said));

            return $last;
        }
        if ($first === '[') {
            $simple = ! $long && preg_match('/^(\[(?:\s*(?:'.self::QUOTED.'|[^\s"\'\[\]{}&*!|>%@`#,?:][^\[\]{},#"\']*?)\s*(?:,|(?=])))*\s*])\s*(?:#.*)?$/sD', $value, $found) === 1;
            if ($simple) {
                preg_match_all('/'.self::QUOTED.'|[^\s,\[\]][^,\[\]]*/s', $found[1], $parts);
                $sheet->add(new Entry($id, $start, strlen($found[1]), array_map(fn (string $part): string => $this->plain(rtrim($part)), $parts[0]), 'list', '[', null, $said));

                return $n;
            }
        }
        preg_match('/^(.*?)\s*(?:(?<=\s)#.*)?$/s', $value, $found);
        $raw = $found[1];
        if ($long || strpbrk($first, '[]{}&*!|>%@`,') !== false || ($first === '-' && ($raw === '-' || $raw[1] === ' ')) || preg_match('/:(?:\s|$)/', $raw)) {
            throw_if(! $long && preg_match('/:(?:\s|$)/', $raw) && strpbrk($first, '{&*![') === false, Refused::class, 'broken');
            $sheet->add(new Entry($id, $start, strlen($raw), $raw === '{}' ? '' : $raw, 'text', '', 'shape', $said));

            return $last;
        }
        $type = match (true) {
            in_array($raw, ['true', 'false'], true) => 'bool',
            preg_match(self::NUMBER, $raw) === 1 => 'number',
            in_array($raw, ['~', 'null'], true) => 'null',
            default => 'text',
        };
        $sheet->add(new Entry($id, $start, strlen($raw), $type === 'null' ? '' : $raw, $type, '', null, $said));

        return $n;
    }

    /** With quotes where they are needed. $strict: a text that looks like a number or a yes stays a text. */
    private function scalarText(string $value, string $style, bool $strict): string
    {
        self::line(str_replace(["\n", "\t"], '', $value));
        if (strpbrk($value, "\n\t") !== false || $style === '"') {
            return '"'.strtr($value, ['\\' => '\\\\', '"' => '\"', "\n" => '\n', "\t" => '\t']).'"';
        }
        $plain = preg_match('/^[^\s#\-?:,\[\]{}&*!|>\'"%@`]|^-(?=\d)/u', $value) && ! preg_match('/: | #|[:\s]$|[\[\]{},]/', $value);
        $other = preg_match('/^(?:true|false|yes|no|on|off|y|n|null|~|[-+.]?\d[\d_.,:eExXa-fA-F+\-]*|\.(?:inf|nan))$/iD', $value) === 1;
        if ($style !== "'" && $plain && ! ($strict && $other)) {
            return $value;
        }

        return "'".str_replace("'", "''", $value)."'";
    }

    private function plain(string $raw): string
    {
        $first = $raw[0] ?? '';
        if ($first === "'") {
            return str_replace("''", "'", substr($raw, 1, -1));
        }
        if ($first !== '"') {
            return $raw;
        }

        return preg_replace_callback('/\\\\(?:x([0-9a-fA-F]{2})|u([0-9a-fA-F]{4})|U([0-9a-fA-F]{8})|(.))/su', fn (array $found): string => isset($found[4])
            ? ['0' => "\0", 'a' => "\x07", 'b' => "\x08", 't' => "\t", 'n' => "\n", 'v' => "\v", 'f' => "\f", 'r' => "\r", 'e' => "\e", 'N' => "\u{85}", '_' => "\u{A0}"][$found[4]] ?? $found[4]
            : (string) mb_chr((int) hexdec(($found[3] ?? '') ?: ($found[2] ?? '') ?: $found[1]), 'UTF-8'), substr($raw, 1, -1)) ?? '';
    }
}
