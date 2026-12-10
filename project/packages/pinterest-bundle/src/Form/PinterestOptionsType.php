<?php

declare(strict_types=1);

namespace Artman\Pinterest\Form;

use Artman\Pinterest\PinterestBoard;
use Artman\Pinterest\PinterestBoards;
use Artman\Pinterest\PinterestIntegration;
use Artman\Pinterest\Text;
use Artman\SocialPublishing\Exception\SocialApiException;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Form\AbstractChannelOptionsType;
use Artman\SocialPublishing\Form\SubjectImagesType;
use Artman\SocialPublishing\Subject\SubjectContent;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Pinterest fields in the entity form: board (from the account's list), photos, texts.
 */
final class PinterestOptionsType extends AbstractChannelOptionsType
{
    public function __construct(
        private readonly PinterestBoards $boards,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var SubjectContent $content */
        $content = $options['subject_content'];

        $boards = [];
        $boardsHelp = 'form.board_help';
        try {
            $boards = $this->boards->list();
        } catch (SocialException) {
            // The account is not connected — that is already visible in the channel header.
        } catch (SocialApiException $e) {
            $this->logger->warning('Pinterest boards could not be loaded: '.$e->getMessage());
            $boardsHelp = $this->translator->trans('form.boards_error', ['error' => $e->trans($this->translator)], Text::DOMAIN);
        }

        // Value "ID::name": the name is needed to display the publication without an API request.
        $choices = array_map(static fn (PinterestBoard $b): string => $b->id.'::'.$b->name, $boards);
        $board = static fn (array $choices): array => [
            'label' => 'form.board',
            'required' => false,
            'placeholder' => 'form.board_placeholder',
            'choices' => $choices,
            'choice_label' => static fn (string $value): string => explode('::', $value, 2)[1] ?? $value,
            'choice_translation_domain' => Text::DOMAIN,
            'help' => $boardsHelp,
            'priority' => 10,
        ];

        $builder->add('board', ChoiceType::class, $board($choices));
        // The saved board stays in the list even if the API is unavailable right now or the board was renamed.
        $builder->addEventListener(FormEvents::PRE_SET_DATA, static function (FormEvent $event) use ($board, $choices): void {
            $data = $event->getData();
            $saved = \is_array($data) && \is_string($data['board'] ?? null) ? $data['board'] : '';
            if ('' !== $saved && !\in_array($saved, $choices, true)) {
                $event->getForm()->add('board', ChoiceType::class, $board([...$choices, $saved]));
            }
        });

        $builder
            ->add('images', SubjectImagesType::class, [
                'subject_content' => $content,
                'label' => 'form.images',
                'help' => 'form.images_help',
                'help_translation_parameters' => ['{max}' => PinterestIntegration::MAX_PINS],
            ])
            ->add('title', TextType::class, [
                'label' => 'form.title',
                'required' => false,
                'attr' => ['maxlength' => PinterestIntegration::MAX_TITLE, 'placeholder' => PinterestIntegration::defaultTitle($content)],
            ])
            ->add('description', TextareaType::class, [
                'label' => 'form.description',
                'required' => false,
                'attr' => ['rows' => 3, 'maxlength' => PinterestIntegration::MAX_DESCRIPTION, 'placeholder' => PinterestIntegration::defaultDescription($content)],
            ]);
    }
}
