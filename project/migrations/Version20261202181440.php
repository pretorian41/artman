<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202181440 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Artwork details: medium (uk/en) and physical size in centimetres';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project ADD medium VARCHAR(200) DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD medium_en VARCHAR(200) DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD height_cm NUMERIC(6, 1) DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD width_cm NUMERIC(6, 1) DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD depth_cm NUMERIC(6, 1) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project DROP medium');
        $this->addSql('ALTER TABLE project DROP medium_en');
        $this->addSql('ALTER TABLE project DROP height_cm');
        $this->addSql('ALTER TABLE project DROP width_cm');
        $this->addSql('ALTER TABLE project DROP depth_cm');
    }
}
