<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Integration;

use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * All installed integrations (services tagged social_publishing.integration).
 */
final class IntegrationRegistry
{
    /** @var array<string, SocialIntegrationInterface> */
    private array $integrations = [];

    /**
     * @param iterable<SocialIntegrationInterface> $integrations
     */
    public function __construct(
        #[AutowireIterator(SocialIntegrationInterface::TAG)]
        iterable $integrations,
    ) {
        foreach ($integrations as $integration) {
            $key = $integration->key();
            if (1 !== preg_match('/^[a-z][a-z0-9_]{0,29}$/', $key)) {
                throw new \LogicException(\sprintf('Invalid social integration key "%s": use [a-z0-9_], up to 30 characters.', $key));
            }
            if (isset($this->integrations[$key])) {
                throw new \LogicException(\sprintf('Social integration "%s" is registered twice.', $key));
            }
            $this->integrations[$key] = $integration;
        }
    }

    /**
     * @return array<string, SocialIntegrationInterface>
     */
    public function all(): array
    {
        return $this->integrations;
    }

    public function has(string $key): bool
    {
        return isset($this->integrations[$key]);
    }

    public function get(string $key): SocialIntegrationInterface
    {
        return $this->integrations[$key] ?? throw new \OutOfBoundsException(\sprintf('Social integration "%s" is not installed.', $key));
    }

    /** Human-readable name; for a platform whose bundle was removed — the key itself. */
    public function label(string $key): string
    {
        return isset($this->integrations[$key]) ? $this->integrations[$key]->label() : $key;
    }
}
