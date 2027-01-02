<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service\ListingImport;

use App\Enum\ListingImportFailure;
use App\Service\ListingImport\ContactDetector;
use App\Service\ListingImport\ListingImporter;
use App\Service\ListingImport\ListingImportResult;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\AI\Platform\Bridge\Generic\Factory;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Goes through the real generic bridge with a fake HTTP answer: checks what is sent to
 * Cloudflare and that the answer, token counts included, comes back. Breaks if an upgrade of
 * symfony/ai changes either. The refusals are the ones Cloudflare really sends (02/01/2027).
 */
final class ListingImporterCloudflareTest extends TestCase
{
    public function testTheRequestAndTheAnswerOfTheChatCompletionsApi(): void
    {
        $sent = [];
        $answer = [
            'periods' => [['label' => 'septembre', 'start' => '2026-09-01', 'end' => '2026-10-01', 'prices' => [['amount' => 450, 'unit' => 'week']], 'minimumNights' => null, 'saturdayArrival' => false]],
            'unavailable' => [],
            'questions' => [],
            'listing' => ['type' => 'bungalow', 'capacity' => null, 'bedrooms' => 3, 'surface' => null, 'district' => null, 'amenities' => ['chauffage'], 'petsPolicy' => null, 'otherFeatures' => ['véranda']],
        ];

        $result = $this->import(static function (string $method, string $url, array $options) use (&$sent, $answer): MockResponse {
            $sent = ['url' => $url, 'headers' => $options['headers'], 'body' => json_decode((string) $options['body'], true, flags: \JSON_THROW_ON_ERROR)];

            return self::json(200, [
                'id' => 'id-1',
                'object' => 'chat.completion',
                'model' => ListingImporter::DEFAULT_MODEL,
                'choices' => [[
                    'index' => 0,
                    'message' => ['role' => 'assistant', 'content' => json_encode($answer), 'refusal' => null, 'reasoning' => null],
                    'finish_reason' => 'stop',
                ]],
                'usage' => ['prompt_tokens' => 2100, 'completion_tokens' => 310, 'total_tokens' => 2410, 'neurons' => 27.5],
            ]);
        });

        self::assertSame('https://api.cloudflare.com/client/v4/accounts/compte/ai/v1/chat/completions', $sent['url']);
        self::assertContains('Authorization: Bearer cle-de-test', $sent['headers']);
        self::assertSame(ListingImporter::DEFAULT_MODEL, $sent['body']['model']);
        self::assertSame(['enable_thinking' => false], $sent['body']['chat_template_kwargs']);
        self::assertSame(7, $sent['body']['seed']);
        self::assertSame(['system', 'user'], array_column($sent['body']['messages'], 'role'));
        self::assertSame('json_schema', $sent['body']['response_format']['type']);
        self::assertTrue($sent['body']['response_format']['json_schema']['strict']);
        self::assertSame(['Médoc', null], $sent['body']['response_format']['json_schema']['schema']['properties']['listing']['properties']['district']['enum']);

        self::assertTrue($result->succeeded(), (string) $result->error);
        self::assertSame(2100, $result->inputTokens);
        self::assertSame(310, $result->outputTokens);
        self::assertSame($answer['periods'], $result->extraction?->toArray()['periods']);
    }

    #[DataProvider('refusals')]
    public function testEachRefusalHasItsOwnFollowUpAndKeepsItsReason(int $status, string $reason, ListingImportFailure $expected): void
    {
        $result = $this->import(static fn (): MockResponse => self::json($status, [
            'errors' => [['message' => $reason, 'code' => 5000]], 'success' => false, 'result' => [], 'messages' => [],
        ]));

        self::assertFalse($result->succeeded());
        self::assertSame($expected, $result->failure);
        self::assertSame(\sprintf('HTTP %d : %s', $status, $reason), $result->error);
    }

    /**
     * @return iterable<string, array{int, string, ListingImportFailure}>
     */
    public static function refusals(): iterable
    {
        yield 'this text is refused' => [400, 'Invalid data', ListingImportFailure::Unreadable];
        yield 'wrong key' => [401, 'Authentication error', ListingImportFailure::Configuration];
        yield 'model of the paid plan' => [403, 'This model requires a Workers Paid plan.', ListingImportFailure::Configuration];
        yield 'wrong account' => [404, 'Could not route to /client/v4/accounts/compte', ListingImportFailure::Configuration];
        yield 'model withdrawn' => [410, 'AiError: Model has been deprecated', ListingImportFailure::Configuration];
        yield 'timeout on their side' => [408, 'Request timeout', ListingImportFailure::Unavailable];
        yield 'free quota of the day used up' => [429, 'You have used up your daily free allocation of 10,000 neurons.', ListingImportFailure::ProviderLimit];
        yield 'server error' => [500, 'Internal server error', ListingImportFailure::Unavailable];
    }

    public function testAnUnreadableErrorPageIsStillAFailure(): void
    {
        $result = $this->import(static fn (): MockResponse => new MockResponse('<html>Bad gateway</html>', ['http_code' => 502]));

        self::assertSame(ListingImportFailure::Unavailable, $result->failure);
        self::assertNotNull($result->error);
    }

    public function testNoAnswerAtAll(): void
    {
        $result = $this->import(static fn (): MockResponse => new MockResponse('', ['error' => 'Connection timed out']));

        self::assertSame(ListingImportFailure::Unavailable, $result->failure);
    }

    private function import(\Closure $http): ListingImportResult
    {
        $importer = new ListingImporter(
            // The same settings as config/packages/ai.yaml.
            Factory::createPlatform('https://api.cloudflare.com/client/v4/accounts/compte/ai', 'cle-de-test', new MockHttpClient($http), supportsEmbeddings: false),
            new ContactDetector(),
            new NullLogger(),
            __DIR__.'/../../../../config/prompts/listing-import.md',
        );

        return $importer->import('Bungalow 3 chambres, septembre 450 € la semaine.', new \DateTimeImmutable('2026-09-05'), ['Médoc']);
    }

    /**
     * @param array<string, mixed> $body
     */
    private static function json(int $status, array $body): MockResponse
    {
        return new MockResponse((string) json_encode($body), ['http_code' => $status, 'response_headers' => ['content-type' => 'application/json']]);
    }
}
