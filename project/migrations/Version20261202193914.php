<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Profile links move from three site_settings columns to the ordered social_link list (artman/social-links-bundle).
 */
final class Version20261202193914 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Social links: site_settings columns → social_link rows';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('CREATE TABLE social_link (id UUID NOT NULL, url VARCHAR(500) NOT NULL, platform VARCHAR(32) DEFAULT NULL, label VARCHAR(60) DEFAULT NULL, position INT NOT NULL, visible BOOLEAN NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE INDEX social_link_position_idx ON social_link (position)');
        // Existing links keep their old order; the platform is left to detection (NULL).
        foreach (['instagram_url', 'pinterest_url', 'facebook_url'] as $position => $column) {
            $this->addSql(\sprintf(
                'INSERT INTO social_link (id, url, platform, label, position, visible) SELECT gen_random_uuid(), %1$s, NULL, NULL, %2$d, true FROM (SELECT %1$s FROM site_settings ORDER BY id LIMIT 1) AS current WHERE COALESCE(%1$s, \'\') <> \'\'',
                $column,
                $position,
            ));
        }
        $this->addSql('ALTER TABLE site_settings DROP instagram_url');
        $this->addSql('ALTER TABLE site_settings DROP pinterest_url');
        $this->addSql('ALTER TABLE site_settings DROP facebook_url');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE site_settings ADD instagram_url VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD pinterest_url VARCHAR(255) DEFAULT NULL');
        $this->addSql('ALTER TABLE site_settings ADD facebook_url VARCHAR(255) DEFAULT NULL');
        // Back to the columns: the first link of each of the three platforms (others are lost).
        foreach (['instagram', 'pinterest', 'facebook'] as $platform) {
            $this->addSql(\sprintf(
                'UPDATE site_settings SET %1$s_url = (SELECT url FROM social_link WHERE COALESCE(platform, \'%1$s\') = \'%1$s\' AND url ~* \'%1$s\' ORDER BY position LIMIT 1)',
                $platform,
            ));
        }
        $this->addSql('DROP TABLE social_link');
    }
}
