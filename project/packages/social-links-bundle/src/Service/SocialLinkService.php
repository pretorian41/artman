<?php

declare(strict_types=1);

namespace Artman\SocialLinks\Service;

use Artman\SocialLinks\Entity\SocialLink;
use Artman\SocialLinks\Repository\SocialLinkRepositoryInterface;
use Artman\SocialLinks\View\SocialLinkView;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Reading (visible links, cached per request) and ordering (move up/down) of social links.
 */
final class SocialLinkService implements ResetInterface
{
    /** @var list<SocialLinkView>|null */
    private ?array $visible = null;

    public function __construct(
        private readonly SocialLinkRepositoryInterface $links,
    ) {
    }

    /**
     * @return list<SocialLinkView>
     */
    public function visible(): array
    {
        return $this->visible ??= array_values(array_map(
            SocialLinkView::fromEntity(...),
            array_filter($this->links->findAllOrdered(), static fn (SocialLink $link): bool => $link->isVisible()),
        ));
    }

    /**
     * @return list<SocialLink>
     */
    public function all(): array
    {
        return $this->links->findAllOrdered();
    }

    /**
     * A new link goes to the end of the list.
     */
    public function add(SocialLink $link): void
    {
        $last = array_last($this->links->findAllOrdered());
        $link->setPosition(null === $last ? 0 : $last->getPosition() + 1);
        $this->save($link);
    }

    public function save(SocialLink $link): void
    {
        $this->links->save($link);
        $this->reset();
    }

    public function remove(SocialLink $link): void
    {
        $this->links->remove($link);
        $this->reset();
    }

    /**
     * Swaps the link with its neighbour; positions are renumbered 0…n-1 on the way.
     *
     * @param -1|1 $direction -1 — up (earlier), 1 — down
     */
    public function move(SocialLink $link, int $direction): void
    {
        $ordered = $this->links->findAllOrdered();
        $index = array_search($link, $ordered, true);
        if (false === $index) {
            return;
        }
        $target = $index + $direction;
        if (isset($ordered[$target])) {
            [$ordered[$index], $ordered[$target]] = [$ordered[$target], $ordered[$index]];
        }
        $this->renumber($ordered);
    }

    public function reset(): void
    {
        $this->visible = null;
    }

    /**
     * @param list<SocialLink> $ordered
     */
    private function renumber(array $ordered): void
    {
        foreach ($ordered as $position => $link) {
            $link->setPosition($position);
        }
        $this->links->save(...$ordered);
        $this->reset();
    }
}
