<?php

declare(strict_types=1);

namespace App\Application\Site;

use App\Application\Locale\SupportedLocale;
use App\Domain\Site\Entity\SiteSettings;
use App\Domain\Site\Repository\SiteSettingsRepositoryInterface;
use Artman\ContentPages\Service\PageService;
use Artman\SocialLinks\Service\SocialLinkService;
use Symfony\Contracts\Service\ResetInterface;

final class SiteSettingsService implements ResetInterface
{
    public const string DEFAULT_ARTIST_NAME = 'Yana Art';

    /** Keys of the editable pages (artman/content-pages-bundle) of the public site. */
    public const string HOME_PAGE = 'home';
    public const string ABOUT_PAGE = 'about';
    public const string CONTACTS_PAGE = 'contacts';

    /** @var array<string, SiteInfo> per-request cache, keyed by locale */
    private array $info = [];

    public function __construct(
        private readonly SiteSettingsRepositoryInterface $settings,
        private readonly PageService $pages,
        private readonly SocialLinkService $socialLinks,
    ) {
    }

    public function info(SupportedLocale $locale = SupportedLocale::Uk): SiteInfo
    {
        if (isset($this->info[$locale->value])) {
            return $this->info[$locale->value];
        }

        $settings = $this->settings->findCurrent() ?? new SiteSettings(self::DEFAULT_ARTIST_NAME);
        // Long texts live in editable pages (artman/content-pages-bundle), with the bundle's locale fallback.
        $home = $this->pages->view(self::HOME_PAGE, $locale->value);
        $about = $this->pages->view(self::ABOUT_PAGE, $locale->value);

        return $this->info[$locale->value] = new SiteInfo(
            artistName: (string) $locale->pick($settings->getArtistName(), $settings->getArtistNameEn()),
            tagline: $locale->pick($settings->getTagline(), $settings->getTaglineEn()),
            homeIntro: $home?->bodyText,
            aboutText: $about?->bodyText,
            contactEmail: $settings->getContactEmail(),
            contactPhone: $settings->getContactPhone(),
            location: $locale->pick($settings->getLocation(), $settings->getLocationEn()),
            // Profile links live in artman/social-links-bundle (admin "Site → Social links").
            socialLinks: $this->socialLinks->visible(),
            defaultSeoDescription: $locale->pick($settings->getDefaultSeoDescription(), $settings->getDefaultSeoDescriptionEn()),
            homeIntroHtml: $home?->bodyHtml,
            aboutHtml: $about?->bodyHtml,
        );
    }

    /**
     * The settings record for editing; created if it does not exist yet.
     */
    public function forEditing(): SiteSettings
    {
        $settings = $this->settings->findCurrent();
        if (null === $settings) {
            $settings = new SiteSettings(self::DEFAULT_ARTIST_NAME);
            $this->settings->save($settings);
        }

        return $settings;
    }

    public function save(SiteSettings $settings): void
    {
        $this->settings->save($settings);
        $this->reset();
    }

    public function reset(): void
    {
        $this->info = [];
    }
}
