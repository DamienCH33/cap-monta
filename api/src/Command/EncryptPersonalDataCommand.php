<?php

declare(strict_types=1);

namespace App\Command;

use App\Doctrine\EncryptedTextType;
use App\Security\FieldCipher;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Encrypts what was written in clear before the encrypted columns existed. Runs every hour with
 * the other cleanups: one pass converts everything, the next ones find nothing to do. It also
 * picks up the rows written by the previous version while a deployment is switching.
 */
#[AsCommand(name: 'app:privacy:encrypt', description: 'Chiffre les téléphones et messages encore en clair dans la base')]
final readonly class EncryptPersonalDataCommand
{
    public function __construct(
        private EntityManagerInterface $em,
        private Connection $db,
        private FieldCipher $cipher,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $count = 0;

        foreach ($this->encryptedColumns() as [$table, $column]) {
            $rows = $this->db->fetchAllKeyValue(
                \sprintf("SELECT id, %2\$s FROM %1\$s WHERE %2\$s <> '' AND %2\$s NOT LIKE :done", $table, $column),
                ['done' => FieldCipher::PREFIX.'%'],
            );

            foreach ($rows as $id => $plain) {
                // « AND column = old »: a value changed by its owner in the meantime is not overwritten.
                $count += (int) $this->db->executeStatement(
                    \sprintf('UPDATE %1$s SET %2$s = :encrypted WHERE id = :id AND %2$s = :plain', $table, $column),
                    ['encrypted' => $this->cipher->encrypt((string) $plain), 'id' => $id, 'plain' => $plain],
                );
            }
        }

        $io->success(\sprintf('%d champ(s) chiffré(s).', $count));

        return 0;
    }

    /**
     * Read from the entities: a column encrypted later is converted without touching this class.
     *
     * @return iterable<array{string, string}> quoted table and column
     */
    private function encryptedColumns(): iterable
    {
        $platform = $this->db->getDatabasePlatform();
        $quotes = $this->em->getConfiguration()->getQuoteStrategy();

        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $entity) {
            foreach ($entity->getFieldNames() as $field) {
                if (EncryptedTextType::NAME === $entity->getTypeOfField($field)) {
                    yield [$quotes->getTableName($entity, $platform), $quotes->getColumnName($field, $entity, $platform)];
                }
            }
        }
    }
}
