<?php

declare(strict_types=1);

namespace App\Message;

/**
 * Delivered six hours before a request expires: last reminder to the owner, and a word to
 * the editor, who can still write to him. A class of its own, so that the reminders already
 * waiting in the queue keep their meaning.
 */
final readonly class LastReminderOfBookingRequest
{
    public function __construct(
        public string $bookingRequestId,
    ) {
    }
}
