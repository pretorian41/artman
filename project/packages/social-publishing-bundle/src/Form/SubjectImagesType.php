<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Form;

use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\SocialPublishing\Subject\SubjectImage;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Selection of the entity's photos with thumbnails (theme @SocialPublishing/form/theme.html.twig).
 *
 * The `eligible` option — fn (SubjectImage): bool; ineligible photos are shown disabled
 * with the `ineligible_label` explanation (e.g. "not suitable for Instagram").
 *
 * @extends AbstractType<list<string>>
 */
final class SubjectImagesType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('subject_content');
        $resolver->setAllowedTypes('subject_content', SubjectContent::class);
        $resolver->setDefaults([
            'eligible' => null,
            'ineligible_label' => null,
            'expanded' => true,
            'multiple' => true,
            'required' => false,
            'choices' => static fn (Options $options): array => array_map(static fn (SubjectImage $image): string => $image->id, $options['subject_content']->images),
            'choice_label' => static fn (Options $options): \Closure => static fn (string $id): string => $options['subject_content']->image($id)->filename ?? $id,
            'choice_translation_domain' => false,
            'choice_attr' => static fn (Options $options): \Closure => static function (string $id) use ($options): array {
                $image = $options['subject_content']->image($id);

                return null !== $image && null !== $options['eligible'] && !($options['eligible'])($image) ? ['disabled' => 'disabled'] : [];
            },
        ]);
        $resolver->setAllowedTypes('eligible', ['null', \Closure::class]);
        $resolver->setAllowedTypes('ineligible_label', ['null', 'string']);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $images = [];
        foreach ($options['subject_content']->images as $image) {
            $images[$image->id] = $image;
        }
        $view->vars['images'] = $images;
        $view->vars['ineligible_label'] = $options['ineligible_label'];
    }

    public function getParent(): string
    {
        return ChoiceType::class;
    }

    public function getBlockPrefix(): string
    {
        return 'social_subject_images';
    }
}
