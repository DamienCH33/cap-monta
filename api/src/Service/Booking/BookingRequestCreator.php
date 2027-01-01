<?php

declare(strict_types=1);

namespace App\Service\Booking;

use App\Entity\Accommodation;
use App\Entity\BookingRequest;
use App\I18n\Translator;
use App\Message\ExpireBookingRequest;
use App\Message\FinalHourReminderOfBookingRequest;
use App\Message\LastReminderOfBookingRequest;
use App\Message\RemindOwnerOfBookingRequest;
use App\Repository\BookingRequestRepository;
use App\Service\Moderation\ModerationMailer;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\DelayStamp;

/**
 * Creates a booking request: an intent, not a reservation.
 *
 * The availability check here is advisory. Dates may be taken between this
 * request and the owner's answer; the PostgreSQL exclusion constraint settles
 * it for good when the request is accepted.
 */
final class BookingRequestCreator
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly QuoteCalculator $quotes,
        private readonly MessageBusInterface $bus,
        private readonly BookingMailer $mailer,
        private readonly BookingRequestRepository $requests,
        private readonly Translator $translator,
        private readonly ModerationMailer $editor,
    ) {
    }

    /**
     * @throws BookingRefusedException
     * @throws DuplicateBookingRequestException
     */
    public function create(Accommodation $accommodation, NewBookingRequest $input): BookingRequest
    {
        if ($this->requests->hasPendingDuplicate($accommodation, $input->guestEmail, $input->arrival, $input->departure)) {
            throw new DuplicateBookingRequestException();
        }

        $quote = $this->quotes->assert(
            $accommodation,
            $input->arrival,
            $input->departure,
            $input->guests(),
            $input->pets,
        );

        $request = new BookingRequest(
            $accommodation,
            $input->arrival,
            $input->departure,
            $input->adults,
            $input->guestName,
            $input->guestEmail,
        );

        $request
            ->setChildren($input->children)
            ->setInfants($input->infants)
            ->setPets($input->pets)
            ->setGuestPhone($input->guestPhone)
            ->setGuestLocale($this->translator->locale())
            ->setMessage($input->message)
            ->setEstimatedPrice($quote->total)
            ->markOutsideRules($quote->outsideRules);

        $this->entityManager->persist($request);
        $this->entityManager->flush();

        // Delivered later: reminders to the owner at 24 and 48 hours, then six hours and one hour
        // before the deadline, then the expiry. Each does nothing if he has answered.
        $id = $request->getId()->toRfc4122();
        foreach ($request->remindersAt() as $at) {
            $this->bus->dispatch(new RemindOwnerOfBookingRequest($id), [DelayStamp::delayUntil($at)]);
        }
        $this->bus->dispatch(new LastReminderOfBookingRequest($id), [DelayStamp::delayUntil($request->lastReminderAt())]);
        if (null !== $finalHour = $request->finalHourReminderAt()) {
            $this->bus->dispatch(new FinalHourReminderOfBookingRequest($id), [DelayStamp::delayUntil($finalHour)]);
        }
        $this->bus->dispatch(new ExpireBookingRequest($id), [DelayStamp::delayUntil($request->getExpiresAt())]);
        $this->mailer->received($request);
        $this->editor->bookingReceived($request);

        return $request;
    }
}
