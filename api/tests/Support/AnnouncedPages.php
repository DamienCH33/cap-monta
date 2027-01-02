<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Message\TellSearchEngines;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;

/** The pages the last request (or command) asked to announce to the search engines. */
trait AnnouncedPages
{
    /**
     * @return list<string>
     */
    private static function announcedPages(): array
    {
        $transport = self::getContainer()->get('messenger.transport.async');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $news = array_filter(
            array_map(static fn (Envelope $envelope): object => $envelope->getMessage(), $transport->getSent()),
            static fn (object $message): bool => $message instanceof TellSearchEngines,
        );

        return array_merge(...array_map(static fn (TellSearchEngines $message): array => $message->paths, array_values($news)));
    }
}
