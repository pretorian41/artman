<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Artman\ContentPages\Html\RichTextSanitizer;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;
use Symfony\Component\Uid\Uuid;

/**
 * Auto-generated Migration: Please modify to your needs!
 */
final class Version20261202182726 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Content pages (artman/content-pages-bundle); "about" and "home" texts copied from site_settings as HTML';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE content_page (id UUID NOT NULL, page_key VARCHAR(64) NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_content_page_key ON content_page (page_key)');
        $this->addSql('CREATE TABLE content_page_translation (id UUID NOT NULL, locale VARCHAR(8) NOT NULL, title VARCHAR(200) DEFAULT NULL, lead TEXT DEFAULT NULL, body TEXT DEFAULT NULL, seo_title VARCHAR(200) DEFAULT NULL, seo_description VARCHAR(320) DEFAULT NULL, page_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_content_page_translation ON content_page_translation (page_id, locale)');
        $this->addSql('CREATE INDEX IDX_1BE96AEFC4663E4 ON content_page_translation (page_id)');
        $this->addSql('ALTER TABLE content_page_translation ADD CONSTRAINT FK_1BE96AEFC4663E4 FOREIGN KEY (page_id) REFERENCES content_page (id) ON DELETE CASCADE NOT DEFERRABLE');
    }

    /**
     * Texts move from site_settings (plain text, blank line between paragraphs) into pages as HTML.
     * The old columns are dropped by the next migration, after this copy.
     */
    public function postUp(Schema $schema): void
    {
        $settings = $this->connection->fetchAssociative('SELECT about_text, about_text_en, home_intro, home_intro_en FROM site_settings LIMIT 1');
        if (false === $settings) {
            return;
        }

        $now = new \DateTimeImmutable()->format('Y-m-d H:i:sP');
        $pages = ['about' => ['about_text', 'about_text_en'], 'home' => ['home_intro', 'home_intro_en']];
        foreach ($pages as $key => [$uk, $en]) {
            $bodies = array_filter(['uk' => RichTextSanitizer::fromPlainText($settings[$uk]), 'en' => RichTextSanitizer::fromPlainText($settings[$en])]);
            if ([] === $bodies) {
                continue;
            }

            $pageId = Uuid::v7()->toRfc4122();
            $this->connection->insert('content_page', ['id' => $pageId, 'page_key' => $key, 'updated_at' => $now]);
            foreach ($bodies as $locale => $body) {
                $this->connection->insert('content_page_translation', ['id' => Uuid::v7()->toRfc4122(), 'page_id' => $pageId, 'locale' => $locale, 'body' => $body]);
            }
        }
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE content_page_translation DROP CONSTRAINT FK_1BE96AEFC4663E4');
        $this->addSql('DROP TABLE content_page');
        $this->addSql('DROP TABLE content_page_translation');
    }
}
