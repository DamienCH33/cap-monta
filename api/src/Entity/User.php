<?php

declare(strict_types=1);

namespace App\Entity;

use App\Doctrine\EncryptedTextType;
use App\Enum\HeardFrom;
use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Types\UuidType;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: '`user`')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: UuidType::NAME)]
    private Uuid $id;

    #[ORM\Column(length: 180, unique: true)]
    private string $email;

    #[ORM\Column(length: 255)]
    private string $password = '';

    #[ORM\Column(length: 80)]
    private string $displayName;

    /** Given only to the guest whose request he accepts. */
    #[ORM\Column(type: EncryptedTextType::NAME, nullable: true)]
    private ?string $phone = null;

    /** Langue du site à l'inscription, puis à chaque connexion : celle des emails qu'il reçoit. */
    #[ORM\Column(length: 2, options: ['default' => 'fr'])]
    private string $locale = 'fr';

    /** « Comment avez-vous connu Cap Monta ? » : facultatif, une seule fois à l'inscription. */
    #[ORM\Column(length: 20, nullable: true, enumType: HeardFrom::class)]
    private ?HeardFrom $heardFrom = null;

    /** Quand et quelle version des CGU il a acceptée (App\Reference\TermsOfUse) : la preuve de l'accord. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $termsAcceptedAt = null;

    #[ORM\Column(length: 10, nullable: true)]
    private ?string $termsVersion = null;

    /** La dernière version des CGU annoncée par email (app:terms:notify). */
    #[ORM\Column(length: 10, nullable: true)]
    private ?string $termsNoticeVersion = null;

    /** Accord séparé et facultatif : ses photos sur les réseaux de Cap Monta. Null = non. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $socialPhotosAllowedAt = null;

    /** Rappel mensuel « votre calendrier est-il à jour ? » : dernier envoi, et arrêt demandé. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $calendarRemindedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $calendarRemindersStoppedAt = null;

    /** Parrainage : son code d'invitation, créé à la première lecture. */
    #[ORM\Column(length: 12, unique: true, nullable: true)]
    private ?string $referralCode = null;

    /** Le propriétaire qui l'a invité. Oublié si celui-ci ferme son compte. */
    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?self $referredBy = null;

    /** Le jour de sa première annonce en ligne : l'invitation n'est comptée qu'une fois. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $referralRewardedAt = null;

    /** Mis en avant sur l'accueil jusqu'à cette date. */
    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $featuredUntil = null;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = ['ROLE_OWNER'];

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $email, string $displayName)
    {
        if ('' === $email) {
            throw new \InvalidArgumentException('A user needs an email address.');
        }

        $this->id = Uuid::v7();
        $this->email = $email;
        $this->displayName = $displayName;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): Uuid
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    /**
     * @return non-empty-string
     */
    public function getUserIdentifier(): string
    {
        $email = $this->email;

        if ('' === $email) {
            throw new \LogicException('This user has no email address.');
        }

        return $email;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(string $hashedPassword): void
    {
        $this->password = $hashedPassword;
    }

    public function getDisplayName(): string
    {
        return $this->displayName;
    }

    public function setDisplayName(string $displayName): void
    {
        $this->displayName = $displayName;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): void
    {
        $this->phone = $phone;
    }

    public function getHeardFrom(): ?HeardFrom
    {
        return $this->heardFrom;
    }

    public function setHeardFrom(?HeardFrom $heardFrom): void
    {
        $this->heardFrom = $heardFrom;
    }

    public function acceptTerms(string $version, \DateTimeImmutable $at): void
    {
        // The first acceptance of a version is the proof: a second click does not move its date.
        if ($version === $this->termsVersion) {
            return;
        }

        $this->termsVersion = $version;
        $this->termsAcceptedAt = $at;
    }

    public function hasAcceptedTerms(string $version): bool
    {
        return null !== $this->termsAcceptedAt && $version === $this->termsVersion;
    }

    public function getTermsAcceptedAt(): ?\DateTimeImmutable
    {
        return $this->termsAcceptedAt;
    }

    public function getTermsVersion(): ?string
    {
        return $this->termsVersion;
    }

    public function markToldAboutTerms(string $version): void
    {
        $this->termsNoticeVersion = $version;
    }

    public function getTermsNoticeVersion(): ?string
    {
        return $this->termsNoticeVersion;
    }

    public function allowSocialPhotos(bool $allowed, \DateTimeImmutable $at): void
    {
        $this->socialPhotosAllowedAt = $allowed ? ($this->socialPhotosAllowedAt ?? $at) : null;
    }

    public function allowsSocialPhotos(): bool
    {
        return null !== $this->socialPhotosAllowedAt;
    }

    public function getSocialPhotosAllowedAt(): ?\DateTimeImmutable
    {
        return $this->socialPhotosAllowedAt;
    }

    public function markCalendarReminded(\DateTimeImmutable $at): void
    {
        $this->calendarRemindedAt = $at;
    }

    public function getCalendarRemindedAt(): ?\DateTimeImmutable
    {
        return $this->calendarRemindedAt;
    }

    public function stopCalendarReminders(\DateTimeImmutable $at): void
    {
        $this->calendarRemindersStoppedAt ??= $at;
    }

    public function getCalendarRemindersStoppedAt(): ?\DateTimeImmutable
    {
        return $this->calendarRemindersStoppedAt;
    }

    public function getReferralCode(): ?string
    {
        return $this->referralCode;
    }

    public function setReferralCode(string $code): void
    {
        $this->referralCode = $code;
    }

    public function getReferredBy(): ?self
    {
        return $this->referredBy;
    }

    public function setReferredBy(?self $referrer): void
    {
        $this->referredBy = $referrer === $this ? null : $referrer;
    }

    public function isReferralRewarded(): bool
    {
        return null !== $this->referralRewardedAt;
    }

    public function markReferralRewarded(\DateTimeImmutable $at): void
    {
        $this->referralRewardedAt ??= $at;
    }

    public function getFeaturedUntil(): ?\DateTimeImmutable
    {
        return $this->featuredUntil;
    }

    public function featureUntil(\DateTimeImmutable $until): void
    {
        $this->featuredUntil = $until;
    }

    public function isVerified(): bool
    {
        return null !== $this->emailVerifiedAt;
    }

    public function verifyEmail(\DateTimeImmutable $at): void
    {
        $this->emailVerifiedAt ??= $at;
    }

    public function getEmailVerifiedAt(): ?\DateTimeImmutable
    {
        return $this->emailVerifiedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getLocale(): string
    {
        return $this->locale;
    }

    public function setLocale(string $locale): static
    {
        $this->locale = \App\I18n\Locales::normalize($locale);

        return $this;
    }
}
