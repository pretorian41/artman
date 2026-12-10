<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Form;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Entity\SocialAccount;
use Artman\SocialPublishing\Integration\SocialIntegrationInterface;
use Artman\SocialPublishing\Subject\SubjectContent;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A single channel in the form: platform checkbox + integration fields + state of existing publications.
 *
 * @extends AbstractType<array{enabled: bool, options: array<string, mixed>}>
 */
final class ChannelType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var SocialIntegrationInterface $integration */
        $integration = $options['integration'];

        $builder
            ->add('enabled', CheckboxType::class, [
                'label' => $integration->label(),
                'translation_domain' => false,
                'required' => false,
            ])
            ->add('options', $integration->optionsFormType(), [
                'subject_content' => $options['subject_content'],
                'translation_domain' => $integration->translationDomain(),
            ]);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        /** @var SocialIntegrationInterface $integration */
        $integration = $options['integration'];

        $view->vars['integration'] = $integration;
        $view->vars['account'] = $options['account'];
        $view->vars['publications'] = $options['publications'];
        $view->vars['accounts_url'] = $options['accounts_url'];
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['integration', 'subject_content']);
        $resolver->setAllowedTypes('integration', SocialIntegrationInterface::class);
        $resolver->setAllowedTypes('subject_content', SubjectContent::class);
        $resolver->setDefaults([
            'label' => false,
            'account' => null,
            'publications' => [],
            'accounts_url' => null,
            'error_bubbling' => false,
        ]);
        $resolver->setAllowedTypes('account', ['null', SocialAccount::class]);
        $resolver->setAllowedTypes('publications', Publication::class.'[]');
        $resolver->setAllowedTypes('accounts_url', ['null', 'string']);
    }

    public function getBlockPrefix(): string
    {
        return 'social_channel';
    }
}
