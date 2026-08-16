<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Taxonomy\TaxonTranslation;
use App\Taxonomy\CategoryDefinition;
use App\Taxonomy\CategoryTranslation;
use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Taxonomy\Model\TaxonInterface;
use Sylius\Component\Taxonomy\Repository\TaxonRepositoryInterface;
use Sylius\Resource\Factory\FactoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:taxonomy:sync',
    description: 'Creates or updates the shop category tree under the menu root taxon.',
)]
final class SyncShopTaxonomyCommand extends Command
{
    private const ROOT_CODE = 'MENU_CATEGORY';

    private const LOCALES = ['pl_PL', 'en_US'];

    private int $created = 0;

    private int $updated = 0;

    /**
     * @param TaxonRepositoryInterface<TaxonInterface> $taxonRepository
     * @param FactoryInterface<TaxonInterface> $taxonFactory
     * @param FactoryInterface<TaxonTranslation> $taxonTranslationFactory
     */
    public function __construct(
        private readonly TaxonRepositoryInterface $taxonRepository,
        private readonly FactoryInterface $taxonFactory,
        private readonly FactoryInterface $taxonTranslationFactory,
        private readonly EntityManagerInterface $taxonManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Show what would change without touching the database')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $root = $this->taxonRepository->findOneBy(['code' => self::ROOT_CODE]);
        if (null === $root) {
            $io->error(sprintf('Root taxon "%s" not found.', self::ROOT_CODE));

            return Command::FAILURE;
        }

        $categories = $this->categories();

        $position = $this->firstFreePosition($root, $categories);
        foreach ($categories as $definition) {
            $this->syncTaxon($definition, $root, $position++, $io);
        }

        if (true === $input->getOption('dry-run')) {
            $io->warning(sprintf('Dry run: %d taxons would be created, %d updated. Nothing was saved.', $this->created, $this->updated));

            return Command::SUCCESS;
        }

        $this->taxonManager->flush();
        $io->success(sprintf('Taxonomy synced: %d created, %d updated.', $this->created, $this->updated));

        return Command::SUCCESS;
    }

    private function syncTaxon(CategoryDefinition $definition, TaxonInterface $parent, int $position, SymfonyStyle $io, int $depth = 0): void
    {
        $taxon = $this->taxonRepository->findOneBy(['code' => $definition->code]);

        if (null === $taxon) {
            $taxon = $this->taxonFactory->createNew();
            $taxon->setCode($definition->code);
            $this->taxonManager->persist($taxon);
            ++$this->created;
            $marker = '+';
        } else {
            ++$this->updated;
            $marker = '~';
        }

        $taxon->setParent($parent);
        $taxon->setPosition($position);
        $taxon->setEnabled(true);

        foreach (self::LOCALES as $locale) {
            $this->applyTranslation($taxon, $parent, $locale, $definition->translations[$locale]);
        }

        $io->writeln(sprintf('%s%s %s (%s)', str_repeat('  ', $depth), $marker, $definition->translations['pl_PL']->name, $definition->code));

        $childPosition = 0;
        foreach ($definition->children as $child) {
            $this->syncTaxon($child, $taxon, $childPosition++, $io, $depth + 1);
        }
    }

    /**
     * Nazwa i slug należą do kodu, więc nadpisujemy je zawsze. Opis i pola SEO tylko wtedy,
     * gdy definicja je podaje — inaczej każde uruchomienie kasowałoby teksty wpisane w panelu.
     */
    private function applyTranslation(TaxonInterface $taxon, TaxonInterface $parent, string $locale, CategoryTranslation $content): void
    {
        $translation = $this->resolveTranslation($taxon, $locale);
        $translation->setName($content->name);
        $translation->setSlug($this->buildSlug($parent, $locale, $content->slug));

        if (null !== $content->description) {
            $translation->setDescription($content->description);
        }

        if (null !== $content->metaTitle) {
            $translation->setMetaTitle($content->metaTitle);
        }

        if (null !== $content->metaDescription) {
            $translation->setMetaDescription($content->metaDescription);
        }
    }

    /**
     * Children of the menu root keep bare slugs; deeper levels are prefixed with the parent's path.
     */
    private function buildSlug(TaxonInterface $parent, string $locale, string $segment): string
    {
        if (self::ROOT_CODE === $parent->getCode()) {
            return $segment;
        }

        return $this->resolveTranslation($parent, $locale)->getSlug() . '/' . $segment;
    }

    private function resolveTranslation(TaxonInterface $taxon, string $locale): TaxonTranslation
    {
        foreach ($taxon->getTranslations() as $translation) {
            if ($translation instanceof TaxonTranslation && $translation->getLocale() === $locale) {
                return $translation;
            }
        }

        $translation = $this->taxonTranslationFactory->createNew();
        $translation->setLocale($locale);
        $taxon->addTranslation($translation);

        return $translation;
    }

    /**
     * Keeps the pre-existing children of the root ahead of the synced tree.
     *
     * @param list<CategoryDefinition> $categories
     */
    private function firstFreePosition(TaxonInterface $root, array $categories): int
    {
        $ownCodes = array_map(static fn (CategoryDefinition $definition): string => $definition->code, $categories);

        $position = 0;
        foreach ($root->getChildren() as $child) {
            if (in_array($child->getCode(), $ownCodes, true)) {
                continue;
            }

            $position = max($position, ($child->getPosition() ?? 0) + 1);
        }

        return $position;
    }

    /**
     * @return list<CategoryDefinition>
     */
    private function categories(): array
    {
        return [
            new CategoryDefinition('pamiatki_okolicznosciowe', [
                'pl_PL' => new CategoryTranslation(
                    'Pamiątki okolicznościowe',
                    'pamiatki-okolicznosciowe',
                    description: 'Oferujemy ręcznie robione pamiątki okolicznościowe na najważniejsze momenty w życiu – Pierwszą Komunię Świętą, chrzest, ślub, rocznicę czy narodziny dziecka. Nasze pamiątki tworzone są z dbałością o każdy detal i mogą być w pełni personalizowane – z imieniem, datą oraz dedykacją. To wyjątkowe prezenty, które pozostają piękną pamiątką na lata.',
                    metaTitle: 'Pamiątki okolicznościowe ręcznie robione i personalizowane',
                    metaDescription: 'Ręcznie robione pamiątki na komunię, chrzest, ślub i inne okazje. Personalizowane prezenty z imieniem i dedykacją.',
                ),
                'en_US' => new CategoryTranslation('Occasion keepsakes', 'occasion-keepsakes'),
            ], [
                new CategoryDefinition('pamiatka_komunii', [
                    'pl_PL' => new CategoryTranslation(
                        'Pamiątka Pierwszej Komunii Świętej',
                        'pamiatka-pierwszej-komunii-swietej',
                        description: 'Ręcznie robione pamiątki Pierwszej Komunii Świętej to wyjątkowy prezent na tę ważną uroczystość. Oferujemy personalizowane ramki komunijne z możliwością dodania imienia, daty i dedykacji. Delikatny styl i staranne wykonanie sprawiają, że pamiątka komunii pozostaje na całe życie.',
                        metaTitle: 'Pamiątka komunii personalizowana – ramki ręcznie robione',
                        metaDescription: 'Wyjątkowe pamiątki Pierwszej Komunii Świętej. Personalizowane ramki z imieniem i datą – idealny prezent na komunię.',
                    ),
                    'en_US' => new CategoryTranslation('First Communion keepsake', 'first-communion-keepsake'),
                ]),
                new CategoryDefinition('pamiatka_chrztu', [
                    'pl_PL' => new CategoryTranslation(
                        'Pamiątka Chrztu Świętego',
                        'pamiatka-chrztu-swietego',
                        description: 'Personalizowane pamiątki Chrztu Świętego to idealny prezent dla dziecka i rodziców. Tworzymy ręcznie wykonane ramki i dekoracje z imieniem, datą chrztu oraz dedykacją. To piękna i trwała pamiątka na wyjątkowy dzień.',
                        metaTitle: 'Pamiątka chrztu personalizowana – prezent na chrzest',
                        metaDescription: 'Ręcznie robione pamiątki chrztu świętego. Personalizowane ramki z dedykacją – wyjątkowy prezent na chrzest.',
                    ),
                    'en_US' => new CategoryTranslation('Baptism keepsake', 'baptism-keepsake'),
                ]),
                new CategoryDefinition('pamiatka_slubu', [
                    'pl_PL' => new CategoryTranslation(
                        'Pamiątka Ślubu',
                        'pamiatka-slubu',
                        description: 'Ręcznie robione pamiątki ślubu to wyjątkowy sposób na upamiętnienie tego ważnego dnia. Oferujemy personalizowane dekoracje i ramki z imionami pary młodej oraz datą ślubu. Idealny prezent ślubny pełen emocji i elegancji.',
                        metaTitle: 'Pamiątka ślubu personalizowana – prezent ślubny',
                        metaDescription: 'Personalizowane pamiątki ślubu – ręcznie robione ramki i dekoracje. Idealny prezent dla pary młodej.',
                    ),
                    'en_US' => new CategoryTranslation('Wedding keepsake', 'wedding-keepsake'),
                ]),
                new CategoryDefinition('pamiatka_rocznicy_slubu', [
                    'pl_PL' => new CategoryTranslation(
                        'Pamiątka Rocznicy Ślubu',
                        'pamiatka-rocznicy-slubu',
                        description: 'Pamiątki rocznicy ślubu to piękny sposób na uczczenie wspólnych lat. Nasze ręcznie robione, personalizowane ramki to wyjątkowy prezent na rocznicę ślubu – z możliwością dodania imion, daty i dedykacji.',
                        metaTitle: 'Pamiątka rocznicy ślubu – personalizowany prezent',
                        metaDescription: 'Ręcznie robione pamiątki rocznicy ślubu. Personalizowane ramki z imionami i datą – wyjątkowy prezent.',
                    ),
                    'en_US' => new CategoryTranslation('Wedding anniversary keepsake', 'wedding-anniversary-keepsake'),
                ]),
                new CategoryDefinition('pamiatka_narodzin', [
                    'pl_PL' => new CategoryTranslation(
                        'Pamiątka Narodzin / Metryczka',
                        'pamiatka-narodzin-metryczka',
                        description: 'Personalizowane metryczki i pamiątki narodzin dziecka to wyjątkowa dekoracja i prezent dla rodziców. Tworzymy ręcznie robione ramki z imieniem, datą urodzenia oraz szczegółami narodzin. Idealna pamiątka na całe życie.',
                        metaTitle: 'Metryczka dla dziecka – pamiątka narodzin personalizowana',
                        metaDescription: 'Personalizowane metryczki i pamiątki narodzin dziecka. Ręcznie robione dekoracje z imieniem i datą.',
                    ),
                    'en_US' => new CategoryTranslation('Birth keepsake', 'birth-keepsake'),
                ]),
                new CategoryDefinition('pamiatka_urodzin', [
                    'pl_PL' => new CategoryTranslation(
                        'Pamiątka Urodzin',
                        'pamiatka-urodzin',
                        description: 'Ręcznie robione pamiątki urodzin to oryginalny prezent dla bliskiej osoby. Personalizowane ramki z dedykacją i datą tworzą wyjątkową pamiątkę, która zostaje na długie lata.',
                        metaTitle: 'Pamiątka urodzin personalizowana – wyjątkowy prezent',
                        metaDescription: 'Ręcznie robione pamiątki urodzin. Personalizowane ramki z dedykacją – oryginalny prezent.',
                    ),
                    'en_US' => new CategoryTranslation('Birthday keepsake', 'birthday-keepsake'),
                ]),
            ]),
            new CategoryDefinition('prezenty_dla_bliskich', [
                'pl_PL' => new CategoryTranslation(
                    'Prezenty dla bliskich',
                    'prezenty-dla-bliskich',
                    description: 'Szukasz wyjątkowego prezentu dla bliskiej osoby? Oferujemy ręcznie robione i personalizowane prezenty dla mamy, taty, dziadków, nauczyciela i dzieci. Każdy produkt tworzony jest z sercem i dbałością o detale, dzięki czemu staje się niepowtarzalną pamiątką.',
                    metaTitle: 'Prezenty dla bliskich ręcznie robione i personalizowane',
                    metaDescription: 'Wyjątkowe prezenty dla mamy, taty, dziadków i nauczyciela. Ręcznie robione i personalizowane pamiątki.',
                ),
                'en_US' => new CategoryTranslation('Gifts for loved ones', 'gifts-for-loved-ones'),
            ], [
                new CategoryDefinition('prezent_dla_mamy', [
                    'pl_PL' => new CategoryTranslation(
                        'Prezent dla mamy',
                        'prezent-dla-mamy',
                        description: 'Personalizowane prezenty dla mamy to wyjątkowy sposób, aby wyrazić miłość i wdzięczność. Oferujemy ręcznie robione ramki, dekoracje i dodatki, które możesz dopasować do okazji.',
                        metaTitle: 'Prezent dla mamy personalizowany – ręcznie robiony',
                        metaDescription: 'Wyjątkowy prezent dla mamy – personalizowane ramki i dekoracje handmade. Idealne na każdą okazję.',
                    ),
                    'en_US' => new CategoryTranslation('Gift for mum', 'gift-for-mum'),
                ]),
                new CategoryDefinition('prezent_dla_taty', [
                    'pl_PL' => new CategoryTranslation(
                        'Prezent dla taty',
                        'prezent-dla-taty',
                        description: 'Oryginalne prezenty dla taty – ręcznie robione i personalizowane. Idealne na urodziny, Dzień Ojca lub inną okazję. Praktyczne i wyjątkowe pamiątki tworzone z dbałością o szczegóły.',
                        metaTitle: 'Prezent dla taty – personalizowany handmade',
                        metaDescription: 'Oryginalne prezenty dla taty – ręcznie robione i personalizowane. Idealne na urodziny i Dzień Ojca.',
                    ),
                    'en_US' => new CategoryTranslation('Gift for dad', 'gift-for-dad'),
                ]),
                new CategoryDefinition('prezent_dla_dziadkow', [
                    'pl_PL' => new CategoryTranslation(
                        'Prezent dla dziadków',
                        'prezent-dla-dziadkow',
                        description: 'Ręcznie robione prezenty dla babci i dziadka to piękna pamiątka pełna emocji. Personalizowane ramki i zestawy to idealny wybór na Dzień Babci i Dziadka lub inne rodzinne okazje.',
                        metaTitle: 'Prezent dla dziadków – personalizowane pamiątki',
                        metaDescription: 'Ręcznie robione prezenty dla babci i dziadka. Personalizowane ramki i zestawy pełne emocji.',
                    ),
                    'en_US' => new CategoryTranslation('Gift for grandparents', 'gift-for-grandparents'),
                ]),
                new CategoryDefinition('prezent_dla_nauczyciela', [
                    'pl_PL' => new CategoryTranslation(
                        'Prezent dla nauczyciela',
                        'prezent-dla-nauczyciela',
                        description: 'Wyjątkowe prezenty dla nauczyciela – ręcznie wykonane i personalizowane. Idealne jako podziękowanie na zakończenie roku szkolnego lub Dzień Nauczyciela.',
                        metaTitle: 'Prezent dla nauczyciela – podziękowanie handmade',
                        metaDescription: 'Personalizowane prezenty dla nauczyciela. Ręcznie robione upominki na zakończenie roku i Dzień Nauczyciela.',
                    ),
                    'en_US' => new CategoryTranslation('Gift for a teacher', 'gift-for-teacher'),
                ]),
                new CategoryDefinition('prezent_dla_dziecka', [
                    'pl_PL' => new CategoryTranslation(
                        'Prezent dla dziecka',
                        'prezent-dla-dziecka',
                        description: 'Personalizowane prezenty dla dzieci – ręcznie robione zabawki, dekoracje i dodatki. Idealne na urodziny, chrzest czy inne wyjątkowe okazje.',
                        metaTitle: 'Prezent dla dziecka – ręcznie robione zabawki i dodatki',
                        metaDescription: 'Personalizowane prezenty dla dzieci – zabawki, dekoracje i dodatki handmade na każdą okazję.',
                    ),
                    'en_US' => new CategoryTranslation('Gift for a child', 'gift-for-child'),
                ]),
            ]),
            new CategoryDefinition('torebki', [
                'pl_PL' => new CategoryTranslation(
                    'Torebki ręcznie robione',
                    'torebki-recznie-robione',
                    description: 'Ręcznie robione torebki to połączenie stylu i funkcjonalności. Oferujemy torebki na ramię, do ręki i na pasku – tworzone z dbałością o detale i unikalny design, dostosowane do przyszłej właścicielki i jej charakteru.',
                    metaTitle: 'Torebki ręcznie robione – stylowe i unikalne handmade',
                    metaDescription: 'Torebki handmade na ramię i do ręki. Unikalne wzory, wysoka jakość i wyjątkowy styl.',
                ),
                'en_US' => new CategoryTranslation('Handmade bags', 'handmade-bags'),
            ], [
                new CategoryDefinition('torebki_do_reki', [
                    'pl_PL' => new CategoryTranslation('Do ręki', 'do-reki'),
                    'en_US' => new CategoryTranslation('Handheld', 'handheld'),
                ]),
                new CategoryDefinition('torebki_na_ramie', [
                    'pl_PL' => new CategoryTranslation('Na ramię', 'na-ramie'),
                    'en_US' => new CategoryTranslation('Shoulder', 'shoulder'),
                ]),
                new CategoryDefinition('torebki_na_pasku', [
                    'pl_PL' => new CategoryTranslation('Na pasku', 'na-pasku'),
                    'en_US' => new CategoryTranslation('Crossbody', 'crossbody'),
                ]),
                new CategoryDefinition('torebki_duze', [
                    'pl_PL' => new CategoryTranslation('Duże', 'duze'),
                    'en_US' => new CategoryTranslation('Large', 'large'),
                ]),
                new CategoryDefinition('torebki_srednie', [
                    'pl_PL' => new CategoryTranslation('Średnie', 'srednie'),
                    'en_US' => new CategoryTranslation('Medium', 'medium'),
                ]),
                new CategoryDefinition('torebki_male', [
                    'pl_PL' => new CategoryTranslation('Małe', 'male'),
                    'en_US' => new CategoryTranslation('Small', 'small'),
                ]),
            ]),
            new CategoryDefinition('dekoracje_do_domu', [
                'pl_PL' => new CategoryTranslation(
                    'Dekoracje do domu',
                    'dekoracje-do-domu',
                    description: 'Ręcznie robione dekoracje do domu wprowadzają ciepło i przytulny klimat do każdego wnętrza. Oferujemy koszyki, podkładki, poduszki, kwietniki i inne dodatki wykonane z naturalnych materiałów.',
                    metaTitle: 'Dekoracje do domu ręcznie robione – styl boho i naturalny',
                    metaDescription: 'Ręcznie robione dekoracje do domu – koszyki, poduszki, kwietniki i dodatki w stylu boho.',
                ),
                'en_US' => new CategoryTranslation('Home decorations', 'home-decorations'),
            ], [
                new CategoryDefinition('dekoracje_koszyki', [
                    'pl_PL' => new CategoryTranslation('Koszyki', 'koszyki'),
                    'en_US' => new CategoryTranslation('Baskets', 'baskets'),
                ]),
                new CategoryDefinition('dekoracje_podkladki', [
                    'pl_PL' => new CategoryTranslation('Podkładki', 'podkladki'),
                    'en_US' => new CategoryTranslation('Placemats', 'placemats'),
                ]),
                new CategoryDefinition('dekoracje_tace', [
                    'pl_PL' => new CategoryTranslation('Tace', 'tace'),
                    'en_US' => new CategoryTranslation('Trays', 'trays'),
                ]),
                new CategoryDefinition('dekoracje_kwietniki', [
                    'pl_PL' => new CategoryTranslation('Kwietniki', 'kwietniki'),
                    'en_US' => new CategoryTranslation('Plant stands', 'plant-stands'),
                ]),
                new CategoryDefinition('dekoracje_poduszki', [
                    'pl_PL' => new CategoryTranslation('Poduszki', 'poduszki'),
                    'en_US' => new CategoryTranslation('Pillows', 'pillows'),
                ]),
                new CategoryDefinition('dekoracje_koce', [
                    'pl_PL' => new CategoryTranslation('Koce', 'koce'),
                    'en_US' => new CategoryTranslation('Blankets', 'blankets'),
                ]),
                new CategoryDefinition('dekoracje_oslonki_na_doniczki', [
                    'pl_PL' => new CategoryTranslation('Osłonki na doniczki', 'oslonki-na-doniczki'),
                    'en_US' => new CategoryTranslation('Plant pot covers', 'plant-pot-covers'),
                ]),
                new CategoryDefinition('dekoracje_wianki', [
                    'pl_PL' => new CategoryTranslation('Wianki', 'wianki'),
                    'en_US' => new CategoryTranslation('Wreaths', 'wreaths'),
                ]),
            ]),
            new CategoryDefinition('dekoracje_swiateczne', [
                'pl_PL' => new CategoryTranslation(
                    'Dekoracje świąteczne',
                    'dekoracje-swiateczne',
                    description: 'Ręcznie robione dekoracje świąteczne na Boże Narodzenie i Wielkanoc. Oferujemy ozdoby na choinkę, wianki, krasnale, pisanki i inne unikalne dekoracje, które tworzą wyjątkowy klimat świąt.',
                    metaTitle: 'Dekoracje świąteczne handmade – Boże Narodzenie i Wielkanoc',
                    metaDescription: 'Ręcznie robione dekoracje świąteczne – ozdoby na choinkę, wianki i pisanki. Stwórz wyjątkowy klimat.',
                ),
                'en_US' => new CategoryTranslation('Seasonal decorations', 'seasonal-decorations'),
            ], [
                new CategoryDefinition('boze_narodzenie', [
                    'pl_PL' => new CategoryTranslation('Boże Narodzenie', 'boze-narodzenie'),
                    'en_US' => new CategoryTranslation('Christmas', 'christmas'),
                ], [
                    new CategoryDefinition('bn_ozdoby_na_choinke', [
                        'pl_PL' => new CategoryTranslation('Ozdoby na choinkę', 'ozdoby-na-choinke'),
                        'en_US' => new CategoryTranslation('Christmas tree ornaments', 'tree-ornaments'),
                    ]),
                    new CategoryDefinition('bn_anioly', [
                        'pl_PL' => new CategoryTranslation('Anioły', 'anioly'),
                        'en_US' => new CategoryTranslation('Angels', 'angels'),
                    ]),
                    new CategoryDefinition('bn_krasnale', [
                        'pl_PL' => new CategoryTranslation('Krasnale', 'krasnale'),
                        'en_US' => new CategoryTranslation('Gnomes', 'gnomes'),
                    ]),
                    new CategoryDefinition('bn_wianki', [
                        'pl_PL' => new CategoryTranslation('Wianki', 'wianki'),
                        'en_US' => new CategoryTranslation('Wreaths', 'wreaths'),
                    ]),
                ]),
                new CategoryDefinition('wielkanoc', [
                    'pl_PL' => new CategoryTranslation('Wielkanoc', 'wielkanoc'),
                    'en_US' => new CategoryTranslation('Easter', 'easter'),
                ], [
                    new CategoryDefinition('wielkanoc_zajace', [
                        'pl_PL' => new CategoryTranslation('Zające', 'zajace'),
                        'en_US' => new CategoryTranslation('Bunnies', 'bunnies'),
                    ]),
                    new CategoryDefinition('wielkanoc_wianki', [
                        'pl_PL' => new CategoryTranslation('Wianki', 'wianki'),
                        'en_US' => new CategoryTranslation('Wreaths', 'wreaths'),
                    ]),
                    new CategoryDefinition('wielkanoc_pisanki', [
                        'pl_PL' => new CategoryTranslation('Pisanki', 'pisanki'),
                        'en_US' => new CategoryTranslation('Easter eggs', 'easter-eggs'),
                    ]),
                    new CategoryDefinition('wielkanoc_koszyki', [
                        'pl_PL' => new CategoryTranslation('Koszyki', 'koszyki'),
                        'en_US' => new CategoryTranslation('Baskets', 'baskets'),
                    ]),
                ]),
            ]),
            new CategoryDefinition('dla_dzieci', [
                'pl_PL' => new CategoryTranslation(
                    'Dla dzieci',
                    'dla-dzieci',
                    description: 'Ręcznie robione produkty dla dzieci – zabawki, dekoracje i dodatki do pokoju. Bezpieczne materiały, staranne wykonanie i wyjątkowy design sprawiają, że są idealne dla najmłodszych.',
                    metaTitle: 'Produkty dla dzieci handmade – zabawki i dekoracje',
                    metaDescription: 'Ręcznie robione produkty dla dzieci – zabawki, dekoracje i dodatki do pokoju dziecka.',
                ),
                'en_US' => new CategoryTranslation('For kids', 'for-kids'),
            ], [
                new CategoryDefinition('dzieci_zabawki_szydelko', [
                    'pl_PL' => new CategoryTranslation('Zabawki na szydełku', 'zabawki-na-szydelku'),
                    'en_US' => new CategoryTranslation('Crochet toys', 'crochet-toys'),
                ]),
                new CategoryDefinition('dzieci_karuzele', [
                    'pl_PL' => new CategoryTranslation('Karuzele nad łóżeczko', 'karuzele-nad-lozeczko'),
                    'en_US' => new CategoryTranslation('Cot mobiles', 'cot-mobiles'),
                ]),
                new CategoryDefinition('dzieci_kocyki', [
                    'pl_PL' => new CategoryTranslation('Kocyki', 'kocyki'),
                    'en_US' => new CategoryTranslation('Baby blankets', 'baby-blankets'),
                ]),
                new CategoryDefinition('dzieci_poduszki', [
                    'pl_PL' => new CategoryTranslation('Poduszki', 'poduszki'),
                    'en_US' => new CategoryTranslation('Pillows', 'pillows'),
                ]),
                new CategoryDefinition('dzieci_koszyki', [
                    'pl_PL' => new CategoryTranslation('Koszyki', 'koszyki'),
                    'en_US' => new CategoryTranslation('Baskets', 'baskets'),
                ]),
                new CategoryDefinition('dzieci_breloki_zakladki', [
                    'pl_PL' => new CategoryTranslation('Breloki i zakładki', 'breloki-i-zakladki'),
                    'en_US' => new CategoryTranslation('Keyrings and bookmarks', 'keyrings-and-bookmarks'),
                ]),
                new CategoryDefinition('dzieci_czapki_szaliki', [
                    'pl_PL' => new CategoryTranslation('Czapki i szaliki', 'czapki-i-szaliki'),
                    'en_US' => new CategoryTranslation('Hats and scarves', 'hats-and-scarves'),
                ]),
            ]),
            new CategoryDefinition('akcesoria_i_dodatki', [
                'pl_PL' => new CategoryTranslation(
                    'Akcesoria i dodatki',
                    'akcesoria-i-dodatki',
                    description: 'Ręcznie robione akcesoria i dodatki – breloki, zakładki do książek i zestawy prezentowe. Małe rzeczy, które sprawiają dużą radość.',
                    metaTitle: 'Akcesoria handmade – breloki, zakładki i dodatki',
                    metaDescription: 'Ręcznie robione akcesoria i dodatki – breloki, zakładki i zestawy prezentowe.',
                ),
                'en_US' => new CategoryTranslation('Accessories', 'accessories'),
            ], [
                new CategoryDefinition('akcesoria_breloki', [
                    'pl_PL' => new CategoryTranslation('Breloki', 'breloki'),
                    'en_US' => new CategoryTranslation('Keyrings', 'keyrings'),
                ]),
                new CategoryDefinition('akcesoria_zakladki', [
                    'pl_PL' => new CategoryTranslation('Zakładki do książek', 'zakladki-do-ksiazek'),
                    'en_US' => new CategoryTranslation('Bookmarks', 'bookmarks'),
                ]),
                new CategoryDefinition('akcesoria_zestawy_prezentowe', [
                    'pl_PL' => new CategoryTranslation('Zestawy prezentowe', 'zestawy-prezentowe'),
                    'en_US' => new CategoryTranslation('Gift sets', 'gift-sets'),
                ]),
            ]),
            new CategoryDefinition('czapki_i_szaliki', [
                'pl_PL' => new CategoryTranslation(
                    'Czapki i szaliki',
                    'czapki-i-szaliki',
                    description: 'Ciepłe, ręcznie robione czapki i szaliki na chłodne dni. Wykonane z wysokiej jakości materiałów, łączą komfort, funkcjonalność i wyjątkowy styl.',
                    metaTitle: 'Czapki i szaliki ręcznie robione – ciepłe handmade',
                    metaDescription: 'Ciepłe czapki i szaliki handmade. Ręcznie robione dodatki na zimę – styl i komfort.',
                ),
                'en_US' => new CategoryTranslation('Hats and scarves', 'hats-and-scarves'),
            ]),
            new CategoryDefinition('nowosci', [
                'pl_PL' => new CategoryTranslation('Nowości', 'nowosci'),
                'en_US' => new CategoryTranslation('New arrivals', 'new-arrivals'),
            ]),
            new CategoryDefinition('promocje', [
                'pl_PL' => new CategoryTranslation('Promocje', 'promocje'),
                'en_US' => new CategoryTranslation('Sale', 'sale'),
            ]),
            new CategoryDefinition('dostepne_od_reki', [
                'pl_PL' => new CategoryTranslation('Dostępne od ręki', 'dostepne-od-reki'),
                'en_US' => new CategoryTranslation('Ready to ship', 'ready-to-ship'),
            ]),
        ];
    }
}
