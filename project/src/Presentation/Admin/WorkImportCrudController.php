<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use Artman\BulkImport\Entity\WorkImport;
use Artman\BulkImport\Enum\WorkImportStatus;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Config\Filters;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\AssociationField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\DateTimeField;
use EasyCorp\Bundle\EasyAdminBundle\Field\Field;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * Log of the bulk import (JSON-RPC works.import): what was queued, what became a draft, what failed and why.
 * Read-only: imports are created by the gateway, failed ones are retried by resubmitting the request.
 *
 * @extends AbstractCrudController<WorkImport>
 */
final class WorkImportCrudController extends AbstractCrudController
{
    use AdminFlashTrait;

    public static function getEntityFqcn(): string
    {
        return WorkImport::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('work_import.singular')
            ->setEntityLabelInPlural('work_import.plural')
            ->setDefaultSort(['createdAt' => 'DESC'])
            ->setSearchFields(['externalId', 'title', 'description'])
            ->setPaginatorPageSize(50);
    }

    public function configureFilters(Filters $filters): Filters
    {
        return $filters->add('status')->add('createdAt');
    }

    public function configureActions(Actions $actions): Actions
    {
        return $actions
            ->disable(Action::NEW, Action::EDIT, Action::DELETE, Action::BATCH_DELETE)
            ->add(Crud::PAGE_INDEX, Action::DETAIL);
    }

    public function configureFields(string $pageName): iterable
    {
        yield DateTimeField::new('createdAt', 'work_import.created_at');
        yield ChoiceField::new('status', 'work_import.status')
            ->setChoices(self::statusChoices())
            ->renderAsBadges(static fn (mixed $value): string => match ($value instanceof WorkImportStatus ? $value : WorkImportStatus::tryFrom((string) $value)) {
                WorkImportStatus::Done => 'success',
                WorkImportStatus::Failed => 'danger',
                WorkImportStatus::Duplicate => 'secondary',
                default => 'warning',
            });
        yield TextField::new('title', 'work_import.title')->formatValue(static fn (mixed $v, WorkImport $i): string => (string) $i);
        // JSON columns: custom templates (EasyAdmin would render them as arrays).
        yield Field::new('paths', 'work_import.photos')->setTemplatePath('admin/field/work_import_paths.html.twig')->setSortable(false);
        yield AssociationField::new('draft', 'work_import.project');
        $error = fn (mixed $v, WorkImport $i): ?string => null === $i->getError() ? null : $this->trans($i->getError());
        yield TextField::new('error', 'work_import.error')->onlyOnIndex()->setSortable(false)->setMaxLength(80)->formatValue($error);
        yield TextareaField::new('error', 'work_import.error')->onlyOnDetail()->formatValue($error);
        yield TextField::new('externalId', 'work_import.external_id')->onlyOnDetail();
        yield TextareaField::new('description', 'work_import.description')->onlyOnDetail();
        yield Field::new('tags', 'work_import.tags')->onlyOnDetail()->setTemplatePath('admin/field/work_import_tags.html.twig');
        yield TextField::new('requestedDate', 'work_import.requested_date')->onlyOnDetail();
        yield Field::new('skippedPaths', 'work_import.skipped')->onlyOnDetail()->setTemplatePath('admin/field/work_import_skipped.html.twig');
        yield DateTimeField::new('finishedAt', 'work_import.finished_at')->onlyOnDetail();
    }

    /**
     * @return array<string, WorkImportStatus>
     */
    private static function statusChoices(): array
    {
        $choices = [];
        foreach (WorkImportStatus::cases() as $status) {
            $choices['work_import.status_value.'.strtolower($status->value)] = $status;
        }

        return $choices;
    }
}
