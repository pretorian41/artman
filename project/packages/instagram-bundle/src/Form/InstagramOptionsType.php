<?php

declare(strict_types=1);

namespace Artman\Instagram\Form;

use Artman\Instagram\InstagramIntegration;
use Artman\SocialPublishing\Form\AbstractChannelOptionsType;
use Artman\SocialPublishing\Form\SubjectImagesType;
use Artman\SocialPublishing\Subject\SubjectContent;
use Artman\SocialPublishing\Subject\SubjectImage;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * Instagram fields in the entity form. Empty texts fall back to the entity (the placeholder shows what exactly).
 */
final class InstagramOptionsType extends AbstractChannelOptionsType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var SubjectContent $content */
        $content = $options['subject_content'];
        $eligible = array_filter($content->images, InstagramIntegration::isRatioSupported(...));

        $builder
            ->add('images', SubjectImagesType::class, [
                'subject_content' => $content,
                'label' => 'form.images',
                'help' => 'form.images_help',
                'help_translation_parameters' => ['{max}' => InstagramIntegration::MAX_IMAGES],
                'eligible' => InstagramIntegration::isRatioSupported(...),
                'ineligible_label' => 'form.ratio_unsupported',
            ])
            ->add('cover', ChoiceType::class, [
                'label' => 'form.cover',
                'required' => false,
                'placeholder' => 'form.cover_first',
                'choices' => array_values(array_map(static fn (SubjectImage $image): string => $image->id, $eligible)),
                'choice_label' => static fn (string $id): string => $content->image($id)->filename ?? $id,
                'choice_translation_domain' => \Artman\Instagram\Text::DOMAIN,
            ])
            ->add('caption', TextareaType::class, [
                'label' => 'form.caption',
                'required' => false,
                'attr' => ['rows' => 5, 'maxlength' => InstagramIntegration::MAX_CAPTION, 'placeholder' => InstagramIntegration::defaultCaption($content)],
            ])
            ->add('hashtags', TextType::class, [
                'label' => 'form.hashtags',
                'required' => false,
                'help' => 'form.hashtags_help',
                'help_translation_parameters' => ['{max}' => InstagramIntegration::MAX_HASHTAGS, '{chars}' => InstagramIntegration::MAX_CAPTION],
                'attr' => ['placeholder' => InstagramIntegration::defaultHashtags($content) ?: '#art'],
            ]);
    }
}
