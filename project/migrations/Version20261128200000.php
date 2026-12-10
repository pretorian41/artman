<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Artman\SocialPublishing\Entity\Publication;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Social networks moved into bundles (artman/social-publishing-bundle + integrations):
 *
 * - social_channel — per-project channel settings (checkboxes in the form);
 * - publication: project_id → subject_id; platform content goes to payload (JSON); publication variant
 *   (Instagram "", Pinterest — image ID) and content fingerprints; uniqueness of (project, platform, variant)
 *   among non-cancelled ones is guaranteed by a partial index;
 * - platform keys are lowercase (instagram, pinterest), as in SocialIntegrationInterface::key();
 * - stored errors move to the bundles' translation domains;
 * - messages of old classes are removed from the queue, and PENDING publications become SCHEDULED for "now":
 *   the Scheduler will put them into the new queues within a minute.
 *
 * Old duplicates (several active publications of a project on a platform) get the variant "legacy:<id>":
 * they stay in the history, but channel synchronization leaves them alone.
 */
final class Version20261128200000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Social networks in bundles: social_channel, publication payload/variant/fingerprint, new error domains';
    }

    public function up(Schema $schema): void
    {
        // Read the data before the schema changes: addSql() is executed after returning from up().
        $publications = $this->connection->fetchAllAssociative(
            'SELECT id, project_id, platform, status, title, caption, hashtags, board_id, board_name, image_ids, error, created_at FROM publication ORDER BY created_at DESC',
        );
        $accounts = $this->connection->fetchAllAssociative('SELECT id, last_error FROM social_account WHERE last_error IS NOT NULL');

        // ---- social_channel -------------------------------------------------
        $this->addSql('CREATE TABLE social_channel (id UUID NOT NULL, platform VARCHAR(30) NOT NULL, enabled BOOLEAN NOT NULL, options JSON NOT NULL, updated_at TIMESTAMP(0) WITH TIME ZONE NOT NULL, subject_id UUID NOT NULL, PRIMARY KEY (id))');
        $this->addSql('CREATE UNIQUE INDEX uniq_social_channel ON social_channel (subject_id, platform)');
        $this->addSql('CREATE INDEX IDX_2D825BDA23EDC87 ON social_channel (subject_id)');
        $this->addSql('ALTER TABLE social_channel ADD CONSTRAINT FK_2D825BDA23EDC87 FOREIGN KEY (subject_id) REFERENCES project (id) ON DELETE CASCADE NOT DEFERRABLE');

        // ---- social_account -------------------------------------------------
        $this->addSql('ALTER TABLE social_account ALTER platform TYPE VARCHAR(30)');
        $this->addSql('UPDATE social_account SET platform = LOWER(platform)');
        foreach ($accounts as $account) {
            $this->addSql('UPDATE social_account SET last_error = :error WHERE id = :id', [
                'error' => self::json(self::remapText(self::decode($account['last_error']))),
                'id' => $account['id'],
            ]);
        }

        // ---- publication: new columns ---------------------------------------
        $this->addSql('ALTER TABLE publication DROP CONSTRAINT fk_af3c6779166d1f9c');
        $this->addSql('DROP INDEX idx_af3c6779166d1f9c');
        $this->addSql('DROP INDEX idx_publication_project');
        $this->addSql('ALTER TABLE publication RENAME COLUMN project_id TO subject_id');
        $this->addSql('ALTER TABLE publication ALTER platform TYPE VARCHAR(30)');
        $this->addSql('ALTER TABLE publication ADD variant VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE publication ADD payload JSON DEFAULT NULL');
        $this->addSql('ALTER TABLE publication ADD content_hash VARCHAR(40) DEFAULT NULL');
        $this->addSql('ALTER TABLE publication ADD published_content_hash VARCHAR(40) DEFAULT NULL');
        $this->addSql("ALTER TABLE publication ADD checkpoints JSON DEFAULT '{}' NOT NULL");

        // ---- publication: data ---------------------------------------------
        $taken = [];
        foreach ($publications as $row) {
            $platform = strtolower((string) $row['platform']);
            $imageIds = array_values(array_map('strval', (array) self::decode($row['image_ids'])));
            $payload = 'pinterest' === $platform
                ? ['board_id' => (string) $row['board_id'], 'board_name' => (string) $row['board_name'], 'title' => (string) $row['title'], 'description' => (string) $row['caption']]
                : ['caption' => trim($row['caption']."\n\n".($row['hashtags'] ?? ''))];
            $hash = Publication::hashContent($imageIds, $payload);

            $variant = 'pinterest' === $platform ? ($imageIds[0] ?? '') : '';
            $key = $row['project_id'].'|'.$platform.'|'.$variant;
            // Rows from newest to oldest: the newest active publication stays managed by the channel.
            if ('CANCELLED' !== $row['status']) {
                if (isset($taken[$key])) {
                    $variant = 'legacy:'.$row['id'];
                } else {
                    $taken[$key] = true;
                }
            }

            $error = self::decode($row['error']);
            $this->addSql(
                'UPDATE publication SET platform = :platform, variant = :variant, payload = :payload, content_hash = :hash, published_content_hash = :published, error = :error WHERE id = :id',
                [
                    'platform' => $platform,
                    'variant' => $variant,
                    'payload' => self::json($payload),
                    'hash' => $hash,
                    'published' => 'PUBLISHED' === $row['status'] ? $hash : null,
                    'error' => \is_array($error) ? self::json(self::remapText($error)) : null,
                    'id' => $row['id'],
                ],
            );
        }

        // Messages of old classes (PublishToInstagram, PublishToPinterest, RetryPublication) cannot be deserialized
        // after the deploy; the Scheduler will put their PENDING publications into the new queues.
        $this->addSql("DELETE FROM messenger_messages WHERE body LIKE '%PublishToInstagram%' OR body LIKE '%PublishToPinterest%' OR body LIKE '%RetryPublication%'");
        $this->addSql("UPDATE publication SET status = 'SCHEDULED', scheduled_at = LEAST(scheduled_at, NOW()) WHERE status = 'PENDING'");

        // ---- publication: constraints and old columns -----------------------
        $this->addSql('ALTER TABLE publication ALTER variant SET NOT NULL');
        $this->addSql('ALTER TABLE publication ALTER payload SET NOT NULL');
        $this->addSql('ALTER TABLE publication ALTER content_hash SET NOT NULL');
        $this->addSql('ALTER TABLE publication ALTER checkpoints DROP DEFAULT');
        $this->addSql('ALTER TABLE publication DROP title');
        $this->addSql('ALTER TABLE publication DROP caption');
        $this->addSql('ALTER TABLE publication DROP hashtags');
        $this->addSql('ALTER TABLE publication DROP board_id');
        $this->addSql('ALTER TABLE publication DROP board_name');
        $this->addSql('ALTER TABLE publication ADD CONSTRAINT FK_AF3C677923EDC87 FOREIGN KEY (subject_id) REFERENCES project (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX IDX_AF3C677923EDC87 ON publication (subject_id)');
        $this->addSql('CREATE INDEX idx_publication_subject ON publication (subject_id, platform)');
        $this->addSql("CREATE UNIQUE INDEX uniq_publication_variant ON publication (subject_id, platform, variant) WHERE (status <> 'CANCELLED')");
    }

    public function down(Schema $schema): void
    {
        // Channels and fingerprints are lost; texts are restored from payload, errors stay in the new domains.
        $this->addSql('DROP TABLE social_channel');
        $this->addSql('UPDATE social_account SET platform = UPPER(platform)');
        $this->addSql('ALTER TABLE social_account ALTER platform TYPE VARCHAR(20)');

        $this->addSql('DROP INDEX uniq_publication_variant');
        $this->addSql('DROP INDEX idx_publication_subject');
        $this->addSql('DROP INDEX IDX_AF3C677923EDC87');
        $this->addSql('ALTER TABLE publication DROP CONSTRAINT FK_AF3C677923EDC87');
        $this->addSql('ALTER TABLE publication ADD title VARCHAR(100) DEFAULT NULL');
        $this->addSql('ALTER TABLE publication ADD caption TEXT DEFAULT NULL');
        $this->addSql('ALTER TABLE publication ADD hashtags VARCHAR(1000) DEFAULT NULL');
        $this->addSql('ALTER TABLE publication ADD board_id VARCHAR(64) DEFAULT NULL');
        $this->addSql('ALTER TABLE publication ADD board_name VARCHAR(180) DEFAULT NULL');
        $this->addSql("UPDATE publication SET caption = COALESCE(payload->>'caption', payload->>'description', ''), title = payload->>'title', board_id = payload->>'board_id', board_name = NULLIF(payload->>'board_name', '')");
        $this->addSql('ALTER TABLE publication ALTER caption SET NOT NULL');
        $this->addSql('UPDATE publication SET platform = UPPER(platform)');
        $this->addSql('ALTER TABLE publication ALTER platform TYPE VARCHAR(20)');
        $this->addSql('ALTER TABLE publication DROP variant');
        $this->addSql('ALTER TABLE publication DROP payload');
        $this->addSql('ALTER TABLE publication DROP content_hash');
        $this->addSql('ALTER TABLE publication DROP published_content_hash');
        $this->addSql('ALTER TABLE publication DROP checkpoints');
        $this->addSql('ALTER TABLE publication RENAME COLUMN subject_id TO project_id');
        $this->addSql('ALTER TABLE publication ADD CONSTRAINT fk_af3c6779166d1f9c FOREIGN KEY (project_id) REFERENCES project (id) ON DELETE CASCADE NOT DEFERRABLE');
        $this->addSql('CREATE INDEX idx_af3c6779166d1f9c ON publication (project_id)');
        $this->addSql('CREATE INDEX idx_publication_project ON publication (project_id, platform)');
    }

    /**
     * Moves the key and domain of a stored TranslatableText to the bundle domain (recursively for nested texts).
     *
     * @param array<mixed> $text
     *
     * @return array<mixed>
     */
    private static function remapText(array $text): array
    {
        $id = \is_string($text['id'] ?? null) ? $text['id'] : '';
        if ('errors' === ($text['domain'] ?? null)) {
            [$text['id'], $text['domain']] = match (true) {
                str_starts_with($id, 'publication.instagram.') => ['content.'.substr($id, 22), 'instagram'],
                str_starts_with($id, 'publication.pinterest.') => ['content.'.substr($id, 22), 'pinterest'],
                str_starts_with($id, 'social.instagram.') => ['api.'.substr($id, 17), 'instagram'],
                str_starts_with($id, 'social.pinterest.') => ['api.'.substr($id, 17), 'pinterest'],
                str_starts_with($id, 'social.api.') => ['api.'.substr($id, 11), 'social'],
                'social.token_expired' === $id => ['account.token_expired', 'social'],
                'social.token_refresh_failed' === $id => ['account.token_refresh_failed', 'social'],
                'publication.project_not_publishable' === $id => ['publication.subject_not_publishable', 'social'],
                str_starts_with($id, 'publication.') => [$id, 'social'],
                default => [$id, 'errors'], // old ready-made text — shown as is
            };
        }

        foreach (\is_array($text['parameters'] ?? null) ? $text['parameters'] : [] as $name => $value) {
            if (\is_array($value)) {
                $text['parameters'][$name] = self::remapText($value);
            }
        }

        return $text;
    }

    private static function decode(mixed $json): mixed
    {
        return \is_string($json) ? json_decode($json, true, 64, \JSON_THROW_ON_ERROR) : $json;
    }

    private static function json(mixed $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES | \JSON_PRESERVE_ZERO_FRACTION);
    }
}
