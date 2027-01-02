<?php

declare(strict_types=1);

namespace App\Entity;

use App\Doctrine\EncryptedTextType;
use App\Enum\BookingRequestStatus;
use App\Repository\BookingRequestRepository;
use App\ValueObject\DateRange;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: BookingRequestRepository::class)]
#[ORM\Index(name: 'idx_booking_request_pending', columns: ['status', 'expires_at'])]
// « Retrouver mes demandes » cherche par email.
#[ORM\Index(name: 'idx_booking_request_guest_email', columns: ['guest_email'])]
// Deux envois simultanés du même formulaire passaient tous deux le contrôle fait en PHP
// (hasPendingDuplicate) : la base refuse le second.
#[ORM\UniqueConstraint(
    name: 'uniq_booking_request_pending',
    columns: ['accommodation_id', 'guest_email', 'start_date', 'end_date'],
    // Écrit comme PostgreSQL le relit, sinon Doctrine croit l'index différent à chaque diff.
    options: ['where' => "((status)::text = 'pending'::text)"],
)]
class BookingRequest
{
    /**
     * Delay left to the owner before the request expires by itself.
     */
    public const RESPONSE_DELAY = '+72 hours';

    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME, unique: true)]
    private Uuid $id;

    /**
     * Optimistic locking: two answers read at the same time (owner accepts while the guest
     * cancels, or the worker expires it) cannot both be written. The second gets a 409.
     */
    #[ORM\Version]
    #[ORM\Column(type: Types::INTEGER, options: ['default' => 1])]
    private int $version = 1;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Accommodation $accommodation;

    /** Langue de la page d'où la demande est partie : celle des emails envoyés au voyageur. */
    #[ORM\Column(length: 2, options: ['default' => 'fr'])]
    private string $guestLocale = 'fr';

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $startDate;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $endDate;

    #[ORM\Column(type: Types::SMALLINT)]
    private int $adults;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $infants = 0;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $pets = 0;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    private int $children = 0;

    #[ORM\Column(length: 255)]
    private string $guestName;

    #[ORM\Column(length: 255)]
    private string $guestEmail;

    #[ORM\Column(type: EncryptedTextType::NAME, nullable: true)]
    private ?string $guestPhone = null;

    #[ORM\Column(type: EncryptedTextType::NAME, nullable: true)]
    private ?string $message = null;

    #[ORM\Column(enumType: BookingRequestStatus::class)]
    private BookingRequestStatus $status = BookingRequestStatus::Pending;

    /**
     * Price in cents, frozen when the request is made. Null when the owner published no rate.
     */
    #[ORM\Column(nullable: true)]
    private ?int $estimatedPrice = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $expiresAt;

    /**
     * SHA-256 (hex) of the guest's private key to follow or cancel the request. The key itself
     * is random, unlike the id (a UUID v7 starts with a timestamp), and never stored: whoever
     * reads the database cannot open a request. Links sent by later emails: BookingTrackingLink.
     */
    #[ORM\Column(name: 'tracking_token', length: 64, unique: true)]
    private string $trackingTokenHash;

    /** The key in clear, known only to the instance that created it (not mapped). */
    private ?string $trackingToken = null;

    /** Price agreed on acceptance, in cents: the estimate, or the owner's when it was "à convenir". */
    #[ORM\Column(nullable: true)]
    private ?int $agreedPrice = null;

    /** What the owner wrote when answering, sent to the guest. */
    #[ORM\Column(type: EncryptedTextType::NAME, nullable: true)]
    private ?string $ownerMessage = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $respondedAt = null;

    /**
     * The stay ignores a preference of the owner (arrival day). Informative only: the owner
     * decides. A hard rule, like the minimum number of nights, refuses the request instead.
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $outsideRules = false;

    public function __construct(
        Accommodation $accommodation,
        \DateTimeImmutable $startDate,
        \DateTimeImmutable $endDate,
        int $adults,
        string $guestName,
        string $guestEmail,
    ) {
        $this->id = Uuid::v7();
        $this->createdAt = new \DateTimeImmutable();
        // 72 hours, but never past the eve of the arrival: a request for tomorrow cannot wait
        // until the day after tomorrow for its answer.
        $this->expiresAt = min($this->createdAt->modify(self::RESPONSE_DELAY), $startDate->setTime(0, 0));
        $this->accommodation = $accommodation;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
        $this->adults = $adults;
        $this->guestName = $guestName;
        // Une adresse n'a pas de casse : « Anna@… » et « anna@… » sont la même personne.
        $this->guestEmail = mb_strtolower(trim($guestEmail));
        $this->trackingToken = self::newTrackingToken();
        $this->trackingTokenHash = self::hashTrackingToken($this->trackingToken);
    }

    /** 48 hex characters: the format of every tracking link (/demande/{token}). */
    public static function newTrackingToken(): string
    {
        return bin2hex(random_bytes(24));
    }

    public static function hashTrackingToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getAccommodation(): Accommodation
    {
        return $this->accommodation;
    }

    public function getStartDate(): \DateTimeImmutable
    {
        return $this->startDate;
    }

    public function getEndDate(): \DateTimeImmutable
    {
        return $this->endDate;
    }

    public function getAdults(): int
    {
        return $this->adults;
    }

    public function getChildren(): int
    {
        return $this->children;
    }

    public function setChildren(int $children): static
    {
        $this->children = $children;

        return $this;
    }

    public function getInfants(): int
    {
        return $this->infants;
    }

    public function setInfants(int $infants): static
    {
        $this->infants = $infants;

        return $this;
    }

    public function getPets(): int
    {
        return $this->pets;
    }

    public function setPets(int $pets): static
    {
        $this->pets = $pets;

        return $this;
    }

    public function getGuests(): int
    {
        return $this->adults + $this->children;
    }

    public function getGuestName(): string
    {
        return $this->guestName;
    }

    public function getGuestEmail(): string
    {
        return $this->guestEmail;
    }

    public function getGuestPhone(): ?string
    {
        return $this->guestPhone;
    }

    public function setGuestPhone(?string $guestPhone): static
    {
        $this->guestPhone = $guestPhone;

        return $this;
    }

    public function getMessage(): ?string
    {
        return $this->message;
    }

    public function setMessage(?string $message): static
    {
        $this->message = $message;

        return $this;
    }

    public function getStatus(): BookingRequestStatus
    {
        return $this->status;
    }

    /**
     * Read by the workflow's marking store. The status only changes through the
     * "booking_request" state machine: see BookingDesk.
     */
    public function getMarking(): string
    {
        return $this->status->value;
    }

    /**
     * @param array<string, mixed> $context
     */
    public function setMarking(string $marking, array $context = []): void
    {
        $this->status = BookingRequestStatus::from($marking);
    }

    public function isPending(): bool
    {
        return BookingRequestStatus::Pending === $this->status;
    }

    public function isAccepted(): bool
    {
        return BookingRequestStatus::Accepted === $this->status;
    }

    /**
     * The tracking key in clear: only right after creation, null once read back from the
     * database. To put a link in a later email, issue a new one (BookingTrackingLinks).
     */
    public function getTrackingToken(): ?string
    {
        return $this->trackingToken;
    }

    public function getAgreedPrice(): ?int
    {
        return $this->agreedPrice;
    }

    /** What the guest will pay: agreed if answered, estimated otherwise; null when "à convenir". */
    public function price(): ?int
    {
        return $this->agreedPrice ?? $this->estimatedPrice;
    }

    public function getOwnerMessage(): ?string
    {
        return $this->ownerMessage;
    }

    public function getRespondedAt(): ?\DateTimeImmutable
    {
        return $this->respondedAt;
    }

    /** Records the owner's answer. The status itself is changed by the workflow. */
    public function recordAnswer(\DateTimeImmutable $at, ?string $message, ?int $agreedPrice = null): void
    {
        $this->respondedAt = $at;
        $this->ownerMessage = null === $message || '' === trim($message) ? null : trim($message);

        if (null !== $agreedPrice) {
            $this->agreedPrice = $agreedPrice;
        }
    }

    public function isOutsideRules(): bool
    {
        return $this->outsideRules;
    }

    public function markOutsideRules(bool $outside): static
    {
        $this->outsideRules = $outside;

        return $this;
    }

    /**
     * First reminders to the owner: 24 and 48 hours after the request. When the arrival is
     * close, those too near the last reminder are dropped: no two emails in the same hours.
     *
     * @return list<\DateTimeImmutable>
     */
    public function remindersAt(): array
    {
        $limit = $this->lastReminderAt()->modify('-6 hours');

        return array_values(array_filter(
            [$this->createdAt->modify('+24 hours'), $this->createdAt->modify('+48 hours')],
            static fn (\DateTimeImmutable $at): bool => $at <= $limit,
        ));
    }

    /** Six hours before the deadline, or halfway when less than twelve hours are left. */
    public function lastReminderAt(): \DateTimeImmutable
    {
        $half = intdiv($this->expiresAt->getTimestamp() - $this->createdAt->getTimestamp(), 2);

        return max($this->expiresAt->modify('-6 hours'), $this->createdAt->modify(sprintf('+%d seconds', max(0, $half))));
    }

    /** One hour before the deadline; null when the last reminder has just left (request for the next day). */
    public function finalHourReminderAt(): ?\DateTimeImmutable
    {
        $at = $this->expiresAt->modify('-1 hour');

        return $at >= $this->lastReminderAt()->modify('+2 hours') ? $at : null;
    }

    /** The stay has begun or is over: nothing can be accepted or cancelled any more. */
    public function hasStarted(\DateTimeImmutable $today): bool
    {
        return $this->startDate <= $today;
    }

    public function getEstimatedPrice(): ?int
    {
        return $this->estimatedPrice;
    }

    public function setEstimatedPrice(?int $estimatedPrice): static
    {
        $this->estimatedPrice = $estimatedPrice;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function range(): DateRange
    {
        return new DateRange($this->startDate, $this->endDate);
    }

    public function nights(): int
    {
        return $this->range()->nights();
    }

    public function getGuestLocale(): string
    {
        return $this->guestLocale;
    }

    public function setGuestLocale(string $locale): static
    {
        $this->guestLocale = \App\I18n\Locales::normalize($locale);

        return $this;
    }
}
