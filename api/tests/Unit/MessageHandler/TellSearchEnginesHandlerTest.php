<?php

declare(strict_types=1);

namespace App\Tests\Unit\MessageHandler;

use App\Message\TellSearchEngines;
use App\MessageHandler\TellSearchEnginesHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class TellSearchEnginesHandlerTest extends TestCase
{
    private const string KEY_FILE = __DIR__.'/../../../../web/public/'.TellSearchEnginesHandler::KEY.'.txt';

    public function testThePageIsAnnouncedInTheFourLanguages(): void
    {
        $response = new MockResponse('', ['http_code' => 202]);

        self::assertSame([], $this->announce($response));

        self::assertSame('POST', $response->getRequestMethod());
        self::assertSame('https://api.indexnow.org/indexnow', $response->getRequestUrl());
        self::assertSame([
            'host' => 'www.capmonta.fr',
            'key' => TellSearchEnginesHandler::KEY,
            'keyLocation' => 'https://www.capmonta.fr/'.TellSearchEnginesHandler::KEY.'.txt',
            'urlList' => [
                'https://www.capmonta.fr/logement/mobil-home-pins',
                'https://www.capmonta.fr/en/logement/mobil-home-pins',
                'https://www.capmonta.fr/nl/logement/mobil-home-pins',
                'https://www.capmonta.fr/de/logement/mobil-home-pins',
            ],
        ], json_decode($response->getRequestOptions()['body'], true, flags: \JSON_THROW_ON_ERROR));
    }

    /**
     * @return iterable<string, array{MockResponse, string}>
     */
    public static function failures(): iterable
    {
        yield 'key refused: ours to fix' => [new MockResponse('', ['http_code' => 403]), 'error'];
        yield 'too many calls' => [new MockResponse('', ['http_code' => 429]), 'warning'];
        yield 'broken on their side' => [new MockResponse('', ['http_code' => 503]), 'warning'];
        yield 'unreachable' => [new MockResponse('', ['error' => 'Connection timed out']), 'warning'];
    }

    #[DataProvider('failures')]
    public function testAFailureIsLoggedAndNeverStopsTheWorker(MockResponse $response, string $level): void
    {
        self::assertSame([$level], $this->announce($response));
    }

    public function testNothingLeavesADevelopersMachine(): void
    {
        $http = new MockHttpClient(static fn () => self::fail('No call expected.'));

        (new TellSearchEnginesHandler($http, 'http://localhost:4201', $this->logger()))(new TellSearchEngines(['/logement/essai']));

        self::assertSame(0, $http->getRequestsCount());
    }

    /** The engines read this file to check that the site is ours. */
    public function testTheSiteServesTheKey(): void
    {
        if (!is_dir(\dirname(self::KEY_FILE))) {
            self::markTestSkipped('Front absent (API seule).');
        }

        self::assertStringEqualsFile(self::KEY_FILE, TellSearchEnginesHandler::KEY);
    }

    /**
     * @return list<string> the levels logged, without "info"
     */
    private function announce(MockResponse $response): array
    {
        $logger = $this->logger();
        (new TellSearchEnginesHandler(new MockHttpClient($response), 'https://www.capmonta.fr/', $logger))(new TellSearchEngines(['/logement/mobil-home-pins']));

        return $logger->levels;
    }

    /**
     * @return AbstractLogger&object{levels: list<string>}
     */
    private function logger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var list<string> */
            public array $levels = [];

            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                if ('info' !== $level) {
                    $this->levels[] = (string) $level;
                }
            }
        };
    }
}
