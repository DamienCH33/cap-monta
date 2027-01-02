<?php

declare(strict_types=1);

namespace App\Service\ListingImport;

use App\Enum\ListingImportFailure;
use Psr\Log\LoggerInterface;
use Symfony\AI\Platform\Exception\AuthenticationException;
use Symfony\AI\Platform\Exception\BadRequestException;
use Symfony\AI\Platform\Exception\ExceedContextSizeException;
use Symfony\AI\Platform\Exception\ExceptionInterface as PlatformException;
use Symfony\AI\Platform\Exception\MissingModelSupportException;
use Symfony\AI\Platform\Exception\ModelNotFoundException;
use Symfony\AI\Platform\Exception\RateLimitExceededException;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\PlatformInterface;
use Symfony\AI\Platform\Result\DeferredResult;
use Symfony\AI\Platform\TokenUsage\TokenUsageInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * Turns a pasted listing into a pre-filled form. One call to the model, then the PHP applies
 * every rule it can check for sure (ADR 025):
 *
 * - the answer goes through ListingExtraction::fromArray(): shape, dates, closed lists;
 * - ExtractionReview proofreads it: dates of month labels, units and equipment not written in
 *   the text, duplicates;
 * - the questions come from the PHP only (ExtractionRules): overlapping periods, prices without
 *   dates or unit, no rate at all. The model's own questions were mostly noise (23/09);
 * - contact details in the text are found by ContactDetector, not by the model, and masked
 *   before the text leaves the server.
 *
 * Nothing is saved here: the owner reviews the result first.
 */
final readonly class ListingImporter
{
    /**
     * The best of the free models compared on 14 real listings never seen before (ADR 041): 40
     * rates out of 43, no invented price, the same answer on three runs.
     */
    public const string DEFAULT_MODEL = '@cf/google/gemma-4-26b-a4b-it';
    /** The longest answer of the evaluation took 1 500 tokens. Beyond, the model is rambling. */
    private const int MAX_ANSWER_TOKENS = 4000;
    private const int MAX_TEXT_LENGTH = 12000;

    public function __construct(
        #[Autowire(service: 'ai.platform.generic.cloudflare')]
        private PlatformInterface $platform,
        private ContactDetector $contacts,
        private LoggerInterface $logger,
        #[Autowire('%kernel.project_dir%/config/prompts/listing-import.md')]
        private string $promptFile,
    ) {
    }

    /**
     * @param \DateTimeImmutable $publishedAt a month written without a year belongs to this date's year
     * @param list<string>       $districts   known district names, the only ones the model may pick
     */
    public function import(string $text, \DateTimeImmutable $publishedAt, array $districts, ?string $model = null): ListingImportResult
    {
        if (null === $model || '' === $model) {
            $model = self::DEFAULT_MODEL;
        }
        $text = mb_substr(trim($text), 0, self::MAX_TEXT_LENGTH);
        $contacts = $this->contacts->find($text);
        $started = hrtime(true);
        $raw = null;
        $usage = null;
        $answer = null;

        try {
            $answer = $this->platform->invoke($model, $this->messages($this->contacts->mask($text), $publishedAt, $districts), [
                'response_format' => ListingImportSchema::responseFormat($districts),
                // The same text must give the same reading: measured, and fair to the owner who
                // pastes his listing twice (24/09: runs differed from one try to the next).
                'temperature' => 0.0,
                'seed' => 7,
                'max_tokens' => self::MAX_ANSWER_TOKENS,
                // Thinking first made the answers 30 times slower and unreadable.
                'chat_template_kwargs' => ['enable_thinking' => false],
            ]);
            $result = $answer->getResult();

            $raw = $result->getContent();
            $usage = $result->getMetadata()->get('token_usage');
            [$data, $dropped] = ExtractionReview::dropInvalid(ExtractionReview::repairDates($this->decode($raw), $publishedAt));
            $read = ListingExtraction::fromArray($data);
            $read = $read->withListing($read->listing?->keepingOnlyDistricts($districts));
            $extraction = ExtractionReview::apply($read, $text, $publishedAt);
            // Never in silence: a home already let would look free.
            if (\count($extraction->unavailable) < \count($read->unavailable)) {
                $dropped = array_values(array_unique([...$dropped, ExtractionReview::UNREAD['dates']]));
            }
            if ([] !== $dropped) {
                $this->logger->warning('Import d\'annonce : lignes écartées ({dropped})', ['dropped' => implode(', ', $dropped), 'model' => $model]);
            }
        } catch (PlatformException|HttpException|InvalidExtractionException|\JsonException $e) {
            [$status, $details] = $this->refusal($answer);
            $failure = self::classify($e, $status);
            $this->logger->log(
                ListingImportFailure::Configuration === $failure ? 'error' : 'warning',
                'Import d\'annonce en échec ({failure}) : {message}',
                ['failure' => $failure->value, 'message' => $details ?? $e->getMessage(), 'model' => $model],
            );

            return new ListingImportResult(
                $model, null, $contacts, $this->elapsed($started),
                $usage instanceof TokenUsageInterface ? $usage->getPromptTokens() : null,
                $usage instanceof TokenUsageInterface ? $usage->getCompletionTokens() : null,
                $details ?? $e->getMessage(), $raw, $failure,
                $e instanceof RateLimitExceededException ? $e->getRetryAfter() : null,
            );
        }

        return new ListingImportResult(
            $model,
            $extraction->withQuestions([
                ...ExtractionRules::questions($extraction, $publishedAt),
                ...array_map(static fn (string $label): string => \sprintf('« %s » n\'a pas pu être lu : vérifiez cette partie de votre annonce.', $label), $dropped),
            ]),
            $contacts,
            $this->elapsed($started),
            $usage instanceof TokenUsageInterface ? $usage->getPromptTokens() : null,
            $usage instanceof TokenUsageInterface ? $usage->getCompletionTokens() : null,
            rawOutput: $raw,
        );
    }

    /**
     * What a failure means for the next attempt (see ListingImportFailure).
     *
     * @param int|null $status the HTTP status of the refusal: the generic bridge only names 400,
     *                         401, 429 and 5xx, the others come back as "no choices"
     */
    public static function classify(\Throwable $e, ?int $status = null): ListingImportFailure
    {
        return match (true) {
            // Model not in the free plan, unknown account, model withdrawn by Cloudflare.
            \in_array($status, [403, 404, 405, 410], true) => ListingImportFailure::Configuration,
            $e instanceof RateLimitExceededException => ListingImportFailure::ProviderLimit,
            $e instanceof AuthenticationException,
            $e instanceof ModelNotFoundException,
            $e instanceof MissingModelSupportException => ListingImportFailure::Configuration,
            // A 400 comes from this text, not from the settings: pausing the assistant for
            // everyone would let one pasted text switch it off (audit of 25/09).
            $e instanceof BadRequestException,
            $e instanceof InvalidExtractionException,
            $e instanceof \JsonException,
            $e instanceof ExceedContextSizeException => ListingImportFailure::Unreadable,
            default => ListingImportFailure::Unavailable,
        };
    }

    /**
     * The status and the reason given by Cloudflare ({"errors": [{"code", "message"}]}), which the
     * bridge does not read: without them, a withdrawn model would only say "Bad Request".
     *
     * @return array{int|null, string|null}
     */
    private function refusal(?DeferredResult $answer): array
    {
        $response = $answer?->getRawResult()->getObject();
        if (!$response instanceof ResponseInterface) {
            return [null, null];
        }

        $status = null;

        try {
            $status = $response->getStatusCode();
            if ($status < 400) {
                return [$status, null];
            }
            $error = $response->toArray(false)['errors'][0] ?? null;
        } catch (HttpException) {
            return [$status, null];
        }

        return [$status, \is_array($error) && \is_string($error['message'] ?? null)
            ? \sprintf('HTTP %d : %s', $status, mb_substr($error['message'], 0, 300))
            : null];
    }

    /**
     * @param list<string> $districts
     */
    private function messages(string $text, \DateTimeImmutable $publishedAt, array $districts): MessageBag
    {
        $prompt = file_get_contents($this->promptFile);

        if (false === $prompt) {
            throw new \RuntimeException('Consigne introuvable : '.$this->promptFile);
        }

        return new MessageBag(
            Message::forSystem($prompt),
            Message::ofUser(\sprintf(
                "Date de publication de l'annonce : %s\nQuartiers connus : %s\n\nAnnonce :\n<<<\n%s\n>>>",
                $publishedAt->format('Y-m-d'),
                [] === $districts ? 'aucun' : implode(', ', $districts),
                $text,
            )),
        );
    }

    /**
     * Structured output comes back decoded, or as JSON text depending on the platform.
     *
     * @return array<mixed>
     *
     * @throws \JsonException|InvalidExtractionException
     */
    private function decode(mixed $raw): array
    {
        if (\is_string($raw)) {
            $raw = json_decode($raw, true, flags: \JSON_THROW_ON_ERROR);
        }

        if (!\is_array($raw)) {
            throw new InvalidExtractionException('Réponse du modèle illisible.');
        }

        return $raw;
    }

    private function elapsed(int|float $started): int
    {
        return (int) round((hrtime(true) - $started) / 1e6);
    }
}
