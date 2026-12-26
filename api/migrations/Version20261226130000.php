<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Proof that an owner accepted the terms of use (when, which version), his separate choice for
 * his photos on social networks (null: not allowed), and the last version he was told about by
 * email. Existing accounts have accepted nothing yet: they are asked in their space.
 */
final class Version20261226130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Acceptation des CGU et accord photos des propriétaires (user)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD terms_accepted_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD terms_version VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD terms_notice_version VARCHAR(10) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD social_photos_allowed_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP terms_accepted_at');
        $this->addSql('ALTER TABLE "user" DROP terms_version');
        $this->addSql('ALTER TABLE "user" DROP terms_notice_version');
        $this->addSql('ALTER TABLE "user" DROP social_photos_allowed_at');
    }
}
