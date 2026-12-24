<?php

declare(strict_types=1);

namespace Config;

use Config\Formats\Entry;
use Config\Formats\Format;
use Config\Formats\Sheet;

/** A settings file: its bytes, what stands in it, and how it looks with other values. */
final readonly class Document
{
    public const int LARGEST = 1_000_000;

    private const string UTF8 = "\xEF\xBB\xBF";

    private const string WIDE = "\xFF\xFE";

    private function __construct(private Format $format, private string $text, private string $mark, public Sheet $sheet) {}

    /** @throws Refused large, encoding or broken */
    public static function open(string $bytes, Format $format): self
    {
        throw_if(strlen($bytes) > self::LARGEST, Refused::class, 'large');
        $mark = '';
        $text = $bytes;
        if (str_starts_with($bytes, self::UTF8)) {
            [$mark, $text] = [self::UTF8, substr($bytes, 3)];
        } elseif (str_starts_with($bytes, self::WIDE)) {
            // Windows and Unreal write files like this as soon as a sign is not English.
            [$mark, $text] = [self::WIDE, mb_convert_encoding(substr($bytes, 2), 'UTF-8', 'UTF-16LE')];
            throw_if(self::WIDE.mb_convert_encoding($text, 'UTF-16LE', 'UTF-8') !== $bytes, Refused::class, 'encoding');
        }
        throw_if(str_contains($text, "\0"), Refused::class, 'encoding');

        return new self($format, $text, $mark, $format->read($text));
    }

    public function bytes(): string
    {
        return $this->mark.($this->mark === self::WIDE ? mb_convert_encoding($this->text, 'UTF-16LE', 'UTF-8') : $this->text);
    }

    /**
     * The same file with other values. It is read again afterwards: when anything else than the asked changed, nothing is given back.
     *
     * @param  array<array-key, array{value: string|list<string>, type: string}>  $changes  id => what it shall be
     */
    public function with(array $changes): self
    {
        $text = $this->text;
        $raws = $new = [];
        foreach ($changes as $id => $change) {
            $entry = $this->sheet->get((string) $id);
            if ($entry === null) {
                $new[(string) $id] = $change;

                continue;
            }
            throw_if($entry->closed !== null, Refused::class, 'closed', ['key' => $id]);
            $raws[$entry->start] = [$entry, $this->written($id, $change, $entry)];
        }
        krsort($raws);
        foreach ($raws as $start => [$entry, $raw]) {
            $text = substr_replace($text, $raw, $start, $entry->length);
        }
        foreach ($new as $id => $change) {
            try {
                $text = $this->format->insert($text, $this->format->read($text), $id, $change['value'], $change['type']);
            } catch (Refused $problem) {
                throw new Refused($problem->why, ['key' => $id]);
            }
        }
        $after = new self($this->format, $text, $this->mark, $this->format->read($text));
        $this->compare($after, $changes);

        return $after;
    }

    /**
     * The text with dots instead of secrets, for people to look at. It is no settings file any more.
     *
     * @param  list<string>  $ids
     */
    public function masked(array $ids, string $dots, self $other): string
    {
        $spans = [];
        $again = array_filter($this->sheet->again, fn (Entry $entry): bool => in_array($this->sheet->find($entry->id), $ids, true));
        foreach ([...array_map(fn (string $id): Entry => $this->sheet->entries[$id], $ids), ...$again] as $entry) {
            if ($entry->value !== '' && $entry->value !== []) {
                $spans[$entry->start] = [$entry->length, $other->sheet->get($entry->id)?->value === $entry->value ? '•••' : $dots];
            }
        }
        krsort($spans);
        $text = $this->text;
        foreach ($spans as $start => [$length, $with]) {
            $text = substr_replace($text, $with, $start, $length);
        }

        return $text;
    }

    /** @param  array{value: string|list<string>, type: string}  $change */
    private function written(string|int $id, array $change, Entry $entry): string
    {
        try {
            return $this->format->write($change['value'], $change['type'], $entry);
        } catch (Refused $problem) {
            throw new Refused($problem->why, ['key' => (string) $id]);
        }
    }

    /** @param  array<array-key, array{value: string|list<string>, type: string}>  $changes */
    private function compare(self $after, array $changes): void
    {
        $want = [];
        foreach ($changes as $id => $change) {
            $want[$this->sheet->find((string) $id) ?? (string) $id] = $change['value'];
        }
        $entries = $after->sheet->entries;
        foreach ($entries as $id => $entry) {
            $old = $this->sheet->entries[$id] ?? null;
            $same = array_key_exists($id, $want)
                ? $this->alike($entry->value, $want[$id]) && $entry->closed === null
                : $old !== null && $entry->value === $old->value && $entry->type === $old->type && $entry->closed === $old->closed;
            throw_unless($same, Refused::class, 'unsafe', ['key' => (string) $id]);
        }
        throw_if(array_diff_key($this->sheet->entries, $entries) !== [] || array_diff_key($want, $entries) !== [], Refused::class, 'unsafe');
    }

    /**
     * @param  string|list<string>  $is
     * @param  string|list<string>  $want
     */
    private function alike(string|array $is, string|array $want): bool
    {
        if (is_array($is) !== is_array($want)) {
            $is = implode(',', (array) $is);
            $want = implode(',', (array) $want);
        }

        return $is === $want || (is_string($is) && is_string($want) && (trim($is) === trim($want) || (is_numeric($is) && is_numeric($want) && (float) $is === (float) $want)));
    }
}
