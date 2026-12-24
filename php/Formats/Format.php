<?php

declare(strict_types=1);

namespace Config\Formats;

use Config\Refused;

/**
 * A way of writing settings into a text. A format never writes the whole text again: it says where a value stands and how a
 * new one is written, so everything else stays as it was, byte for byte.
 */
abstract class Format
{
    protected const string NUMBER = '/^-?(0|[1-9]\d*)(\.\d+)?([eE][+-]?\d+)?$/D';

    /** @param  array<string, mixed>  $options  comments: above, below or none; caseless: bool; tuple: key of a one-line list */
    final public function __construct(protected readonly array $options = []) {}

    /** @param  array<string, mixed>  $options */
    public static function named(string $name, array $options = []): self
    {
        return match ($name) {
            'properties' => new Properties($options),
            'ini' => new Ini($options),
            'json' => new Json($options),
            'yaml' => new Yaml($options),
            'toml' => new Toml($options),
            'cfg' => new Cfg($options),
            default => throw new Refused('format'),
        };
    }

    public const array NAMES = ['properties', 'ini', 'json', 'yaml', 'toml', 'cfg'];

    /** @throws Refused broken, when the text is not what it says it is */
    abstract public function read(string $text): Sheet;

    /**
     * The value as it stands in the file.
     *
     * @param  string|list<string>  $value
     * @param  string  $type  text, number, bool, word (written without quotes) or list
     */
    abstract public function write(string|array $value, string $type, ?Entry $entry): string;

    /**
     * The text with one setting more.
     *
     * @param  string|list<string>  $value
     */
    abstract public function insert(string $text, Sheet $sheet, string $id, string|array $value, string $type): string;

    protected function sheet(): Sheet
    {
        return new Sheet((bool) ($this->options['caseless'] ?? false));
    }

    /** No sign that could end the line or hide something. */
    protected static function line(string $value): string
    {
        if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]|\xC2[\x80-\x9F]|\xE2\x80[\xA8\xA9]/', $value) || ! mb_check_encoding($value, 'UTF-8')) {
            throw new Refused('characters');
        }

        return $value;
    }

    protected static function eol(string $text): string
    {
        return preg_match('/\r\n|\n|\r/', $text, $found) ? $found[0] : "\n";
    }

    /** @return iterable<int, string> where a line begins => the line without its end */
    protected static function lines(string $text): iterable
    {
        $at = 0;
        foreach (preg_split('/(\r\n|\n|\r)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [] as $n => $part) {
            if ($n % 2 === 0) {
                yield $at => $part;
            }
            $at += strlen($part);
        }
    }

    /** @param  array{at: int, indent: string}  $place */
    protected static function put(string $text, array $place, string $line): string
    {
        $eol = self::eol($text);
        $before = substr($text, 0, $place['at']);
        $after = substr($text, $place['at']);
        $open = $before !== '' && ! preg_match('/[\r\n]$/', $before);

        return $before.($open ? $eol : '').$line.($after === '' || ! preg_match('/^[\r\n]/', $after) ? $eol : '').$after;
    }

    /** The words of comment lines, without the signs in front. */
    protected static function said(array $lines): string
    {
        $words = array_map(fn (string $line): string => trim(preg_replace('~^\s*(?:#+|;+|//+)\s?~', '', $line) ?? ''), $lines);

        return mb_substr(trim(implode(' ', array_filter($words, fn (string $line): bool => $line !== '' && ! preg_match('/^[\W_]+$/u', $line)))), 0, 600);
    }
}
