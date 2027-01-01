<?php

declare(strict_types=1);

namespace App\Message;

/** Delivered one hour before a request expires: the very last reminder, to the owner only. */
final readonly class FinalHourReminderOfBookingRequest
{
    public function __construct(
        public string $bookingRequestId,
    ) {
    }
}
