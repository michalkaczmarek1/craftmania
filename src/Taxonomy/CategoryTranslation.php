<?php

declare(strict_types=1);

namespace App\Taxonomy;

/**
 * Treść kategorii w jednym języku. Slug jest pojedynczym segmentem — pełną ścieżkę
 * składa się z przodków. Pola opisowe są opcjonalne: gdy zostaną pominięte,
 * synchronizacja ich nie dotyka, więc ręczne zmiany z panelu przetrwają.
 */
final readonly class CategoryTranslation
{
    public function __construct(
        public string $name,
        public string $slug,
        public ?string $description = null,
        public ?string $metaTitle = null,
        public ?string $metaDescription = null,
    ) {
    }
}
