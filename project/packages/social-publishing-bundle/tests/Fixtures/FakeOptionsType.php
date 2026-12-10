<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Tests\Fixtures;

use Artman\SocialPublishing\Form\AbstractChannelOptionsType;
use Artman\SocialPublishing\Form\SubjectImagesType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;

final class FakeOptionsType extends AbstractChannelOptionsType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('images', SubjectImagesType::class, ['subject_content' => $options['subject_content']])
            ->add('caption', TextType::class, ['required' => false]);
    }
}
