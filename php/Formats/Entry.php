<?php

declare(strict_types=1);

namespace Config\Formats;

/** One setting as it stands in the text: where its value begins and ends, and what it means. */
final readonly class Entry
{
    /**
     * @param  string|list<string>  $value
     * @param  string  $type  text, number, bool, null or list
     * @param  string  $style  how the value is written, for the format that made this entry
     * @param  string|null  $closed  why it can only be looked at: twice or shape
     * @param  string  $said  what the file itself says about it, in the comment beside it
     */
    public function __construct(
        public string $id,
        public int $start,
        public int $length,
        public string|array $value,
        public string $type = 'text',
        public string $style = '',
        public ?string $closed = null,
        public string $said = '',
    ) {}

    public function closed(string $why): self
    {
        return new self($this->id, $this->start, $this->length, $this->value, $this->type, $this->style, $why, $this->said);
    }
}
