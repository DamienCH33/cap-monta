<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\I18n\Locales;
use App\Message\TellSearchEngines;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * IndexNow (indexnow.org): one call tells Bing, and the engines that share with it, which pages to
 * read again. Google does not take part: it reads the sitemap.
 *
 * Never fails: a page that could not be announced is found later through the sitemap, and is not
 * worth a message waiting in the "failed" queue. Short outages are retried by the HTTP client.
 */
#[AsMessageHandler]
final readonly class TellSearchEnginesHandler
{
    /**
     * Not a secret: it proves the site is ours because the same text is served at /<key>.txt
     * (web/public). Changing it means renaming that file too.
     */
    public const string KEY = 'd9ffe30ed10138a97868716d5f05dacd';
    private const string ENDPOINT = 'https://api.indexnow.org/indexnow';

    public function __construct(
        #[Target('indexnow.client')] private HttpClientInterface $http,
        #[Autowire('%app.front_url%')] private string $frontUrl,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(TellSearchEngines $message): void
    {
        $site = rtrim($this->frontUrl, '/');

        // On a developer's machine (http://localhost) there is nothing public to announce.
        if (!str_starts_with($site, 'https://')) {
            return;
        }

        $urls = [];
        foreach ($message->paths as $path) {
            foreach (Locales::ALL as $locale) {
                $urls[] = $site.Locales::pathPrefix($locale).$path;
            }
        }

        try {
            $status = $this->http->request('POST', self::ENDPOINT, ['json' => [
                'host' => parse_url($site, \PHP_URL_HOST),
                'key' => self::KEY,
                'keyLocation' => $site.'/'.self::KEY.'.txt',
                'urlList' => $urls,
            ]])->getStatusCode();
        } catch (ExceptionInterface $e) {
            $this->logger->warning('IndexNow unreachable: {message}', ['message' => $e->getMessage(), 'paths' => $message->paths]);

            return;
        }

        // 200: taken; 202: taken, the key file is still to be checked.
        if (\in_array($status, [200, 202], true)) {
            $this->logger->info('IndexNow told about {count} pages ({status})', ['count' => \count($urls), 'status' => $status]);
        } else {
            // Too many calls or broken on their side: it will pass. Anything else is ours to fix.
            $this->logger->log(
                429 === $status || $status >= 500 ? 'warning' : 'error',
                'IndexNow refused the pages ({status})',
                ['status' => $status, 'paths' => $message->paths],
            );
        }
    }
}
