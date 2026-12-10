<?php

declare(strict_types=1);

namespace Artman\ContentPages\Service;

use Artman\ContentPages\Entity\Page;
use Artman\ContentPages\Html\RichTextSanitizer;
use Artman\ContentPages\Repository\PageRepositoryInterface;
use Artman\ContentPages\View\PageView;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Editing and reading content pages. A page is created on first edit: nothing has to be seeded.
 */
final class PageService implements ResetInterface
{
    /** @var array<string, ?PageView> per request: a page is read by several template blocks */
    private array $views = [];

    /** @var array<string, ?Page> per request, by key: views of several locales share one query */
    private array $loaded = [];

    /**
     * @param list<string> $locales locales a page is edited in (form tabs), first is the default
     */
    public function __construct(
        private readonly PageRepositoryInterface $pages,
        private readonly RichTextSanitizer $sanitizer,
        private readonly array $locales,
        private readonly ?string $fallbackLocale,
    ) {
    }

    /**
     * The page to edit: the stored one or a new unsaved one, with a translation for every configured locale.
     */
    public function edit(string $key): Page
    {
        $page = $this->pages->findByKey($key) ?? new Page($key);
        foreach ($this->locales as $locale) {
            $page->translation($locale);
        }

        return $page;
    }

    /**
     * The stored page, created (and saved) on first call: for admin entry points that need an id to edit.
     */
    public function ensure(string $key): Page
    {
        $page = $this->pages->findByKey($key);
        if (null === $page) {
            $page = $this->edit($key);
            $this->save($page);
        }

        return $page;
    }

    public function save(Page $page): void
    {
        foreach ($page->getTranslations() as $translation) {
            $translation->setBody($this->sanitizer->sanitize($translation->getBody()));
        }
        $page->touch();
        $this->pages->save($page);
        $this->reset();
    }

    public function view(string $key, string $locale): ?PageView
    {
        $cacheKey = $key.'|'.$locale;
        if (\array_key_exists($cacheKey, $this->views)) {
            return $this->views[$cacheKey];
        }

        if (!\array_key_exists($key, $this->loaded)) {
            $this->loaded[$key] = $this->pages->findByKey($key);
        }
        $page = $this->loaded[$key];

        return $this->views[$cacheKey] = null === $page ? null : $this->toView($page, $locale);
    }

    /** Between requests of a long-running process (messenger workers): forget the cached pages and views. */
    public function reset(): void
    {
        $this->views = [];
        $this->loaded = [];
    }

    /**
     * @return list<string>
     */
    public function locales(): array
    {
        return $this->locales;
    }

    private function toView(Page $page, string $locale): PageView
    {
        $own = $page->findTranslation($locale);
        $fallback = null === $this->fallbackLocale || $this->fallbackLocale === $locale ? null : $page->findTranslation($this->fallbackLocale);
        $pick = static fn (string $getter): ?string => $own?->{$getter}() ?? $fallback?->{$getter}();

        // Sanitized again on output: rows written before the allowlist changed stay safe.
        $body = $this->sanitizer->sanitize($pick('getBody'));

        return new PageView(
            key: $page->getKey(),
            locale: $locale,
            title: $pick('getTitle'),
            lead: $pick('getLead'),
            bodyHtml: $body,
            bodyText: $this->sanitizer->toPlainText($body),
            seoTitle: $own?->getSeoTitle(),
            seoDescription: $own?->getSeoDescription(),
            updatedAt: $page->getUpdatedAt(),
        );
    }
}
