<?php

namespace App\Support;

final class SqlLike
{
    /** A literal substring pattern for a LIKE predicate with ESCAPE '!'. */
    public static function contains(string $value): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value).'%';
    }
}
