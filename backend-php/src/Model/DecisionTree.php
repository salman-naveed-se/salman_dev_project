<?php

declare(strict_types=1);

namespace App\Model;

/**
 * scikit-learn DecisionTreeClassifier, exported as parallel arrays (left, right, feature, threshold, value).
 * Same rule as sklearn: go left when x[feature] <= threshold, stop at a leaf (left == -1).
 */
final class DecisionTree extends Classifier
{
    /**
     * @param list<int>               $left
     * @param list<int>               $right
     * @param list<int>               $feature
     * @param list<float>             $threshold
     * @param list<list<float>|null>  $value   class probabilities at leaves, null at internal nodes
     */
    public function __construct(
        array $features,
        array $classes,
        array $meta,
        private readonly array $left,
        private readonly array $right,
        private readonly array $feature,
        private readonly array $threshold,
        private readonly array $value,
    ) {
        parent::__construct($features, $classes, $meta);
    }

    public function predictProba(array $x): array
    {
        $node = 0;
        while ($this->left[$node] !== -1) {
            $node = $x[$this->feature[$node]] <= $this->threshold[$node] ? $this->left[$node] : $this->right[$node];
        }

        return $this->value[$node] ?? throw new \LogicException("Leaf {$node} has no value.");
    }
}
