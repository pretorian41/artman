<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261117100012 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Site settings (texts, contacts, social networks)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE site_settings (id UUID NOT NULL, artist_name VARCHAR(120) NOT NULL, tagline VARCHAR(200) DEFAULT NULL, home_intro TEXT DEFAULT NULL, about_text TEXT DEFAULT NULL, contact_email VARCHAR(180) DEFAULT NULL, contact_phone VARCHAR(40) DEFAULT NULL, location VARCHAR(120) DEFAULT NULL, instagram_url VARCHAR(255) DEFAULT NULL, pinterest_url VARCHAR(255) DEFAULT NULL, facebook_url VARCHAR(255) DEFAULT NULL, default_seo_description VARCHAR(320) DEFAULT NULL, PRIMARY KEY (id))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE site_settings');
    }
}
