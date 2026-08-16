<?php

declare(strict_types=1);

namespace App\Twig;

use Sylius\Component\Locale\Context\LocaleContextInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

/**
 * Udostępnia szablonom takson oglądanej kategorii. Sylius podaje go tylko komponentom
 * wewnątrz strony, a <title> i metatagi powstają w layoucie, poza ich zasięgiem.
 */
final class TaxonSeoExtension extends AbstractExtension
{
    private const TAXON_ROUTE = 'sylius_shop_product_index';

    /**
     * @param TaxonRepositoryInterface<TaxonInterface> $taxonRepository
     */
    public function __construct(
        private readonly RequestStack $requestStack,
        private readonly TaxonRepositoryInterface $taxonRepository,
        private readonly LocaleContextInterface $localeContext,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('app_current_taxon', $this->currentTaxon(...)),
        ];
    }

    public function currentTaxon(): ?TaxonInterface
    {
        $request = $this->requestStack->getCurrentRequest();
        if (null === $request || self::TAXON_ROUTE !== $request->attributes->get('_route')) {
            return null;
        }

        $slug = $request->attributes->get('slug');
        if (!is_string($slug)) {
            return null;
        }

        return $this->taxonRepository->findOneBySlug($slug, $this->localeContext->getLocaleCode());
    }
}
