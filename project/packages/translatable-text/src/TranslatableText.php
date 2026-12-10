<?php

declare(strict_types=1);

namespace Artman\TranslatableText;

use Symfony\Contracts\Translation\TranslatableInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Text shown to a person: a translation key + parameters, without a ready-made string.
 *
 * Translation happens at display time (in the viewer's language), so an error
 * that a worker wrote to the database is seen by an admin in their own language. A parameter may be another
 * TranslatableText — it is translated into the same language.
 *
 * The translator returns an unknown key as is: this way old records with ready-made text
 * (from before translations existed) are displayed unchanged.
 */
final readonly class TranslatableText implements TranslatableInterface, \Stringable
{
    public const string DOMAIN = 'errors';

    /** Long parameter values (API responses) are truncated so as not to bloat the database. */
    private const int MAX_PARAMETER_LENGTH = 1000;

    /** @var array<string, string|int|float|bool|self|null> */
    public array $parameters;

    /**
     * @param array<string, string|int|float|bool|self|null> $parameters
     */
    public function __construct(
        public string $id,
        array $parameters = [],
        public string $domain = self::DOMAIN,
    ) {
        $this->parameters = array_map(
            static fn (mixed $value): mixed => \is_string($value) ? mb_substr($value, 0, self::MAX_PARAMETER_LENGTH) : $value,
            $parameters,
        );
    }

    public function trans(TranslatorInterface $translator, ?string $locale = null): string
    {
        $parameters = array_map(
            static fn (mixed $value): mixed => $value instanceof self ? $value->trans($translator, $locale) : $value,
            $this->parameters,
        );

        return $translator->trans($this->id, $parameters, $this->domain, $locale);
    }

    /**
     * @return array{id: string, parameters: array<string, mixed>, domain: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'parameters' => array_map(static fn (mixed $value): mixed => $value instanceof self ? $value->toArray() : $value, $this->parameters),
            'domain' => $this->domain,
        ];
    }

    /**
     * @param array<mixed> $data result of toArray()
     */
    public static function fromArray(array $data): self
    {
        $parameters = [];
        foreach (\is_array($data['parameters'] ?? null) ? $data['parameters'] : [] as $name => $value) {
            $parameters[(string) $name] = match (true) {
                \is_array($value) => self::fromArray($value),
                null === $value || \is_scalar($value) => $value,
                default => null,
            };
        }

        return new self(
            \is_string($data['id'] ?? null) ? $data['id'] : '',
            $parameters,
            \is_string($data['domain'] ?? null) ? $data['domain'] : self::DOMAIN,
        );
    }

    /**
     * Not for humans: the key and parameters for logs and exceptions' getMessage().
     */
    public function __toString(): string
    {
        if ([] === $this->parameters) {
            return $this->id;
        }

        return $this->id.' '.json_encode(
            array_map(static fn (mixed $value): mixed => $value instanceof self ? (string) $value : $value, $this->parameters),
            \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PARTIAL_OUTPUT_ON_ERROR,
        );
    }
}
