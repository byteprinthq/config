<?php

declare(strict_types=1);

namespace Config\Formats;

use Config\Refused;

/** JSON, also with comments and a comma after the last one, which some games allow. */
final class Json extends Nested
{
    private const string TEXT = '"(?:[^"\\\\\x00-\x1F]|\\\\(?:["\\\\\/bfnrt]|u[0-9a-fA-F]{4}))*"';

    private string $text = '';

    private int $at = 0;

    private string $said = '';

    private Sheet $sheet;

    public function read(string $text): Sheet
    {
        [$this->text, $this->at, $this->sheet] = [$text, 0, $this->sheet()];
        $this->space();
        $this->object('', 0);
        $this->space();
        throw_if($this->at < strlen($text), Refused::class, 'broken');

        return $this->sheet;
    }

    public function write(string|array $value, string $type, ?Entry $entry): string
    {
        if (is_array($value)) {
            return self::brackets(array_map(self::quote(...), $value), $entry->style ?? '', "\n");
        }
        if ($type === 'number' || $type === 'bool') {
            throw_unless(preg_match($type === 'bool' ? '/^(true|false)$/D' : self::NUMBER, $value), Refused::class, $type);

            return $value;
        }

        return self::quote($value);
    }

    public function insert(string $text, Sheet $sheet, string $id, string|array $value, string $type): string
    {
        [$group, $key] = self::split($id);
        [$group, $missing] = self::reach($sheet, $group);
        $place = $sheet->places[$group];
        $eol = self::eol($text);
        $line = self::quote($key).': '.$this->write($value, $type, null);
        foreach (array_reverse($missing, true) as $deep => $name) {
            $in = $place['indent'].str_repeat('  ', $deep);
            $line = self::quote($name).': {'.$eol.$in.'  '.$line.$eol.$in.'}';
        }
        $new = ($place['empty'] ? '' : ',').$eol.$place['indent'].$line;
        $after = substr($text, $place['at']);
        if ($place['empty'] && preg_match('/^[ \t]*}/', $after)) {
            $new .= $eol.substr($place['indent'], 0, -2);
        }

        return substr($text, 0, $place['at']).$new.$after;
    }

    private static function quote(string $value): string
    {
        self::line(str_replace(["\n", "\t"], '', $value));

        return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function object(string $group, int $deep): void
    {
        throw_if($deep > 30, Refused::class, 'broken');
        $line = substr($this->text, 0, $this->at);
        preg_match('/(?:^|[\r\n])([ \t]*)[^\r\n]*$/D', $line, $outer);
        $this->sign('{');
        $this->sheet->places[$group] = ['at' => $this->at, 'indent' => ($outer[1] ?? '').'  ', 'empty' => true];
        $this->space();
        while (! $this->is('}')) {
            if (preg_match('/(?:^|[\r\n])([ \t]+)$/D', substr($this->text, 0, $this->at), $inner)) {
                $this->sheet->places[$group]['indent'] = $inner[1];
            }
            $said = $this->said;
            $key = json_decode($this->take(self::TEXT));
            throw_unless(is_string($key), Refused::class, 'broken');
            $this->space();
            $this->sign(':');
            $this->space();
            $this->value(self::join($group, $key), $said, $deep);
            $this->sheet->places[$group]['at'] = $this->at;
            $this->sheet->places[$group]['empty'] = false;
            $this->space();
            if (! $this->is('}')) {
                $this->sign(',');
                $this->space();
            }
        }
        $this->at++;
    }

    private function value(string $id, string $said, int $deep): void
    {
        $start = $this->at;
        if ($this->is('{')) {
            $this->object($id, $deep + 1);

            return;
        }
        if ($this->is('[')) {
            [$parts, $simple] = $this->list($deep);
            $raw = substr($this->text, $start, $this->at - $start);
            $this->sheet->add(new Entry($id, $start, strlen($raw), $parts, 'list', $raw, $simple ? null : 'shape', $said));

            return;
        }
        if ($this->is('"')) {
            $raw = $this->take(self::TEXT);
            $value = json_decode($raw);
            throw_unless(is_string($value), Refused::class, 'broken');
            $this->sheet->add(new Entry($id, $start, strlen($raw), $value, 'text', '"', null, $said));

            return;
        }
        $raw = $this->take('(?:true|false|null|-?(?:0|[1-9]\d*)(?:\.\d+)?(?:[eE][+-]?\d+)?)(?![\w.])');
        $type = match ($raw) {
            'true', 'false' => 'bool', 'null' => 'null', default => 'number'
        };
        $this->sheet->add(new Entry($id, $start, strlen($raw), $type === 'null' ? '' : $raw, $type, '', null, $said));
    }

    /** @return array{list<string>, bool} the texts in it, and whether there is nothing else */
    private function list(int $deep): array
    {
        throw_if($deep > 30, Refused::class, 'broken');
        [$parts, $simple] = [[], true];
        $this->at++;
        $simple = ! $this->space();
        while (! $this->is(']')) {
            if ($this->is('"')) {
                $parts[] = (string) json_decode($this->take(self::TEXT));
            } elseif ($this->is('{') || $this->is('[')) {
                $simple = false;
                $kept = $this->sheet;
                $this->sheet = $this->sheet();
                $this->value('x', '', $deep + 1);
                $this->sheet = $kept;
            } else {
                $simple = false;
                $parts[] = $this->take('[\w.+-]+');
            }
            $simple = ! $this->space() && $simple;
            if (! $this->is(']')) {
                $this->sign(',');
                $simple = ! $this->space() && $simple;
            }
        }
        $this->at++;

        return [$parts, $simple];
    }

    /** Over white space and comments. True when there was a comment. */
    private function space(): bool
    {
        preg_match('~\G(?:\s+|//[^\r\n]*|/\*.*?\*/)*~s', $this->text, $found, 0, $this->at);
        $this->at += strlen($found[0]);
        $said = trim($found[0]);
        $this->said = self::said(preg_split('/\R/', str_replace(['/*', '*/'], '', $said)) ?: []);

        return $said !== '';
    }

    private function is(string $sign): bool
    {
        return ($this->text[$this->at] ?? '') === $sign;
    }

    private function sign(string $sign): void
    {
        throw_unless($this->is($sign), Refused::class, 'broken');
        $this->at++;
    }

    private function take(string $pattern): string
    {
        throw_unless(preg_match("/\G$pattern/", $this->text, $found, 0, $this->at), Refused::class, 'broken');
        $this->at += strlen($found[0]);

        return $found[0];
    }
}
