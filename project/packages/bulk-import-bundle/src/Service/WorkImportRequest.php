<?php

declare(strict_types=1);

namespace Artman\BulkImport\Service;

use Artman\BulkImport\Date\WorkDateDetector;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Parameters of works.import: photos of one work (paths inside the import directory, the first is the cover)
 * with a shared description and tags.
 */
final class WorkImportRequest
{
    public const int MAX_PHOTOS = 20;

    /** @var list<string> */
    #[Assert\Count(min: 1, max: self::MAX_PHOTOS)]
    #[Assert\All([new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: 500)])]
    public array $photos = [];

    #[Assert\Length(max: 200)]
    public ?string $title = null;

    #[Assert\Length(max: 5000)]
    public ?string $description = null;

    /** @var list<string> */
    #[Assert\Count(max: 30)]
    #[Assert\All([new Assert\Type('string'), new Assert\NotBlank(), new Assert\Length(max: 80)])]
    public array $tags = [];

    /** "2019", "2019-06" or "2019-06-12". */
    public ?string $date = null;

    /** The client's own ID: resubmitting the same request returns the existing import. */
    #[Assert\Length(max: 190)]
    public ?string $externalId = null;

    #[Assert\Callback]
    public function validateDate(ExecutionContextInterface $context): void
    {
        if (null !== $this->date && !WorkDateDetector::isValidRequestedDate($this->date)) {
            $context->buildViolation('bulk_import.date.invalid')->atPath('date')->addViolation();
        }
    }
}
