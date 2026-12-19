<?php

declare(strict_types=1);

namespace App\Model;

/** The 7 Covertype classes (UCI documentation) with a short description for the catalog. */
final class CoverTypes
{
    public const NAMES = [
        1 => 'Spruce/Fir',
        2 => 'Lodgepole Pine',
        3 => 'Ponderosa Pine',
        4 => 'Cottonwood/Willow',
        5 => 'Aspen',
        6 => 'Douglas-fir',
        7 => 'Krummholz',
    ];

    public const DESCRIPTIONS = [
        1 => 'Subalpine forest of Engelmann spruce and subalpine fir at high elevations.',
        2 => 'Dense stands of lodgepole pine on mid-elevation slopes; the most common class.',
        3 => 'Open ponderosa pine woodland on warmer, lower and drier sites.',
        4 => 'Riparian cottonwood and willow along streams; the rarest class.',
        5 => 'Quaking aspen groves, often after fire or on moist soils.',
        6 => 'Douglas-fir forest on cooler, lower-elevation north-facing slopes.',
        7 => 'Stunted, wind-shaped trees at the alpine treeline.',
    ];

    public static function name(int $label): string
    {
        return self::NAMES[$label] ?? 'Unknown';
    }
}
