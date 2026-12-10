<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Form;

use Artman\SocialPublishing\Subject\SubjectContent;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Base form type for integration fields (SocialIntegrationInterface::optionsFormType()).
 *
 * The `subject_content` option is the entity's content: photos to choose from, texts for placeholders
 * (empty field = the entity's text is used, and a change to the entity updates the publication).
 *
 * @extends AbstractType<array<string, mixed>>
 */
abstract class AbstractChannelOptionsType extends AbstractType
{
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('subject_content');
        $resolver->setAllowedTypes('subject_content', SubjectContent::class);
        $resolver->setDefaults([
            'label' => false,
            'required' => false,
        ]);
    }
}
