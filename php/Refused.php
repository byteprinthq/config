<?php

declare(strict_types=1);

namespace Config;

use RuntimeException;

/** Something the person asked for cannot be done. The word is in every language under "stops". */
final class Refused extends RuntimeException
{
    /** @param  array<string, mixed>  $more */
    public function __construct(public readonly string $why, public readonly array $more = [], public readonly int $status = 422)
    {
        parent::__construct($why);
    }

    /** A "no" to a person is no failure of the extension: the panel writes nothing down. */
    public function report(): bool
    {
        return true;
    }
}
