<?php

declare(strict_types=1);

namespace Artman\SocialLinks\Tests\Unit;

use Artman\SocialLinks\Entity\SocialLink;
use Artman\SocialLinks\Platform\SocialPlatform;
use Artman\SocialLinks\Repository\SocialLinkRepositoryInterface;
use Artman\SocialLinks\Service\SocialLinkService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Validation;

final class SocialLinkServiceTest extends TestCase
{
    private const string INSTAGRAM_URL = 'https://instagram.com/artist';
    private const string BEHANCE_URL = 'https://www.behance.net/artist';
    private const string WEBSITE_URL = 'https://studio.example.com/works';

    public function testVisibleLinksInOrderWithLabels(): void
    {
        $service = new SocialLinkService(new InMemorySocialLinkRepository());
        $service->add($instagram = new SocialLink(self::INSTAGRAM_URL));
        $service->add($behance = new SocialLink(self::BEHANCE_URL));
        $service->add($site = new SocialLink(self::WEBSITE_URL));
        $hidden = new SocialLink('https://x.com/artist');
        $hidden->setVisible(false);
        $service->add($hidden);

        self::assertSame([0, 1, 2, 3], array_map(static fn (SocialLink $l): int => $l->getPosition(), [$instagram, $behance, $site, $hidden]));

        $views = $service->visible();
        self::assertSame(['instagram', 'behance', 'website'], array_column(array_map(get_object_vars(...), $views), 'platform'));
        self::assertSame(['Instagram', 'Behance', 'studio.example.com'], array_column(array_map(get_object_vars(...), $views), 'label'));

        $site->setLabel('  Майстерня ');
        $service->save($site);
        self::assertSame('Майстерня', $service->visible()[2]->label, 'own label wins; cache is reset on save');
    }

    public function testMove(): void
    {
        $service = new SocialLinkService(new InMemorySocialLinkRepository());
        $service->add($a = new SocialLink(self::INSTAGRAM_URL));
        $service->add($b = new SocialLink(self::BEHANCE_URL));
        $service->add($c = new SocialLink(self::WEBSITE_URL));

        $service->move($c, -1);
        self::assertSame([$a, $c, $b], $service->all());
        $service->move($a, -1);
        self::assertSame([$a, $c, $b], $service->all(), 'the first one stays first');
        $service->move($b, 1);
        self::assertSame([$a, $c, $b], $service->all(), 'the last one stays last');
        self::assertSame([0, 1, 2], array_map(static fn (SocialLink $l): int => $l->getPosition(), $service->all()));
    }

    public function testPlatformDetectionAndValidation(): void
    {
        $link = new SocialLink(self::INSTAGRAM_URL);
        self::assertNull($link->getPlatform());
        self::assertSame(SocialPlatform::Instagram, $link->getEffectivePlatform());
        $link->setUrl(self::BEHANCE_URL);
        self::assertSame(SocialPlatform::Behance, $link->getEffectivePlatform(), 'detected platform follows the URL');

        $validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
        self::assertCount(0, $validator->validate($link));

        $link->setPlatform(SocialPlatform::Instagram);
        $violations = $validator->validate($link);
        self::assertCount(1, $violations);
        self::assertSame('url', $violations[0]->getPropertyPath());

        $mastodon = new SocialLink('https://mastodon.social/@artist', SocialPlatform::Mastodon);
        self::assertCount(0, $validator->validate($mastodon));
        self::assertSame('Mastodon', $mastodon->getDisplayLabel());

        self::assertGreaterThan(0, \count($validator->validate(new SocialLink('javascript:alert(1)'))));
    }
}

final class InMemorySocialLinkRepository implements SocialLinkRepositoryInterface
{
    /** @var list<SocialLink> */
    private array $links = [];

    public function findAllOrdered(): array
    {
        $links = $this->links;
        usort($links, static fn (SocialLink $a, SocialLink $b): int => $a->getPosition() <=> $b->getPosition());

        return $links;
    }

    public function save(SocialLink ...$links): void
    {
        foreach ($links as $link) {
            if (!\in_array($link, $this->links, true)) {
                $this->links[] = $link;
            }
        }
    }

    public function remove(SocialLink $link): void
    {
        $this->links = array_values(array_filter($this->links, static fn (SocialLink $l): bool => $l !== $link));
    }
}
