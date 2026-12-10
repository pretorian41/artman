<?php

declare(strict_types=1);

namespace Artman\SocialPublishing\Service;

/**
 * What the administrator chose in the form: the checkbox and fields of each integration + a shared date.
 */
final readonly class ChannelSelection
{
    /**
     * @param array<string, array{enabled: bool, options: array<string, mixed>}> $channels    key — platform
     * @param ?\DateTimeImmutable                                                $scheduledAt null — as soon as possible
     */
    public function __construct(
        public array $channels,
        public ?\DateTimeImmutable $scheduledAt = null,
    ) {
    }

    /**
     * SocialChannelsType form data: [<platform> => ['enabled' => bool, 'options' => array], 'scheduledAt' => ?DateTimeImmutable].
     *
     * @param array<string, mixed> $data
     */
    public static function fromFormData(array $data): self
    {
        $channels = [];
        foreach ($data as $key => $value) {
            if (\is_array($value) && \array_key_exists('enabled', $value)) {
                $options = \is_array($value['options'] ?? null) ? $value['options'] : [];
                $channels[(string) $key] = ['enabled' => true === $value['enabled'], 'options' => self::normalize($options)];
            }
        }
        $scheduledAt = $data['scheduledAt'] ?? null;

        return new self($channels, $scheduledAt instanceof \DateTimeImmutable ? $scheduledAt : null);
    }

    /**
     * Scalars and arrays only: the options are stored as JSON.
     *
     * @param array<mixed> $options
     *
     * @return array<string, mixed>
     */
    private static function normalize(array $options): array
    {
        $normalized = [];
        foreach ($options as $key => $value) {
            $normalized[(string) $key] = match (true) {
                \is_array($value) => array_is_list($value) ? array_values(array_filter($value, is_scalar(...))) : self::normalize($value),
                null === $value || \is_scalar($value) => $value,
                $value instanceof \Stringable => (string) $value,
                default => null,
            };
        }

        return $normalized;
    }
}
