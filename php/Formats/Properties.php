<?php

declare(strict_types=1);

namespace Config\Formats;

/** Java's .properties: escapes, three ways to part key and value, lines that go on after a backslash. */
final class Properties extends Format
{
    public function read(string $text): Sheet
    {
        $sheet = $this->sheet();
        $size = strlen($text);
        $at = 0;
        while ($at < $size) {
            $at += strspn($text, " \t\f\r\n", $at);
            if ($at >= $size) {
                break;
            }
            if ($text[$at] === '#' || $text[$at] === '!') {
                $at += strcspn($text, "\r\n", $at);

                continue;
            }
            $begin = $at;
            $at = $this->until($text, $at, " \t\f=:\r\n");
            $key = substr($text, $begin, $at - $begin);
            $at += strspn($text, " \t\f", $at);
            if ($at < $size && ($text[$at] === '=' || $text[$at] === ':')) {
                $at++;
                $at += strspn($text, " \t\f", $at);
            }
            $start = $at;
            $at = $this->until($text, $at, "\r\n");
            $sheet->add(new Entry($this->plain($key), $start, $at - $start, $this->plain(substr($text, $start, $at - $start))));
        }
        $sheet->places[''] = ['at' => $size, 'indent' => ''];

        return $sheet;
    }

    public function write(string|array $value, string $type, ?Entry $entry): string
    {
        $value = is_array($value) ? implode(',', $value) : $value;
        self::line(str_replace("\n", '', $value));
        $value = strtr($value, ['\\' => '\\\\', "\n" => '\n', "\t" => '\t', '=' => '\=', ':' => '\:', '#' => '\#', '!' => '\!']);
        $value = preg_replace('/^ /', '\\ ', $value) ?? '';

        // Every version of Java reads this, whatever it takes for the encoding of the file.
        return preg_replace_callback('/[^\x00-\x7F]/u', function (array $sign): string {
            $units = str_split(bin2hex(mb_convert_encoding($sign[0], 'UTF-16BE', 'UTF-8')), 4);

            return implode('', array_map(fn (string $unit): string => '\u'.strtoupper($unit), $units));
        }, $value) ?? '';
    }

    public function insert(string $text, Sheet $sheet, string $id, string|array $value, string $type): string
    {
        $key = str_replace(' ', '\ ', $this->write($id, 'text', null));

        return self::put($text, $sheet->places[''], $key.'='.$this->write($value, $type, null));
    }

    /** The first of these signs that has no backslash in front. */
    private function until(string $text, int $at, string $signs): int
    {
        $size = strlen($text);
        while (($at += strcspn($text, $signs.'\\', $at)) < $size && $text[$at] === '\\') {
            $at += substr($text, $at + 1, 2) === "\r\n" ? 3 : 2;
        }

        return min($at, $size);
    }

    private function plain(string $raw): string
    {
        if (! mb_check_encoding($raw, 'UTF-8')) {
            $raw = mb_convert_encoding($raw, 'UTF-8', 'ISO-8859-1');
        }

        return preg_replace_callback('/((?:\\\\u[0-9a-fA-F]{4})+)|\\\\(\r\n[ \t\f]*|[\r\n][ \t\f]*|.)/su', function (array $found): string {
            if (($found[1] ?? '') !== '') {
                return mb_convert_encoding((string) hex2bin(str_replace('\u', '', $found[1])), 'UTF-8', 'UTF-16BE');
            }
            if (preg_match('/^[\r\n]/', $found[2])) {
                return '';
            }

            return ['t' => "\t", 'n' => "\n", 'r' => "\r", 'f' => "\f"][$found[2]] ?? $found[2];
        }, $raw) ?? $raw;
    }
}
