<?php

declare(strict_types=1);

namespace App\Form\Extension;

use Sylius\Bundle\TaxonomyBundle\Form\Type\TaxonTranslationType;
use Symfony\Component\Form\AbstractTypeExtension;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Dokłada pola SEO do formularza tłumaczenia taksonu w panelu administracyjnym.
 */
final class TaxonTranslationTypeExtension extends AbstractTypeExtension
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('metaTitle', TextType::class, [
                'required' => false,
                'label' => 'app.form.taxon.meta_title',
                'help' => 'app.form.taxon.meta_title_help',
                'attr' => ['maxlength' => 255],
            ])
            ->add('metaDescription', TextareaType::class, [
                'required' => false,
                'label' => 'app.form.taxon.meta_description',
                'help' => 'app.form.taxon.meta_description_help',
                'attr' => ['maxlength' => 320, 'rows' => 3],
            ])
        ;
    }

    public static function getExtendedTypes(): iterable
    {
        return [TaxonTranslationType::class];
    }
}
