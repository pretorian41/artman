<?php

declare(strict_types=1);

namespace App\Presentation\Twig;

use App\Application\Locale\SupportedLocale;
use App\Application\Site\SiteInfo;
use App\Application\Site\SiteSettingsService;
use Symfony\Component\HttpFoundation\RequestStack;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

final class SiteExtension extends AbstractExtension
{
    public function __construct(
        private readonly SiteSettingsService $settings,
        private readonly RequestStack $requests,
    ) {
    }

    public function getFunctions(): array
    {
        return [
            new TwigFunction('site', $this->site(...)),
        ];
    }

    public function getFilters(): array
    {
        return [
            // Plain text → paragraphs: a blank line separates <p>, a line break becomes <br>.
            new TwigFilter('paragraphs', $this->paragraphs(...), ['is_safe' => ['html']]),
        ];
    }

    /** Site settings in the current request's language. */
    public function site(): SiteInfo
    {
        $locale = SupportedLocale::tryFrom((string) $this->requests->getCurrentRequest()?->getLocale()) ?? SupportedLocale::default();

        return $this->settings->info($locale);
    }

    public function paragraphs(?string $text): string
    {
        if (null === $text || '' === trim($text)) {
            return '';
        }

        $blocks = preg_split('/\R\s*\R/u', trim($text)) ?: [];
        $html = '';
        foreach ($blocks as $block) {
            $escaped = htmlspecialchars(trim($block), \ENT_QUOTES | \ENT_SUBSTITUTE | \ENT_HTML5, 'UTF-8');
            $html .= '<p>'.nl2br($escaped, false).'</p>';
        }

        return $html;
    }
}
