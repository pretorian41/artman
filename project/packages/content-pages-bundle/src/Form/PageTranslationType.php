<?php

declare(strict_types=1);

namespace Artman\ContentPages\Form;

use Artman\ContentPages\Entity\PageTranslation;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Texts of a page in one locale. Options switch off the parts a page does not use
 * (the home page has no title of its own, for example).
 *
 * @extends AbstractType<PageTranslation>
 */
final class PageTranslationType extends AbstractType
{
    /** What a page form shows; PageType accepts the same options and passes them to every locale. */
    public const array OPTIONS = [
        'with_title' => true,
        'with_lead' => true,
        'with_body' => true,
        'with_seo' => true,
        'title_help' => null,
    ];

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        if ($options['with_title']) {
            $builder->add('title', TextType::class, ['required' => false, 'label' => 'content_pages.field.title', 'help' => $options['title_help']]);
        }
        if ($options['with_lead']) {
            $builder->add('lead', TextareaType::class, ['required' => false, 'label' => 'content_pages.field.lead', 'help' => 'content_pages.field.lead_help', 'attr' => ['rows' => 3]]);
        }
        if ($options['with_body']) {
            $builder->add('body', RichTextType::class, ['required' => false, 'label' => 'content_pages.field.body']);
        }
        if ($options['with_seo']) {
            $builder
                ->add('seoTitle', TextType::class, ['required' => false, 'label' => 'content_pages.field.seo_title', 'help' => 'content_pages.field.seo_title_help'])
                ->add('seoDescription', TextareaType::class, ['required' => false, 'label' => 'content_pages.field.seo_description', 'help' => 'content_pages.field.seo_description_help', 'attr' => ['rows' => 2]]);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => PageTranslation::class,
            'translation_domain' => 'content_pages',
        ] + self::OPTIONS);
        foreach (['with_title', 'with_lead', 'with_body', 'with_seo'] as $option) {
            $resolver->setAllowedTypes($option, 'bool');
        }
        // A TranslatableInterface keeps its own domain (e.g. an app-specific help text).
        $resolver->setAllowedTypes('title_help', ['null', 'string', TranslatableInterface::class]);
    }
}
