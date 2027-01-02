<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Public pages that just appeared, changed or went away, for Bing and the others (ADR 044).
 */
final readonly class TellSearchEngines
{
    /**
     * @param non-empty-list<string> $paths without the language prefix: "/logement/mobil-home-pins"
     */
    public function __construct(
        public array $paths,
    ) {
    }
}
