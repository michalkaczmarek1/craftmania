<?php

declare(strict_types=1);

namespace App\Entity\Taxonomy;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Sylius\Component\Taxonomy\Model\TaxonTranslation as BaseTaxonTranslation;

#[ORM\Entity]
#[ORM\Table(name: 'sylius_taxon_translation')]
class TaxonTranslation extends BaseTaxonTranslation
{
    /**
     * Sylius nie ma własnych pól SEO dla taksonów — dokładamy je tutaj,
     * żeby każda kategoria mogła mieć własny <title> i meta description.
     */
    #[ORM\Column(name: 'meta_title', type: Types::STRING, length: 255, nullable: true)]
    private ?string $metaTitle = null;

    #[ORM\Column(name: 'meta_description', type: Types::STRING, length: 320, nullable: true)]
    private ?string $metaDescription = null;

    public function getMetaTitle(): ?string
    {
        return $this->metaTitle;
    }

    public function setMetaTitle(?string $metaTitle): void
    {
        $this->metaTitle = $metaTitle;
    }

    public function getMetaDescription(): ?string
    {
        return $this->metaDescription;
    }

    public function setMetaDescription(?string $metaDescription): void
    {
        $this->metaDescription = $metaDescription;
    }
}
