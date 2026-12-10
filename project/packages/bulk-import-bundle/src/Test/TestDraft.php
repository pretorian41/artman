<?php

declare(strict_types=1);

namespace Artman\BulkImport\Test;

use Artman\BulkImport\Target\ImportedDraftInterface;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

/** A draft entity for the bundle's own tests (resolve_target_entities target in BulkImportTestKernel). */
#[ORM\Entity]
#[ORM\Table(name: 'test_draft')]
class TestDraft implements ImportedDraftInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    /**
     * @param list<string> $photoHashes
     */
    public function __construct(
        #[ORM\Column]
        public string $title = 'Draft',
        public array $photoHashes = [],
    ) {
        $this->id = Uuid::v7();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function __toString(): string
    {
        return $this->title;
    }
}
