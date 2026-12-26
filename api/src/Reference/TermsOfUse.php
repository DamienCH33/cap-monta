<?php

declare(strict_types=1);

namespace App\Reference;

/**
 * The version of the terms of use an owner accepts (web: pages/terms/terms.html, whose date
 * must be this one). Changing it asks every owner to accept again, and app:terms:notify to
 * tell them by email (article 11): only for a substantial change.
 */
final class TermsOfUse
{
    public const string VERSION = '2026-12-26';
}
