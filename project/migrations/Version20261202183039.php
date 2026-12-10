<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202183039 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Drop site_settings about/home texts: they live in content pages since Version20261202182726 (down() restores empty columns only)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings DROP home_intro');
        $this->addSql('ALTER TABLE site_settings DROP about_text');
        $this->addSql('ALTER TABLE site_settings DROP home_intro_en');
        $this->addSql('ALTER TABLE site_settings DROP about_text_en');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings ADD home_intro TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD about_text TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD home_intro_en TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD about_text_en TEXT DEFAULT NULL');
    }
}
