<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Referral between owners: each one's code, who invited him, when that was rewarded, and until
 * when his listing is put forward on the home page.
 */
final class Version20261226230000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return "Parrainage entre propriétaires et mise en avant sur l'accueil (user)";
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" ADD referral_code VARCHAR(12) DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD referred_by_id UUID DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD referral_rewarded_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('ALTER TABLE "user" ADD featured_until TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->addSql('CREATE UNIQUE INDEX UNIQ_8D93D6496447454A ON "user" (referral_code)');
        $this->addSql('CREATE INDEX IDX_8D93D649758C8114 ON "user" (referred_by_id)');
        $this->addSql('ALTER TABLE "user" ADD CONSTRAINT FK_8D93D649758C8114 FOREIGN KEY (referred_by_id) REFERENCES "user" (id) ON DELETE SET NULL NOT DEFERRABLE');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE "user" DROP CONSTRAINT FK_8D93D649758C8114');
        $this->addSql('DROP INDEX UNIQ_8D93D6496447454A');
        $this->addSql('DROP INDEX IDX_8D93D649758C8114');
        $this->addSql('ALTER TABLE "user" DROP referral_code');
        $this->addSql('ALTER TABLE "user" DROP referred_by_id');
        $this->addSql('ALTER TABLE "user" DROP referral_rewarded_at');
        $this->addSql('ALTER TABLE "user" DROP featured_until');
    }
}
