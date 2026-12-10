<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * SEO content for listing pages and responsive images:
 * - category: SEO title/description overrides (uk/en);
 * - tag: description (shown on the tag page; makes it indexable) and SEO overrides (uk/en);
 * - project_image.variants: WebP versions for srcset; existing photos get them via app:media:generate-variants.
 */
final class Version20261129100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'SEO fields for categories and tags, WebP variants of project images';
    }

    public function up(Schema $schema): void
    {
        foreach (['category', 'tag'] as $table) {
            $this->addSql("ALTER TABLE {$table} ADD seo_title VARCHAR(200) DEFAULT NULL");
            $this->addSql("ALTER TABLE {$table} ADD seo_description VARCHAR(320) DEFAULT NULL");
            $this->addSql("ALTER TABLE {$table} ADD seo_title_en VARCHAR(200) DEFAULT NULL");
            $this->addSql("ALTER TABLE {$table} ADD seo_description_en VARCHAR(320) DEFAULT NULL");
        }
        $this->addSql('ALTER TABLE tag ADD description TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE tag ADD description_en TEXT DEFAULT NULL');
        $this->addSql("ALTER TABLE project_image ADD variants JSON DEFAULT '{}' NOT NULL");
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE project_image DROP variants');
        $this->addSql('ALTER TABLE tag DROP description');
        $this->addSql('ALTER TABLE tag DROP description_en');
        foreach (['category', 'tag'] as $table) {
            $this->addSql("ALTER TABLE {$table} DROP seo_title");
            $this->addSql("ALTER TABLE {$table} DROP seo_description");
            $this->addSql("ALTER TABLE {$table} DROP seo_title_en");
            $this->addSql("ALTER TABLE {$table} DROP seo_description_en");
        }
    }
}
