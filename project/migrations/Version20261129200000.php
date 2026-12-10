<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Bulk photo import:
 * - work_import — the log of JSON-RPC works.import requests (queued → draft created / duplicate / failed);
 * - project.work_date (+ precision, source) — when the work was made; groups drafts by year;
 * - project_image.sha256 — hash of the original, so the same photo is not imported twice.
 */
final class Version20261129200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Bulk photo import: work_import log, work date of projects, SHA-256 of images';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE work_import (id UUID NOT NULL, external_id VARCHAR(190) DEFAULT NULL, paths JSON NOT NULL, title VARCHAR(200) DEFAULT NULL, description TEXT DEFAULT NULL, tags JSON NOT NULL, requested_date VARCHAR(10) DEFAULT NULL, status VARCHAR(20) NOT NULL, skipped_paths JSON NOT NULL, error JSON DEFAULT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, finished_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, project_id UUID DEFAULT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_work_import_status ON work_import (status, created_at)');
        $this->addSql('CREATE UNIQUE INDEX uniq_work_import_external_id ON work_import (external_id)');
        $this->addSql('CREATE INDEX IDX_36B7083F166D1F9C ON work_import (project_id)');
        $this->addSql('ALTER TABLE work_import ADD CONSTRAINT FK_36B7083F166D1F9C FOREIGN KEY (project_id) REFERENCES project (id) ON DELETE SET NULL NOT DEFERRABLE');
        $this->addSql('ALTER TABLE project ADD work_date DATE DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD work_date_precision VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD work_date_source VARCHAR(10) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_project_draft_work_date ON project (status, work_date)');
        $this->addSql('ALTER TABLE project_image ADD sha256 VARCHAR(64) DEFAULT NULL');
        $this->addSql('CREATE INDEX idx_project_image_sha256 ON project_image (sha256)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE work_import');
        $this->addSql('DROP INDEX idx_project_draft_work_date');
        $this->addSql('ALTER TABLE project DROP work_date');
        $this->addSql('ALTER TABLE project DROP work_date_precision');
        $this->addSql('ALTER TABLE project DROP work_date_source');
        $this->addSql('DROP INDEX idx_project_image_sha256');
        $this->addSql('ALTER TABLE project_image DROP sha256');
    }
}
