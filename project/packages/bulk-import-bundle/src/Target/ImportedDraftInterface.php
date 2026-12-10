<?php

declare(strict_types=1);

namespace Artman\BulkImport\Target;

use Symfony\Component\Uid\Uuid;

/**
 * The application entity an import becomes (a draft portfolio work, etc.).
 *
 * The bundle does not know the class: Doctrine substitutes it via resolve_target_entities
 * (the bulk_import.draft_class option).
 */
interface ImportedDraftInterface extends \Stringable
{
    public function getId(): Uuid;
}
