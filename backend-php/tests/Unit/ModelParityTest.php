<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Model\FeatureBuilder;
use App\Model\ModelRegistry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Reproducibility check: the PHP implementations must return the SAME probabilities
 * as scikit-learn for 20 held-out test records (written by research/train_model.py).
 */
final class ModelParityTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function modelKeys(): iterable
    {
        yield 'decision tree' => ['decision_tree'];
        yield 'naive bayes' => ['naive_bayes'];
        yield 'proposed tree' => ['proposed_tree'];
    }

    #[DataProvider('modelKeys')]
    public function testPhpMatchesScikitLearn(string $key): void
    {
        $model = (new ModelRegistry(dirname(__DIR__, 2) . '/models'))->get($key);
        /** @var list<array{input: array<string, int>, true_class: int, expected: array<string, list<float>>}> $cases */
        $cases = json_decode((string) file_get_contents(dirname(__DIR__) . '/fixtures/parity.json'), true);
        self::assertCount(20, $cases);

        foreach ($cases as $i => $case) {
            $x = FeatureBuilder::vector(FeatureBuilder::build($case['input']), $model->features);
            $proba = $model->predictProba($x);
            foreach ($case['expected'][$key] as $c => $expected) {
                // Leaf values are stored with 4 decimals, so allow 1e-4.
                self::assertEqualsWithDelta($expected, $proba[$c], 1e-4, "case {$i}, class index {$c}");
            }
        }
    }

    public function testProbabilitiesSumToOne(): void
    {
        $registry = new ModelRegistry(dirname(__DIR__, 2) . '/models');
        foreach ($registry->keys() as $key) {
            $result = $registry->get($key)->predict(FeatureBuilder::build(FeatureBuilderTest::GOOD));
            $sum = array_sum(array_column($result['probabilities'], 'probability'));
            self::assertEqualsWithDelta(1.0, $sum, 1e-3, $key);
            self::assertSame($result['probabilities'][0]['class'], $result['prediction']);
        }
    }
}
