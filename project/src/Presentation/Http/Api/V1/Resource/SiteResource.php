<?php

declare(strict_types=1);

namespace App\Presentation\Http\Api\V1\Resource;

final readonly class SiteResource
{
    /**
     * @param array{email: ?string, phone: ?string, location: ?string} $contacts
     * @param list<array{network: string, url: string, label: string}> $social
     */
    public function __construct(
        public string $artistName,
        public ?string $tagline,
        public ?string $intro,
        public ?string $about,
        public array $contacts,
        public array $social,
        public ?string $seoDescription,
        /** The same texts as sanitized HTML (headings, lists, links). */
        public ?string $introHtml,
        public ?string $aboutHtml,
    ) {
    }
}
