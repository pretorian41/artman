<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use Artman\SocialPublishing\Entity\Publication;
use Artman\SocialPublishing\Enum\PublicationStatus;
use Artman\SocialPublishing\Exception\SocialException;
use Artman\SocialPublishing\Integration\IntegrationRegistry;
use Artman\SocialPublishing\Service\PublicationService;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use EasyCorp\Bundle\EasyAdminBundle\Filter\ChoiceFilter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Social network publications: viewing, filters, errors, manual retry, cancellation.
 * Created and updated automatically from the "Social networks" tab of the project form.
 *
 * @extends AbstractCrudController<Publication>
 */
final class PublicationCrudController extends AbstractCrudController
{
    use AdminFlashTrait;

    public function __construct(
        private readonly PublicationService $service,
        private readonly IntegrationRegistry $integrations,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Publication::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('publication.singular')
            ->setEntityLabelInPlural('publication.plural')
            ->setDefaultSort(['scheduledAt' => 'DESC'])
            ->setSearchFields(['subject.title', 'externalId'])
            ->setPaginatorPageSize(30);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters
            ->add(ChoiceFilter::new('platform', 'publication.platform')->setChoices($this->platformChoices()))
            ->add('status')
            ->add('subject')
            ->add('scheduledAt');
    }

    public function configureFields(string $pageName): iterable
    {
        yield AssociationField::new('subject', 'publication.project');
        yield ChoiceField::new('platform', 'publication.platform')->setChoices($this->platformChoices())->renderAsBadges();
        yield ChoiceField::new('status', 'publication.status')
            ->setChoices(self::statusChoices())
            ->renderAsBadges(static fn (mixed $value): string => match ($value instanceof PublicationStatus ? $value : PublicationStatus::tryFrom((string) $value)) {
                PublicationStatus::Published => 'success',
                PublicationStatus::Failed => 'danger',
                PublicationStatus::Scheduled => 'info',
                PublicationStatus::Pending, PublicationStatus::Processing => 'warning',
                default => 'secondary',
            });
        yield BooleanField::new('outdated', 'publication.outdated')->renderAsSwitch(false)->setSortable(false)->setHelp('publication.outdated_help');
        yield DateTimeField::new('scheduledAt', 'publication.scheduled_at');
        yield DateTimeField::new('publishedAt', 'publication.published_at');
        yield IntegerField::new('retryCount', 'publication.retry_count');
        // The error is stored as a translation key — show it in the admin's language.
        $error = fn (mixed $v, Publication $p): ?string => null === $p->getError() ? null : $this->trans($p->getError());
        yield TextField::new('error', 'publication.error')->onlyOnIndex()->setSortable(false)->setMaxLength(80)->formatValue($error);
        yield TextareaField::new('error', 'publication.error')->onlyOnDetail()->formatValue($error);
        yield UrlField::new('externalUrl', 'publication.external_url')->hideOnIndex();
        yield TextField::new('externalId', 'publication.external_id')->onlyOnDetail();
        // JSON columns: EasyAdmin would render them as arrays — use custom templates.
        yield Field::new('payload', 'publication.content')->onlyOnDetail()->setTemplatePath('admin/field/publication_payload.html.twig');
        yield Field::new('imageIds', 'publication.image_count')->onlyOnDetail()->setTemplatePath('admin/field/publication_image_count.html.twig');
        yield DateTimeField::new('createdAt', 'common.created_at')->onlyOnDetail();
        yield DateTimeField::new('updatedAt', 'common.updated_at')->onlyOnDetail();
    }

    public function configureActions(Actions $actions): Actions
    {
        $retry = $this->transitionAction('retry', 'publication.action.retry', 'fa fa-rotate-right')
            ->asPrimaryAction()
            ->displayIf(static fn (Publication $p): bool => PublicationStatus::Failed === $p->getStatus());
        $cancel = $this->transitionAction('cancel', 'publication.action.cancel', 'fa fa-ban')
            ->asDangerAction()
            ->displayIf(static fn (Publication $p): bool => $p->getStatus()->isCancellable());

        // Publication history is neither edited nor deleted — only via domain actions.
        $actions->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
        foreach ([Crud::PAGE_INDEX, Crud::PAGE_DETAIL] as $page) {
            $actions->add($page, $retry)->add($page, $cancel);
        }

        return $actions;
    }

    private function transitionAction(string $name, string $label, string $icon): Action
    {
        return Action::new($name, $label, $icon)
            ->linkToRoute('admin_publication_'.$name, fn (Publication $p): array => [
                'id' => $p->getId(),
                'token' => $this->csrfTokenManager->getToken('publication'.$p->getId())->getValue(),
            ])
            ->renderAsForm();
    }

    #[AdminRoute('/{id}/retry', name: 'retry', options: ['methods' => ['POST']])]
    public function retry(Publication $publication, Request $request): Response
    {
        return $this->transition($publication, $request, fn () => $this->service->retry($publication), 'publication.flash.retried');
    }

    #[AdminRoute('/{id}/cancel', name: 'cancel', options: ['methods' => ['POST']])]
    public function cancel(Publication $publication, Request $request): Response
    {
        return $this->transition($publication, $request, fn () => $this->service->cancel($publication), 'publication.flash.cancelled');
    }

    private function transition(Publication $publication, Request $request, callable $operation, string $successMessage): Response
    {
        if (!$this->isCsrfTokenValid('publication'.$publication->getId(), $request->query->getString('token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        try {
            $operation();
            $this->flash('success', $successMessage);
        } catch (SocialException $e) {
            $this->flash('danger', $e);
        }

        $referer = (string) $request->headers->get('referer');

        return $this->redirect(str_starts_with($referer, $request->getSchemeAndHttpHost().'/') ? $referer : $this->generateUrl('admin_publication_index'));
    }

    /**
     * @return array<string, string>
     */
    private function platformChoices(): array
    {
        $choices = [];
        foreach ($this->integrations->all() as $key => $integration) {
            $choices[$integration->label()] = $key;
        }

        return $choices;
    }

    /**
     * @return array<string, PublicationStatus>
     */
    private static function statusChoices(): array
    {
        $choices = [];
        foreach (PublicationStatus::cases() as $status) {
            $choices['publication.status_value.'.strtolower($status->value)] = $status;
        }

        return $choices;
    }
}
