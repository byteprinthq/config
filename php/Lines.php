<?php

declare(strict_types=1);

namespace Config;

/** What is different between two texts, line by line. */
final class Lines
{
    private const int LARGEST = 1500;

    /** @return list<array{line: int, before: list<string>, after: list<string>}> */
    public static function between(string $before, string $after): array
    {
        [$a, $b] = [self::cut($before), self::cut($after)];
        $top = 0;
        while (isset($a[$top], $b[$top]) && $a[$top] === $b[$top]) {
            $top++;
        }
        [$enda, $endb] = [count($a), count($b)];
        while ($enda > $top && $endb > $top && $a[$enda - 1] === $b[$endb - 1]) {
            $enda--;
            $endb--;
        }
        $a = array_slice($a, $top, $enda - $top);
        $b = array_slice($b, $top, $endb - $top);
        if ($a === [] && $b === []) {
            return [];
        }
        if (count($a) > self::LARGEST || count($b) > self::LARGEST) {
            return [['line' => $top + 1, 'before' => $a, 'after' => $b]];
        }

        return self::parts($a, $b, $top);
    }

    /** @return list<string> */
    private static function cut(string $text): array
    {
        return $text === '' ? [] : (preg_split('/\r\n|\n|\r/', $text) ?: []);
    }

    /**
     * The longest common run of lines, and what lies between.
     *
     * @param  list<string>  $a
     * @param  list<string>  $b
     * @return list<array{line: int, before: list<string>, after: list<string>}>
     */
    private static function parts(array $a, array $b, int $top): array
    {
        [$n, $m] = [count($a), count($b)];
        $width = $m + 1;
        // Two bytes a field: a table of 1500 by 1500 takes 4.5 MB this way instead of 36.
        $table = str_repeat("\0\0", ($n + 1) * $width);
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $at = 2 * ($i * $width + $j);
                if ($a[$i] === $b[$j]) {
                    $from = $at + 2 * $width + 2;
                    $best = (ord($table[$from]) | ord($table[$from + 1]) << 8) + 1;
                } else {
                    [$down, $right] = [$at + 2 * $width, $at + 2];
                    $best = max(ord($table[$down]) | ord($table[$down + 1]) << 8, ord($table[$right]) | ord($table[$right + 1]) << 8);
                }
                $table[$at] = chr($best & 255);
                $table[$at + 1] = chr($best >> 8);
            }
        }
        // Only now: a short function takes the table as it is when it is made.
        $get = fn (int $i, int $j): int => ord($table[2 * ($i * $width + $j)]) | ord($table[2 * ($i * $width + $j) + 1]) << 8;
        $all = [];
        $part = null;
        [$i, $j] = [0, 0];
        while ($i < $n || $j < $m) {
            if ($i < $n && $j < $m && $a[$i] === $b[$j]) {
                if ($part !== null) {
                    $all[] = $part;
                    $part = null;
                }
                $i++;
                $j++;

                continue;
            }
            $part ??= ['line' => $top + $j + 1, 'before' => [], 'after' => []];
            if ($i < $n && ($j >= $m || $get($i + 1, $j) >= $get($i, $j + 1))) {
                $part['before'][] = $a[$i++];
            } else {
                $part['after'][] = $b[$j++];
            }
        }

        return $part === null ? $all : [...$all, $part];
    }
}
