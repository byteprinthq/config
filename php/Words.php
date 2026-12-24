<?php

declare(strict_types=1);

namespace Config;

/** The texts of the descriptions in the language of the person. English is the key, and what is shown when a language misses one. */
final class Words
{
    /** @var array<string, string>|null */
    private ?array $words = null;

    public readonly string $language;

    public function __construct(string $language)
    {
        // The panel calls simplified Chinese "zh".
        $language = str_starts_with($language, 'zh') ? 'zh-Hans' : $language;
        $this->language = in_array($language, Description::LANGUAGES, true) ? $language : 'en';
    }

    /** @param  string|array<string, string>|null  $text */
    public function say(string|array|null $text): ?string
    {
        if (is_array($text)) {
            return $text[$this->language] ?? $text['en'];
        }
        if ($text === null || $this->language === 'en') {
            return $text;
        }
        $this->words ??= json_decode((string) @file_get_contents(dirname(__DIR__)."/games/words/$this->language.json"), true) ?: [];

        return $this->words[$text] ?? $text;
    }
}
