<?php

declare(strict_types=1);

namespace App\Application\Catalog\View;

/**
 * Descriptive facts about a work, as a catalogue caption shows them: technique, size, when it was made.
 * Every part is optional; isEmpty() tells the templates to skip the block.
 */
final readonly class ArtworkDetails
{
    public function __construct(
        /** Technique and materials in the page language (the other language is not borrowed). */
        public ?string $medium,
        public ?float $heightCm,
        public ?float $widthCm,
        public ?float $depthCm,
        /** When the work was made; normalized to the first day of its month/year for coarser precision. */
        public ?\DateTimeImmutable $createdOn,
        /** 'DAY' | 'MONTH' | 'YEAR' (WorkDatePrecision value), null without a date. */
        public ?string $createdPrecision,
    ) {
    }

    /** Size is shown only with both main dimensions; depth is optional. */
    public function hasDimensions(): bool
    {
        return null !== $this->heightCm && null !== $this->widthCm;
    }

    /** ISO 8601 with only the known precision: "2024", "2024-03" or "2024-03-15" (JSON-LD, API). */
    public function createdIso(): ?string
    {
        return $this->createdOn?->format(match ($this->createdPrecision) {
            'YEAR' => 'Y',
            'MONTH' => 'Y-m',
            default => 'Y-m-d',
        });
    }

    public function isEmpty(): bool
    {
        return null === $this->medium && !$this->hasDimensions() && null === $this->createdOn;
    }
}
