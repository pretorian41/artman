<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Catalog\TagService;
use App\Domain\Catalog\Entity\Tag;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @extends AbstractCrudController<Tag>
 */
final class TagCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly TagService $tags,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Tag::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('tag.singular')
            ->setEntityLabelInPlural('tag.plural')
            ->setDefaultSort(['name' => 'ASC'])
            ->setSearchFields(['name', 'slug'])
            ->setHelp(Crud::PAGE_INDEX, 'tag.index_help');
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addTab('common.tab_main', 'fa fa-tag');
        yield TextField::new('name', 'tag.name');
        yield TextField::new('nameEn', 'tag.name_en')->setRequired(false)
            ->setHelp('common.en_fallback_help');
        yield TextField::new('slug', 'common.slug')
            ->setRequired(false)
            ->setHelp('common.slug_help');
        yield TextareaField::new('description', 'tag.description')->hideOnIndex()->setNumOfRows(5)->setHelp('tag.description_help');
        yield TextareaField::new('descriptionEn', 'tag.description_en')->hideOnIndex()->setNumOfRows(5)->setHelp('common.en_fallback_help');

        yield FormField::addTab('common.tab_seo', 'fa fa-magnifying-glass');
        yield TextField::new('seoTitle', 'common.seo_title')->hideOnIndex()->setRequired(false)->setHelp('common.seo_title_listing_help');
        yield TextareaField::new('seoDescription', 'common.seo_description')->hideOnIndex()->setNumOfRows(3)->setHelp('common.seo_description_listing_help');
        yield TextField::new('seoTitleEn', 'common.seo_title_en')->hideOnIndex()->setRequired(false);
        yield TextareaField::new('seoDescriptionEn', 'common.seo_description_en')->hideOnIndex()->setNumOfRows(3);
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->tags->save($entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->tags->save($entityInstance);
    }
}
