<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/** Monthly calendar reminder: when the owner last received one, and whether he stopped them. */
final class Version20261226140000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Rappel mensuel du calendrier : dernier envoi et arrêt (user)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD calendar_reminded_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD calendar_reminders_stopped_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP calendar_reminded_at');
        $this->addSql('ALTER TABLE "user" DROP calendar_reminders_stopped_at');
    }
}
