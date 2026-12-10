<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261117105320 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'English versions of content (*_en fields, falling back to Ukrainian)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category ADD name_en VARCHAR(120) DEFAULT NULL');
        $this->addSql('ALTER TABLE category ADD description_en TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD title_en VARCHAR(200) DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD description_en TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD seo_title_en VARCHAR(200) DEFAULT NULL');
        $this->addSql('ALTER TABLE project ADD seo_description_en VARCHAR(320) DEFAULT NULL');
        $this->addSql('ALTER TABLE project_image ADD alt_text_en VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD artist_name_en VARCHAR(120) DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD tagline_en VARCHAR(200) DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD home_intro_en TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD about_text_en TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD location_en VARCHAR(120) DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD default_seo_description_en VARCHAR(320) DEFAULT NULL');
        $this->addSql('ALTER TABLE tag ADD name_en VARCHAR(80) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE category DROP name_en');
        $this->addSql('ALTER TABLE category DROP description_en');
        $this->addSql('ALTER TABLE project DROP title_en');
        $this->addSql('ALTER TABLE project DROP description_en');
        $this->addSql('ALTER TABLE project DROP seo_title_en');
        $this->addSql('ALTER TABLE project DROP seo_description_en');
        $this->addSql('ALTER TABLE project_image DROP alt_text_en');
        $this->addSql('ALTER TABLE site_settings DROP artist_name_en');
        $this->addSql('ALTER TABLE site_settings DROP tagline_en');
        $this->addSql('ALTER TABLE site_settings DROP home_intro_en');
        $this->addSql('ALTER TABLE site_settings DROP about_text_en');
        $this->addSql('ALTER TABLE site_settings DROP location_en');
        $this->addSql('ALTER TABLE site_settings DROP default_seo_description_en');
        $this->addSql('ALTER TABLE tag DROP name_en');
    }
}
