<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\FinalHourReminderOfBookingRequest;
use App\Repository\BookingRequestRepository;
use App\Service\Booking\BookingMailer;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

/** Like the reminders before it: nothing leaves once the request is answered, cancelled or expired. */
#[AsMessageHandler]
final readonly class FinalHourReminderOfBookingRequestHandler
{
    public function __construct(
        private BookingRequestRepository $requests,
        private BookingMailer $mailer,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(FinalHourReminderOfBookingRequest $message): void
    {
        if (!Uuid::isValid($message->bookingRequestId)) {
            return;
        }

        $request = $this->requests->find(Uuid::fromString($message->bookingRequestId));

        if (null !== $request && $request->isPending() && $request->getExpiresAt() > $this->clock->now()) {
            $this->mailer->finalHourReminder($request);
        }
    }
}
