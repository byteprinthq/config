<?php

declare(strict_types=1);

namespace Config\Formats;

use Config\Refused;

/** key=value under [groups]. A setting in a group is called "[group]key". One key can hold a whole list: OptionSettings=(A=1,B="x"). */
final class Ini extends Format
{
    public function read(string $text): Sheet
    {
        $sheet = $this->sheet();
        $below = ($this->options['comments'] ?? 'above') === 'below';
        $group = '';
        $said = [];
        $last = null;
        $sheet->places[''] = ['at' => 0, 'indent' => ''];
        foreach (self::lines($text) as $at => $line) {
            if (preg_match('/^\s*(?:[#;]|\/\/)/', $line)) {
                $said[] = $line;
                $sheet->places[$group]['at'] = $at + strlen($line);

                continue;
            }
            if ($below && $last !== null && $said !== []) {
                $sheet->entries[$last] = $this->with($sheet->entries[$last], self::said($said));
            }
            $comment = $below ? '' : self::said($said);
            $said = [];
            $last = null;
            if (trim($line) === '') {
                continue;
            }
            if (preg_match('/^\s*\[(.+)]\s*$/', $line, $found)) {
                $group = $sheet->place($found[1]) ?? $found[1];
                $sheet->places[$group] = ['at' => $at + strlen($line), 'indent' => ''];

                continue;
            }
            $sheet->places[$group]['at'] = $at + strlen($line);
            if (! preg_match('/^(\s*([^=]*?)[ \t]*=[ \t]*)(.*?)\s*$/s', $line, $found) || $found[2] === '') {
                continue;
            }
            $start = $at + strlen($found[1]);
            if ($found[2] === ($this->options['tuple'] ?? null)) {
                $this->tuple($sheet, $start, $found[3]);

                continue;
            }
            $id = ($group === '' ? '' : "[$group]").$found[2];
            $quoted = preg_match('/^"([^"]*)"$/D', $found[3], $inner) === 1;
            // The rest of the line is the value: these games do not know comments behind it.
            $entry = new Entry($id, $start, strlen($found[3]), $quoted ? $inner[1] : $found[3], 'text', $quoted ? '"' : '', null, $comment);
            $sheet->add($entry);
            $last = $sheet->find($id);
        }
        if ($below && $last !== null && $said !== []) {
            $sheet->entries[$last] = $this->with($sheet->entries[$last], self::said($said));
        }

        return $sheet;
    }

    public function write(string|array $value, string $type, ?Entry $entry): string
    {
        $style = $entry->style ?? '';
        if (isset($this->options['tuple'])) {
            return $this->member($value, $type, $style, $entry !== null);
        }
        $value = trim(self::line(is_array($value) ? implode(',', $value) : $value));
        if ($style === '"') {
            throw_if(str_contains($value, '"'), Refused::class, 'quotes');

            return "\"$value\"";
        }

        return $value;
    }

    public function insert(string $text, Sheet $sheet, string $id, string|array $value, string $type): string
    {
        if (isset($this->options['tuple'])) {
            $place = $sheet->places['()'] ?? throw new Refused('place');
            $new = ($place['empty'] ? '' : ',').$id.'='.$this->write($value, $type, null);

            return substr($text, 0, $place['at']).$new.substr($text, $place['at']);
        }
        [$group, $key] = preg_match('/^\[(.+)](.+)$/', $id, $found) ? [$found[1], $found[2]] : ['', $id];
        $line = $key.'='.$this->write($value, $type, null);
        $name = $sheet->place($group);
        if ($name === null) {
            $eol = self::eol($text);

            return $text.($text === '' || preg_match('/[\r\n]$/', $text) ? '' : $eol).($text === '' ? '' : $eol)."[$group]$eol$line$eol";
        }

        return self::put($text, $sheet->places[$name], $line);
    }

    private function with(Entry $entry, string $said): Entry
    {
        return new Entry($entry->id, $entry->start, $entry->length, $entry->value, $entry->type, $entry->style, $entry->closed, $said);
    }

    private function tuple(Sheet $sheet, int $start, string $raw): void
    {
        $end = strlen($raw) - 1;
        if ($end < 1 || $raw[0] !== '(' || $raw[$end] !== ')') {
            throw new Refused('broken');
        }
        $quoted = '"(?:[^"\\\\]|\\\\.)*"';
        $at = 1;
        while ($at < $end) {
            if (! preg_match("/\G\s*([A-Za-z_][\w.\[\]]*)\s*=\s*($quoted|\((?:[^()\"]|$quoted)*\)|[^,()\"]*?)\s*(?=[,)])/s", $raw, $found, PREG_OFFSET_CAPTURE, $at)) {
                throw new Refused('broken');
            }
            [$value, $offset] = $found[2];
            $first = $value[0] ?? '';
            $sheet->add(match ($first) {
                '"' => new Entry($found[1][0], $start + $offset, strlen($value), substr($value, 1, -1), 'text', '"', str_contains($value, '\\') ? 'shape' : null),
                '(' => $this->members($found[1][0], $start + $offset, $value),
                default => new Entry($found[1][0], $start + $offset, strlen($value), $value),
            });
            $at = $found[0][1] + strlen($found[0][0]) + 1;
        }
        $sheet->places['()'] = ['at' => $start + $end, 'indent' => '', 'empty' => trim(substr($raw, 1, $end - 1)) === ''];
    }

    private function members(string $id, int $start, string $raw): Entry
    {
        $inside = trim(substr($raw, 1, -1));
        $parts = $inside === '' ? [] : array_map(trim(...), explode(',', $inside));
        $quoted = $parts !== [] && array_all($parts, fn (string $part): bool => preg_match('/^"[^"\\\\]*"$/D', $part) === 1);
        $simple = $quoted || array_all($parts, fn (string $part): bool => preg_match('/^[\w.\-]+$/D', $part) === 1);

        return new Entry($id, $start, strlen($raw), $quoted ? array_map(fn (string $part): string => substr($part, 1, -1), $parts) : $parts, 'list', $quoted ? '("' : '(', $simple ? null : 'shape');
    }

    /** @param  string|list<string>  $value */
    private function member(string|array $value, string $type, string $style, bool $there): string
    {
        if (is_array($value)) {
            foreach ($value as $one) {
                throw_unless(preg_match('/^[\w.\-]+$/D', $one), Refused::class, 'characters');
            }

            return '('.implode(',', $style === '("' ? array_map(fn (string $one): string => "\"$one\"", $value) : $value).')';
        }
        self::line($value);
        if ($there ? $style === '"' : $type === 'text') {
            // Whether the game knows a sign for a quote inside quotes is not written anywhere, so there is none.
            throw_if(strpbrk($value, '"\\') !== false, Refused::class, 'quotes');

            return "\"$value\"";
        }
        throw_unless(preg_match('/^[\w.+\-]*$/D', $value), Refused::class, 'characters');

        return $value;
    }
}
