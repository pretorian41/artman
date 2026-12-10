<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use App\Application\Catalog\CategoryService;
use App\Domain\Catalog\Entity\Category;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\FormField;
use EasyCorp\Bundle\EasyAdminBundle\Field\IntegerField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextareaField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;

/**
 * @extends AbstractCrudController<Category>
 */
final class CategoryCrudController extends AbstractCrudController
{
    public function __construct(
        private readonly CategoryService $categories,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return Category::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('category.singular')
            ->setEntityLabelInPlural('category.plural')
            ->setDefaultSort(['position' => 'ASC', 'name' => 'ASC'])
            ->setSearchFields(['name', 'slug']);
    }

    public function configureFields(string $pageName): iterable
    {
        yield FormField::addTab('common.tab_main', 'fa fa-folder');
        yield TextField::new('name', 'category.name');
        yield TextField::new('slug', 'common.slug')
            ->setRequired(false)
            ->setHelp('common.slug_help');
        yield TextareaField::new('description', 'category.description')->hideOnIndex()->setHelp('category.description_help');
        yield TextField::new('nameEn', 'category.name_en')->setRequired(false)
            ->setHelp('common.en_fallback_help');
        yield TextareaField::new('descriptionEn', 'category.description_en')->hideOnIndex();
        yield IntegerField::new('position', 'category.position');
        yield BooleanField::new('isActive', 'category.is_active')->renderAsSwitch();

        yield FormField::addTab('common.tab_seo', 'fa fa-magnifying-glass');
        yield TextField::new('seoTitle', 'common.seo_title')->hideOnIndex()->setRequired(false)->setHelp('common.seo_title_listing_help');
        yield TextareaField::new('seoDescription', 'common.seo_description')->hideOnIndex()->setNumOfRows(3)->setHelp('common.seo_description_listing_help');
        yield TextField::new('seoTitleEn', 'common.seo_title_en')->hideOnIndex()->setRequired(false);
        yield TextareaField::new('seoDescriptionEn', 'common.seo_description_en')->hideOnIndex()->setNumOfRows(3);
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->categories->save($entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->categories->save($entityInstance);
    }
}
