<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

/**
 * Checkpoints of a multi-step publication (e.g. the ID of an Instagram media container).
 *
 * set() immediately saves the value to the database, so it survives a worker crash. The core clears
 * the checkpoints after a successful publication.
 */
final class PublishContext
{
    /**
     * @param array<string, string>           $checkpoints
     * @param \Closure(string, ?string): void $persist
     */
    public function __construct(
        private array $checkpoints,
        private readonly \Closure $persist,
    ) {
    }

    public function get(string $key): ?string
    {
        return $this->checkpoints[$key] ?? null;
    }

    public function set(string $key, ?string $value): void
    {
        if (null === $value) {
            unset($this->checkpoints[$key]);
        } else {
            $this->checkpoints[$key] = $value;
        }
        ($this->persist)($key, $value);
    }
}
