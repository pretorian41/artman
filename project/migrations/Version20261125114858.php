<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261125114858 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Social networks: connected accounts (social_account) and publications (publication)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE publication (id UUID NOT NULL, platform VARCHAR(20) NOT NULL, status VARCHAR(20) NOT NULL, title VARCHAR(100) DEFAULT NULL, caption TEXT NOT NULL, hashtags VARCHAR(1000) DEFAULT NULL, board_id VARCHAR(64) DEFAULT NULL, board_name VARCHAR(180) DEFAULT NULL, image_ids JSON NOT NULL, external_id VARCHAR(100) DEFAULT NULL, external_url VARCHAR(500) DEFAULT NULL, scheduled_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, published_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, processing_started_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, error_message TEXT DEFAULT NULL, retry_count INT NOT NULL, created_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, project_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX idx_publication_due ON publication (status, scheduled_at)');
        $this->addSql('CREATE INDEX idx_publication_project ON publication (project_id, platform)');
        $this->addSql('CREATE INDEX IDX_AF3C6779166D1F9C ON publication (project_id)');
        $this->addSql('CREATE TABLE social_account (id UUID NOT NULL, platform VARCHAR(20) NOT NULL, external_account_id VARCHAR(100) NOT NULL, username VARCHAR(150) NOT NULL, encrypted_access_token TEXT NOT NULL, encrypted_refresh_token TEXT DEFAULT NULL, access_token_expires_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, refresh_token_expires_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL, scopes VARCHAR(500) DEFAULT NULL, last_error TEXT DEFAULT NULL, connected_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_social_account_platform ON social_account (platform)');
        $this->addSql('ALTER TABLE publication ADD CONSTRAINT FK_AF3C6779166D1F9C FOREIGN KEY (project_id) REFERENCES project (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE publication DROP CONSTRAINT FK_AF3C6779166D1F9C');
        $this->addSql('DROP TABLE publication');
        $this->addSql('DROP TABLE social_account');
    }
}
