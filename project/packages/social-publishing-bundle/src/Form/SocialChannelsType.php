<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Form;

use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Repository\PublicationRepositoryInterface;
use Artman\SocialPublishing\Repository\SocialAccountRepositoryInterface;
use Artman\SocialPublishing\Repository\SocialChannelRepositoryInterface;
use Artman\SocialPublishing\Service\ChannelSelection;
use Artman\SocialPublishing\Service\PublicationSynchronizer;
use Artman\SocialPublishing\Subject\PublishableSubjectInterface;
use Artman\SocialPublishing\Subject\SubjectProviderInterface;
use Artman\SocialPublishing\Text;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * The "Social networks" block in the entity form: a channel (ChannelType) for each installed integration
 * + a shared publication date. The field is not mapped to the entity (mapped: false): after saving,
 * the application passes the data to the PublishableSubjectSaved event via ChannelSelection::fromFormData().
 *
 * Validation is the same as during synchronization (PublicationSynchronizer::validate()):
 * platform rule errors are shown next to the corresponding channel.
 *
 * @extends AbstractType<array<string, mixed>>
 */
final class SocialChannelsType extends AbstractType
{
    public function __construct(
        private readonly IntegrationRegistry $integrations,
        private readonly SocialChannelRepositoryInterface $channels,
        private readonly PublicationRepositoryInterface $publications,
        private readonly SocialAccountRepositoryInterface $accounts,
        private readonly SubjectProviderInterface $subjects,
        private readonly PublicationSynchronizer $synchronizer,
        private readonly TranslatorInterface $translator,
        #[Autowire(param: 'social_publishing.timezone')]
        private readonly string $timezone,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var PublishableSubjectInterface $subject */
        $subject = $options['subject'];
        $content = $this->subjects->content($subject);
        $channels = $this->channels->findBySubject($subject);

        $byPlatform = [];
        foreach ($this->publications->findBySubject($subject) as $publication) {
            $byPlatform[$publication->getPlatform()][] = $publication;
        }

        foreach ($this->integrations->all() as $platform => $integration) {
            $channel = $channels[$platform] ?? null;
            $builder->add($platform, ChannelType::class, [
                'integration' => $integration,
                'subject_content' => $content,
                'account' => $this->accounts->findByPlatform($platform),
                'publications' => $byPlatform[$platform] ?? [],
                'accounts_url' => $options['accounts_url'],
                'data' => ['enabled' => $channel?->isEnabled() ?? false, 'options' => $channel?->getOptions() ?? []],
            ]);
        }

        $builder->add('scheduledAt', DateTimeType::class, [
            'label' => 'form.scheduled_at',
            'help' => 'form.scheduled_at_help',
            'widget' => 'single_text',
            'input' => 'datetime_immutable',
            // datetime-local carries no zone: the admin types local time of the configured zone,
            // the model gets an absolute moment (stored as timestamptz).
            'view_timezone' => $this->timezone,
            'model_timezone' => 'UTC',
            'required' => false,
        ]);

        $builder->addEventListener(FormEvents::POST_SUBMIT, function (FormEvent $event) use ($subject): void {
            $form = $event->getForm();
            $data = $form->getData();
            if (!$form->isValid() || !\is_array($data)) {
                return;
            }

            foreach ($this->synchronizer->validate($subject, ChannelSelection::fromFormData($data)) as $platform => $error) {
                $target = '' !== $platform && $form->has($platform) ? $form->get($platform) : $form;
                $target->addError(new FormError($error->trans($this->translator)));
            }
        });
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        /** @var PublishableSubjectInterface $subject */
        $subject = $options['subject'];
        $view->vars['publishable'] = $this->subjects->isPublishable($subject);
        $view->vars['has_integrations'] = [] !== $this->integrations->all();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired('subject');
        $resolver->setAllowedTypes('subject', PublishableSubjectInterface::class);
        $resolver->setDefaults([
            'mapped' => false,
            'label' => false,
            'required' => false,
            'translation_domain' => Text::DOMAIN,
            'error_bubbling' => false,
            /* URL of the application's account connection page (link next to a non-connected platform). */
            'accounts_url' => null,
        ]);
        $resolver->setAllowedTypes('accounts_url', ['null', 'string']);
    }

    public function getBlockPrefix(): string
    {
        return 'social_channels';
    }
}
