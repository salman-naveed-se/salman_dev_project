<?php

declare(strict_types=1);

namespace App\Model;

/** A trained model exported from scikit-learn (research/train_model.py) and executed in PHP. */
abstract class Classifier
{
    /**
     * @param list<string>          $features input order used during training
     * @param list<int>             $classes  class labels in probability order
     * @param array<string, mixed>  $meta     key, label, metrics, ...
     */
    public function __construct(
        public readonly array $features,
        public readonly array $classes,
        public readonly array $meta,
    ) {
    }

    /**
     * @param list<float> $x one input row, ordered like $this->features
     * @return list<float> one probability per class
     */
    abstract public function predictProba(array $x): array;

    /**
     * Predict from the named features and return the top classes, best first.
     *
     * @param array<string, float> $features
     * @return array{prediction: int, name: string, confidence: float, probabilities: list<array{class: int, name: string, probability: float}>}
     */
    public function predict(array $features): array
    {
        $proba = $this->predictProba(FeatureBuilder::vector($features, $this->features));
        $ranked = [];
        foreach ($this->classes as $i => $label) {
            $ranked[] = ['class' => $label, 'name' => CoverTypes::name($label), 'probability' => round($proba[$i], 4)];
        }
        usort($ranked, static fn (array $a, array $b): int => $b['probability'] <=> $a['probability']);

        return [
            'prediction' => $ranked[0]['class'],
            'name' => $ranked[0]['name'],
            'confidence' => $ranked[0]['probability'],
            'probabilities' => $ranked,
        ];
    }
}
