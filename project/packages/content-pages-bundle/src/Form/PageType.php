<?php

declare(strict_types=1);

namespace Artman\ContentPages\Form;

use Artman\ContentPages\Entity\Page;
use Artman\ContentPages\Service\PageService;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * A whole page: one PageTranslationType per configured locale (rendered as tabs by the form theme).
 * Edits the Page in place — save it with PageService::save(), which sanitizes the bodies.
 * Extra options (with_title, with_lead, with_body, with_seo, title_help) are passed to every locale.
 *
 * @extends AbstractType<Page>
 */
final class PageType extends AbstractType
{
    public function __construct(
        private readonly PageService $pages,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $entryOptions = array_intersect_key($options, PageTranslationType::OPTIONS);

        foreach ($this->pages->locales() as $locale) {
            $builder->add($locale, PageTranslationType::class, $entryOptions + [
                'label' => strtoupper($locale),
                // The translation exists (PageService::edit() creates one per locale) and is edited in place.
                'getter' => static fn (Page $page): object => $page->translation($locale),
                'setter' => static function (): void {},
            ]);
        }
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $view->vars['locales'] = $this->pages->locales();
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Page::class,
            'translation_domain' => 'content_pages',
        ] + PageTranslationType::OPTIONS);
    }

    public function getBlockPrefix(): string
    {
        return 'content_pages_page';
    }
}
