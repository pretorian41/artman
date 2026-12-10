<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Publication and account errors are stored as a translation key + parameters (TranslatableText),
 * so the admin panel shows them in the administrator's language.
 *
 * Existing texts become keys without translations — the translator returns them as is.
 */
final class Version20261128100000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Social network errors: TEXT → JSON (translation key + parameters)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE publication RENAME COLUMN error_message TO error');
        $this->addSql(<<<'SQL'
            ALTER TABLE publication ALTER COLUMN error TYPE JSON USING CASE
                WHEN error IS NULL THEN NULL
                ELSE json_build_object('id', error, 'parameters', json_build_object(), 'domain', 'errors')
            END
            SQL);
        $this->addSql(<<<'SQL'
            ALTER TABLE social_account ALTER COLUMN last_error TYPE JSON USING CASE
                WHEN last_error IS NULL THEN NULL
                ELSE json_build_object('id', last_error, 'parameters', json_build_object(), 'domain', 'errors')
            END
            SQL);
    }

    public function down(Schema $schema): void
    {
        // Parameters are lost: only the key (or the old text) remains.
        $this->addSql("ALTER TABLE publication ALTER COLUMN error TYPE TEXT USING error->>'id'");
        $this->addSql('ALTER TABLE publication RENAME COLUMN error TO error_message');
        $this->addSql("ALTER TABLE social_account ALTER COLUMN last_error TYPE TEXT USING last_error->>'id'");
    }
}
