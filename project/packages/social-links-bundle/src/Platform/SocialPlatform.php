<?php

declare(strict_types=1);

namespace Artman\SocialLinks\Platform;

/**
 * Catalogue of profile platforms: brand name, icon and the hosts a profile URL lives on.
 * "website" is anything else (a personal site, a shop on another platform, a platform without an icon here).
 */
enum SocialPlatform: string
{
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case Pinterest = 'pinterest';
    case Behance = 'behance';
    case Dribbble = 'dribbble';
    case ArtStation = 'artstation';
    case DeviantArt = 'deviantart';
    case TikTok = 'tiktok';
    case YouTube = 'youtube';
    case Vimeo = 'vimeo';
    case X = 'x';
    case Threads = 'threads';
    case Bluesky = 'bluesky';
    case Mastodon = 'mastodon';
    case Telegram = 'telegram';
    case Patreon = 'patreon';
    case Flickr = 'flickr';
    case Tumblr = 'tumblr';
    case Substack = 'substack';
    case Website = 'website';

    /**
     * Platform of a profile URL by its host; "website" when no platform matches.
     * Mastodon lives on any instance, so it is never detected: it has to be chosen explicitly.
     */
    public static function detect(string $url): self
    {
        $host = self::host($url);
        if (null !== $host) {
            foreach (self::cases() as $platform) {
                if ($platform->matchesHost($host)) {
                    return $platform;
                }
            }
        }

        return self::Website;
    }

    /**
     * Lower-case host without "www." and language subdomains ("uk.pinterest.com" → "pinterest.com" is matched too).
     */
    public static function host(string $url): ?string
    {
        $host = parse_url(trim($url), \PHP_URL_HOST);
        if (!\is_string($host) || '' === $host) {
            return null;
        }

        return preg_replace('/^www\./', '', strtolower($host));
    }

    public function label(): ?string
    {
        return match ($this) {
            self::Instagram => 'Instagram',
            self::Facebook => 'Facebook',
            self::Pinterest => 'Pinterest',
            self::Behance => 'Behance',
            self::Dribbble => 'Dribbble',
            self::ArtStation => 'ArtStation',
            self::DeviantArt => 'DeviantArt',
            self::TikTok => 'TikTok',
            self::YouTube => 'YouTube',
            self::Vimeo => 'Vimeo',
            self::X => 'X',
            self::Threads => 'Threads',
            self::Bluesky => 'Bluesky',
            self::Mastodon => 'Mastodon',
            self::Telegram => 'Telegram',
            self::Patreon => 'Patreon',
            self::Flickr => 'Flickr',
            self::Tumblr => 'Tumblr',
            self::Substack => 'Substack',
            // A website is named by its host (see SocialLink::getDisplayLabel()).
            self::Website => null,
        };
    }

    public function iconPath(): string
    {
        return SocialIcons::path($this->value);
    }

    /**
     * Hosts (with all their subdomains) a profile of this platform lives on; empty — any host.
     *
     * @return list<string>
     */
    public function hosts(): array
    {
        return match ($this) {
            self::Instagram => ['instagram.com'],
            self::Facebook => ['facebook.com', 'fb.com'],
            self::Pinterest => ['pinterest.com', 'pinterest.co.uk', 'pinterest.de', 'pinterest.fr', 'pinterest.ca', 'pinterest.com.au', 'pin.it'],
            self::Behance => ['behance.net'],
            self::Dribbble => ['dribbble.com'],
            self::ArtStation => ['artstation.com'],
            self::DeviantArt => ['deviantart.com'],
            self::TikTok => ['tiktok.com'],
            self::YouTube => ['youtube.com', 'youtu.be'],
            self::Vimeo => ['vimeo.com'],
            self::X => ['x.com', 'twitter.com'],
            self::Threads => ['threads.net', 'threads.com'],
            self::Bluesky => ['bsky.app'],
            self::Telegram => ['t.me', 'telegram.me'],
            self::Patreon => ['patreon.com'],
            self::Flickr => ['flickr.com'],
            self::Tumblr => ['tumblr.com'],
            self::Substack => ['substack.com'],
            self::Mastodon, self::Website => [],
        };
    }

    public function matchesHost(string $host): bool
    {
        foreach ($this->hosts() as $platformHost) {
            if ($host === $platformHost || str_ends_with($host, '.'.$platformHost)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a URL may be saved as this platform: any host for platforms without a host list.
     */
    public function accepts(string $url): bool
    {
        if ([] === $this->hosts()) {
            return true;
        }
        $host = self::host($url);

        return null !== $host && $this->matchesHost($host);
    }
}
