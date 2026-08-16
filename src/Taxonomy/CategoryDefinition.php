<?php

declare(strict_types=1);

namespace App\Taxonomy;

/**
 * A single node of the shop category tree, as it should exist in the taxonomy.
 */
final readonly class CategoryDefinition
{
    /**
     * @param array<string, CategoryTranslation> $translations keyed by locale
     * @param list<self> $children
     */
    public function __construct(
        public string $code,
        public array $translations,
        public array $children = [],
    ) {
    }
}
