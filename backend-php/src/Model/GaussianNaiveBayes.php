<?php

declare(strict_types=1);

namespace App\Model;

/**
 * scikit-learn GaussianNB: per class, log prior + sum of Gaussian log-likelihoods,
 * then a numerically stable softmax (log-sum-exp) to turn scores into probabilities.
 */
final class GaussianNaiveBayes extends Classifier
{
    /**
     * @param list<float>       $prior class priors
     * @param list<list<float>> $theta per-class feature means
     * @param list<list<float>> $var   per-class feature variances (already smoothed by sklearn)
     */
    public function __construct(
        array $features,
        array $classes,
        array $meta,
        private readonly array $prior,
        private readonly array $theta,
        private readonly array $var,
    ) {
        parent::__construct($features, $classes, $meta);
    }

    public function predictProba(array $x): array
    {
        $scores = [];
        foreach ($this->prior as $c => $prior) {
            $s = log($prior);
            foreach ($x as $j => $value) {
                $v = $this->var[$c][$j];
                $s += -0.5 * log(2.0 * M_PI * $v) - (($value - $this->theta[$c][$j]) ** 2) / (2.0 * $v);
            }
            $scores[] = $s;
        }
        $max = max($scores);
        $exp = array_map(static fn (float $s): float => exp($s - $max), $scores);
        $sum = array_sum($exp);

        return array_map(static fn (float $e): float => $e / $sum, $exp);
    }
}
