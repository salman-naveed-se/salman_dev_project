<?php

declare(strict_types=1);

namespace App\Model;

use App\Http\HttpException;

/**
 * Validates the prediction form and builds every model input feature by name.
 * Mirrors research/utils.py (build_feature_vector + engineered_features) exactly.
 */
final class FeatureBuilder
{
    /** Numeric inputs with their allowed [min, max] range. */
    public const RANGES = [
        'Elevation' => [1000, 4000],
        'Aspect' => [0, 360],
        'Slope' => [0, 90],
        'Horizontal_Distance_To_Hydrology' => [0, 1500],
        'Vertical_Distance_To_Hydrology' => [-300, 700],
        'Horizontal_Distance_To_Roadways' => [0, 8000],
        'Hillshade_9am' => [0, 255],
        'Hillshade_Noon' => [0, 255],
        'Hillshade_3pm' => [0, 255],
        'Horizontal_Distance_To_Fire_Points' => [0, 8000],
    ];

    /**
     * @param array<array-key, mixed>|null $input the JSON form: 10 numbers + Wilderness_Area (0-3) + Soil_Type (0-39)
     * @return array<string, float> every raw (54) and engineered (8) feature, keyed by name
     */
    public static function build(?array $input): array
    {
        if ($input === null) {
            throw new HttpException('Request body must be a JSON object.', 400);
        }
        $f = [];
        foreach (self::RANGES as $name => [$lo, $hi]) {
            if (!array_key_exists($name, $input)) {
                throw new HttpException("Missing field: {$name}", 400);
            }
            if (!is_int($input[$name]) && !is_float($input[$name]) && !(is_string($input[$name]) && is_numeric($input[$name]))) {
                throw new HttpException("{$name} must be a number.", 400);
            }
            $v = (float) $input[$name];
            if ($v < $lo || $v > $hi) {
                throw new HttpException("{$name} must be between {$lo} and {$hi}.", 400);
            }
            $f[$name] = $v;
        }

        // One-hot encode the two categorical inputs: exactly one 1 per block.
        foreach (['Wilderness_Area' => 4, 'Soil_Type' => 40] as $key => $size) {
            $raw = $input[$key] ?? null;
            if (!is_int($raw) && !(is_string($raw) && ctype_digit($raw))) {
                throw new HttpException("{$key} must be an integer index.", 400);
            }
            $idx = (int) $raw;
            if ($idx < 0 || $idx >= $size) {
                throw new HttpException("{$key} must be between 0 and " . ($size - 1) . '.', 400);
            }
            for ($i = 0; $i < $size; $i++) {
                $f["{$key}_{$i}"] = $i === $idx ? 1.0 : 0.0;
            }
        }

        // Our contribution: engineered distance features (same order and formulas as Python).
        $hh = $f['Horizontal_Distance_To_Hydrology'];
        $vh = $f['Vertical_Distance_To_Hydrology'];
        $road = $f['Horizontal_Distance_To_Roadways'];
        $fire = $f['Horizontal_Distance_To_Fire_Points'];
        $f['Euclidean_Distance_To_Hydrology'] = sqrt($hh * $hh + $vh * $vh);
        $f['Elevation_Above_Hydrology'] = $f['Elevation'] - $vh;
        $f['Hydrology_Plus_Fire'] = $hh + $fire;
        $f['Hydrology_Minus_Fire'] = abs($hh - $fire);
        $f['Hydrology_Plus_Road'] = $hh + $road;
        $f['Hydrology_Minus_Road'] = abs($hh - $road);
        $f['Fire_Plus_Road'] = $fire + $road;
        $f['Fire_Minus_Road'] = abs($fire - $road);

        return $f;
    }

    /**
     * Pick the features a model needs, in the model's training order.
     *
     * @param array<string, float> $features
     * @param list<string>         $order
     * @return list<float>
     */
    public static function vector(array $features, array $order): array
    {
        return array_map(static fn (string $name): float => $features[$name], $order);
    }
}
