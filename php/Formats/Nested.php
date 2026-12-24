<?php

declare(strict_types=1);

namespace Config\Formats;

use Config\Refused;

/** Formats with groups in groups. A setting is called by its way there: "chunks.auto-save-interval"; a part with a dot stands in quotes. */
abstract class Nested extends Format
{
    public static function join(string $group, string $key): string
    {
        if ($key === '' || strpbrk($key, '."') !== false) {
            $key = '"'.addcslashes($key, '"\\').'"';
        }

        return $group === '' ? $key : "$group.$key";
    }

    /** @return array{string, string} the group and the key */
    protected static function split(string $id): array
    {
        if (preg_match('/^(?:(.*)\.)?("(?:[^"\\\\]|\\\\.)*"|[^."]+)$/s', $id, $found) !== 1) {
            return ['', $id];
        }

        return [$found[1], $found[2][0] === '"' ? stripcslashes(substr($found[2], 1, -1)) : $found[2]];
    }

    /**
     * The deepest group on the way that is there, and the names of those that are not.
     *
     * @return array{string, list<string>}
     */
    protected static function reach(Sheet $sheet, string $group): array
    {
        $names = [];
        while (! isset($sheet->places[$group])) {
            // A setting with a value cannot hold others.
            throw_if($group === '' || isset($sheet->entries[$group]), Refused::class, 'place');
            [$group, $name] = self::split($group);
            array_unshift($names, $name);
        }

        return [$group, $names];
    }

    /**
     * A list of texts in brackets, in the way the old one is written.
     *
     * @param  list<string>  $parts  ready to be written
     */
    protected static function brackets(array $parts, string $old, string $eol): string
    {
        if ($parts === []) {
            return '[]';
        }
        if (preg_match('/^\[\s*?(\r\n|\n|\r)([ \t]*)/', $old, $inner) && preg_match('/([ \t]*)]$/', $old, $outer)) {
            $comma = preg_match('/,\s*]$/', $old) ? ',' : '';

            return '['.$inner[1].$inner[2].implode(','.$inner[1].$inner[2], $parts).$comma.$inner[1].$outer[1].']';
        }
        $room = str_starts_with($old, '[ ') ? ' ' : '';

        return '['.$room.implode(', ', $parts).$room.']';
    }
}
