<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The bulk import moved into artman/bulk-import-bundle:
 * - work_import.project_id → draft_id (the bundle only knows ImportedDraftInterface);
 * - stored import errors move from the "errors" translation domain to the bundle's "bulk_import".
 */
final class Version20261129300000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bulk import in a bundle: work_import.draft_id, bulk_import translation domain for errors';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE work_import DROP CONSTRAINT fk_36b7083f166d1f9c');
        $this->addSql('DROP INDEX idx_36b7083f166d1f9c');
        $this->addSql('ALTER TABLE work_import RENAME COLUMN project_id TO draft_id');
        $this->addSql('ALTER TABLE work_import ADD CONSTRAINT FK_36B7083FE2F3C5D1 FOREIGN KEY (draft_id) REFERENCES project (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_36B7083FE2F3C5D1 ON work_import (draft_id)');
        $this->addSql(<<<'SQL'
            UPDATE work_import SET error = jsonb_set(error::jsonb, '{domain}', '"bulk_import"')::json
            WHERE error IS NOT NULL AND error->>'domain' = 'errors' AND error->>'id' LIKE 'import.%'
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            UPDATE work_import SET error = jsonb_set(error::jsonb, '{domain}', '"errors"')::json
            WHERE error IS NOT NULL AND error->>'domain' = 'bulk_import' AND error->>'id' LIKE 'import.%'
            SQL);
        $this->addSql('ALTER TABLE work_import DROP CONSTRAINT FK_36B7083FE2F3C5D1');
        $this->addSql('DROP INDEX IDX_36B7083FE2F3C5D1');
        $this->addSql('ALTER TABLE work_import RENAME COLUMN draft_id TO project_id');
        $this->addSql('ALTER TABLE work_import ADD CONSTRAINT fk_36b7083f166d1f9c FOREIGN KEY (project_id) REFERENCES project (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('CREATE INDEX idx_36b7083f166d1f9c ON work_import (project_id)');
    }
}
