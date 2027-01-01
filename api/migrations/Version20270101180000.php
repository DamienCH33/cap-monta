<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The name an owner gives his home ("Le petit nid des Pins"), optional.
 */
final class Version20270101180000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Nom du logement, facultatif (accommodation)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE accommodation ADD name VARCHAR(40) DEFAULT NULL');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('ALTER TABLE accommodation DROP name');
    }
}
