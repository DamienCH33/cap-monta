<?php

declare(strict_types=1);

namespace App\Tests\Api;

use App\Security\FieldCipher;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class HealthApiTest extends WebTestCase
{
    public function testAnonymousCallersOnlyGetTheOverallState(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(['status'], array_keys($body));
    }

    public function testTheTokenGivesTheStateOfEachComponent(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/health', server: ['HTTP_X_HEALTH_TOKEN' => 'secret-de-test']);

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Cache-Control', 'no-store, private');

        $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertContains($body['status'], ['ok', 'degraded']);
        self::assertSame('ok', $body['checks']['database']);
        self::assertSame(['database', 'cache', 'worker', 'assistant', 'encryption'], array_keys($body['checks']));
    }

    /** Railway then keeps the previous version online. */
    public function testWithoutTheEncryptionKeyTheNewVersionIsRefused(): void
    {
        $client = static::createClient();
        static::getContainer()->set(FieldCipher::class, new FieldCipher(''));
        $client->request('GET', '/api/health', server: ['HTTP_X_HEALTH_TOKEN' => 'secret-de-test']);

        self::assertResponseStatusCodeSame(503);
        self::assertStringContainsString('"encryption":"down"', (string) $client->getResponse()->getContent());
    }

    /** Messenger stores UTC dates: a reminder planned in half an hour is not late. */
    #[TestWith(['+30 minutes', 'ok'])]
    #[TestWith(['-5 minutes', 'ok'])]
    #[TestWith(['-20 minutes', 'late'])]
    public function testTheWorkerIsLateOnlyOnceAMessageHasWaitedTooLong(string $due, string $expected): void
    {
        $client = static::createClient();
        $connection = static::getContainer()->get(Connection::class);
        $connection->executeStatement('DELETE FROM messenger_messages');
        $connection->insert('messenger_messages', [
            'body' => '',
            'headers' => '[]',
            'queue_name' => 'default',
            'created_at' => new \DateTimeImmutable('-1 day', new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
            'available_at' => new \DateTimeImmutable($due, new \DateTimeZone('UTC'))->format('Y-m-d H:i:s'),
        ]);

        try {
            $client->request('GET', '/api/health', server: ['HTTP_X_HEALTH_TOKEN' => 'secret-de-test']);
            $body = json_decode((string) $client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);
        } finally {
            $connection->executeStatement('DELETE FROM messenger_messages');
        }

        self::assertIsArray($body);
        self::assertSame($expected, $body['checks']['worker']);
    }
}
