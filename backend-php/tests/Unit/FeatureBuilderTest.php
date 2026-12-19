<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\HttpException;
use App\Model\FeatureBuilder;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FeatureBuilderTest extends TestCase
{
    public const GOOD = [
        'Elevation' => 2596, 'Aspect' => 51, 'Slope' => 3, 'Horizontal_Distance_To_Hydrology' => 258,
        'Vertical_Distance_To_Hydrology' => 0, 'Horizontal_Distance_To_Roadways' => 510,
        'Hillshade_9am' => 221, 'Hillshade_Noon' => 232, 'Hillshade_3pm' => 148,
        'Horizontal_Distance_To_Fire_Points' => 6279, 'Wilderness_Area' => 0, 'Soil_Type' => 28,
    ];

    public function testBuildsAll62FeaturesWithOneHotBlocks(): void
    {
        $f = FeatureBuilder::build(self::GOOD);
        self::assertCount(54 + 8, $f);
        self::assertSame(1.0, $f['Wilderness_Area_0']);
        self::assertSame(1.0, $f['Soil_Type_28']);
        self::assertSame(1.0, array_sum(array_filter($f, static fn ($k) => str_starts_with($k, 'Soil_Type_'), ARRAY_FILTER_USE_KEY)));
    }

    public function testEngineeredFeatures(): void
    {
        $f = FeatureBuilder::build(['Horizontal_Distance_To_Hydrology' => 300, 'Vertical_Distance_To_Hydrology' => 400] + self::GOOD);
        self::assertEqualsWithDelta(500.0, $f['Euclidean_Distance_To_Hydrology'], 1e-9);   // 3-4-5 triangle
        self::assertSame(2196.0, $f['Elevation_Above_Hydrology']);                         // 2596 - 400
        self::assertSame(abs(300.0 - 6279.0), $f['Hydrology_Minus_Fire']);
        self::assertSame(6279.0 + 510.0, $f['Fire_Plus_Road']);
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function invalidInputs(): iterable
    {
        $missing = self::GOOD;
        unset($missing['Slope']);
        yield 'missing field' => [$missing, 'Missing field: Slope'];
        yield 'out of range' => [['Slope' => 120] + self::GOOD, 'Slope must be between 0 and 90.'];
        yield 'not a number' => [['Elevation' => 'high'] + self::GOOD, 'Elevation must be a number.'];
        yield 'soil index too big' => [['Soil_Type' => 40] + self::GOOD, 'Soil_Type must be between 0 and 39.'];
        yield 'wilderness not integer' => [['Wilderness_Area' => 1.5] + self::GOOD, 'Wilderness_Area must be an integer index.'];
    }

    /** @param array<string, mixed> $input */
    #[DataProvider('invalidInputs')]
    public function testRejectsInvalidInput(array $input, string $message): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage($message);
        FeatureBuilder::build($input);
    }

    public function testRejectsMissingBody(): void
    {
        $this->expectException(HttpException::class);
        FeatureBuilder::build(null);
    }
}
