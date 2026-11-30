<?php

namespace App\Services\Markaz;

use Carbon\CarbonImmutable;

class MarkazHistoryWindow
{
    public static function isOpen(): bool
    {
        $hour = CarbonImmutable::now('Asia/Jakarta')->hour;

        return $hour >= 1 && $hour < 4;
    }

    public static function nextOpening(): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Jakarta');
        $opening = $now->startOfDay()->addHour();

        return $now < $opening ? $opening : $opening->addDay();
    }
}
