<?php

declare(strict_types=1);

namespace App\Presentation\Admin;

use Artman\SocialLinks\Entity\SocialLink;
use Artman\SocialLinks\Platform\SocialPlatform;
use Artman\SocialLinks\Service\SocialLinkService;
use Doctrine\ORM\EntityManagerInterface;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Config\Action;
use EasyCorp\Bundle\EasyAdminBundle\Config\Actions;
use EasyCorp\Bundle\EasyAdminBundle\Config\Crud;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractCrudController;
use EasyCorp\Bundle\EasyAdminBundle\Field\BooleanField;
use EasyCorp\Bundle\EasyAdminBundle\Field\ChoiceField;
use EasyCorp\Bundle\EasyAdminBundle\Field\TextField;
use EasyCorp\Bundle\EasyAdminBundle\Field\UrlField;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

/**
 * Admin "Site → Social links": profile links of artman/social-links-bundle, ordered with up/down buttons.
 *
 * @extends AbstractCrudController<SocialLink>
 */
final class SocialLinkCrudController extends AbstractCrudController
{
    private const string MOVE_TOKEN = 'social-link-move';

    /** @var list<SocialLink>|null */
    private ?array $ordered = null;

    public function __construct(
        private readonly SocialLinkService $links,
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    public static function getEntityFqcn(): string
    {
        return SocialLink::class;
    }

    public function configureCrud(Crud $crud): Crud
    {
        return $crud
            ->setEntityLabelInSingular('social_link.singular')
            ->setEntityLabelInPlural('social_link.plural')
            ->setHelp(Crud::PAGE_INDEX, 'social_link.index_help')
            ->setDefaultSort(['position' => 'ASC'])
            ->setSearchFields(null)
            ->showEntityActionsInlined()
            ->setPaginatorPageSize(100);
    }

    public function configureActions(Actions $actions): Actions
    {
        $up = $this->moveAction('up', 'fa fa-arrow-up', -1);
        $down = $this->moveAction('down', 'fa fa-arrow-down', 1);

        return $actions
            ->add(Crud::PAGE_INDEX, $up)
            ->add(Crud::PAGE_INDEX, $down)
            ->disable(Action::BATCH_DELETE)
            ->remove(Crud::PAGE_NEW, Action::SAVE_AND_ADD_ANOTHER);
    }

    public function configureFields(string $pageName): iterable
    {
        $choices = ['social_link.platform_website' => SocialPlatform::Website];
        foreach (SocialPlatform::cases() as $platform) {
            if (null !== $platform->label()) {
                $choices[$platform->label()] = $platform;
            }
        }
        ksort($choices, \SORT_NATURAL | \SORT_FLAG_CASE);

        yield TextField::new('displayLabel', 'social_link.label')->onlyOnIndex();
        yield ChoiceField::new('effectivePlatform', 'social_link.platform')->onlyOnIndex()->setChoices($choices);
        yield UrlField::new('url', 'social_link.url')->setHelp('social_link.url_help');
        yield ChoiceField::new('platform', 'social_link.platform')
            ->onlyOnForms()
            ->setChoices($choices)
            ->setRequired(false)
            ->setFormTypeOption('placeholder', 'social_link.platform_auto')
            ->setFormTypeOption('choice_value', static fn (?SocialPlatform $platform): string => $platform->value ?? '')
            ->setHelp('social_link.platform_help');
        yield TextField::new('label', 'social_link.label')->onlyOnForms()->setRequired(false)->setHelp('social_link.label_help');
        yield BooleanField::new('visible', 'social_link.visible');
    }

    public function persistEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->links->add($entityInstance);
    }

    public function updateEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->links->save($entityInstance);
    }

    public function deleteEntity(EntityManagerInterface $entityManager, object $entityInstance): void
    {
        $this->links->remove($entityInstance);
    }

    #[AdminRoute('/{id}/move/{direction}', name: 'move', options: ['methods' => ['POST'], 'requirements' => ['direction' => 'up|down']])]
    public function move(SocialLink $link, string $direction, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::MOVE_TOKEN, $request->query->getString('token'))) {
            throw $this->createAccessDeniedException('Invalid CSRF token.');
        }

        $this->links->move($link, 'up' === $direction ? -1 : 1);

        return $this->redirectToRoute('admin_social_link_index');
    }

    private function moveAction(string $direction, string $icon, int $step): Action
    {
        return Action::new('move_'.$direction, 'social_link.action.'.$direction, $icon)
            ->linkToRoute('admin_social_link_move', fn (SocialLink $link): array => [
                'id' => $link->getId(),
                'direction' => $direction,
                'token' => $this->csrfTokenManager->getToken(self::MOVE_TOKEN)->getValue(),
            ])
            ->renderAsForm()
            ->displayIf(fn (SocialLink $link): bool => $this->hasNeighbour($link, $step));
    }

    private function hasNeighbour(SocialLink $link, int $step): bool
    {
        // Loaded once per request: displayIf() runs for every row and both buttons.
        $this->ordered ??= $this->links->all();
        $index = array_search($link, $this->ordered, true);

        return false !== $index && isset($this->ordered[$index + $step]);
    }
}
