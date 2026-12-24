<?php

declare(strict_types=1);

namespace Config\Formats;

/** What a format found in a text. */
final class Sheet
{
    /** @var array<string, Entry> */
    public array $entries = [];

    /** @var array<string, array{at: int, indent: string, empty?: bool}> group of settings => where a new one goes; '' is the file itself */
    public array $places = [];

    /** @var list<Entry> the second and later ones of settings that are there more than once */
    public array $again = [];

    /** @var array<string, string> small letters => the id as it is written, for games that do not care */
    private array $small = [];

    public function __construct(public readonly bool $caseless = false) {}

    public function add(Entry $entry): void
    {
        $id = $this->find($entry->id) ?? $entry->id;
        if (isset($this->entries[$id])) {
            // Which of the two counts is the game's business. We do not guess.
            $this->entries[$id] = $this->entries[$id]->closed('twice');
            $this->again[] = $entry;

            return;
        }
        $this->entries[$id] = $entry;
        $this->small[strtolower($id)] = $id;
    }

    /** The id as the file writes it. */
    public function find(string $id): ?string
    {
        return isset($this->entries[$id]) ? $id : ($this->caseless ? $this->small[strtolower($id)] ?? null : null);
    }

    public function get(string $id): ?Entry
    {
        $id = $this->find($id);

        return $id === null ? null : $this->entries[$id];
    }

    public function place(string $group): ?string
    {
        if (isset($this->places[$group])) {
            return $group;
        }
        foreach ($this->caseless ? array_keys($this->places) : [] as $name) {
            if (strcasecmp((string) $name, $group) === 0) {
                return (string) $name;
            }
        }

        return null;
    }
}
