<?php

declare(strict_types=1);

namespace App\MessageHandler;

use App\Message\LastReminderOfBookingRequest;
use App\Repository\BookingRequestRepository;
use App\Service\Booking\BookingMailer;
use App\Service\Moderation\ModerationMailer;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Uid\Uuid;

/**
 * Already answered, cancelled or expired: no email. Nothing is written, so a message
 * delivered twice sends at most a second reminder, never a wrong state.
 */
#[AsMessageHandler]
final readonly class LastReminderOfBookingRequestHandler
{
    public function __construct(
        private BookingRequestRepository $requests,
        private BookingMailer $mailer,
        private ModerationMailer $editor,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(LastReminderOfBookingRequest $message): void
    {
        if (!Uuid::isValid($message->bookingRequestId)) {
            return;
        }

        $request = $this->requests->find(Uuid::fromString($message->bookingRequestId));

        if (null !== $request && $request->isPending() && $request->getExpiresAt() > $this->clock->now()) {
            $this->mailer->lastReminder($request);
            $this->editor->bookingStillUnanswered($request);
        }
    }
}
