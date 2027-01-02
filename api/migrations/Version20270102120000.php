<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Room for encrypted phone numbers (longer than 30 characters). The values themselves are
 * encrypted by app:privacy:encrypt, once the new version is online: the previous one, still
 * running during this migration, could not read them.
 *
 * And a new status: a listing suspended by the editor, that its owner cannot put back online.
 */
final class Version20270102120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Téléphones en TEXT pour les chiffrer (user, booking_request), statut « suspended » (accommodation)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ALTER phone TYPE TEXT');
        $this->addSql('ALTER TABLE booking_request ALTER guest_phone TYPE TEXT');
        $this->addSql('ALTER TABLE accommodation DROP CONSTRAINT accommodation_status_valid');
        $this->addSql("ALTER TABLE accommodation ADD CONSTRAINT accommodation_status_valid CHECK (status IN ('draft', 'published', 'archived', 'suspended'))");
    }

    public function down(Schema $schema): void
    {
        $this->addSql("UPDATE accommodation SET status = 'archived' WHERE status = 'suspended'");
        $this->addSql('ALTER TABLE accommodation DROP CONSTRAINT accommodation_status_valid');
        $this->addSql("ALTER TABLE accommodation ADD CONSTRAINT accommodation_status_valid CHECK (status IN ('draft', 'published', 'archived'))");
        // Encrypted values do not fit in 30 characters: PostgreSQL then refuses instead of cutting.
        $this->addSql('ALTER TABLE "user" ALTER phone TYPE VARCHAR(30)');
        $this->addSql('ALTER TABLE booking_request ALTER guest_phone TYPE VARCHAR(30)');
    }
}
