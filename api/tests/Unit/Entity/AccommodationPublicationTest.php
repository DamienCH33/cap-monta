<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Accommodation;
use App\Entity\District;
use App\Entity\Photo;
use App\Entity\User;
use App\Enum\AccommodationStatus;
use App\Enum\AccommodationType;
use App\Enum\Resort;
use App\Exception\InvalidStatusTransitionException;
use App\Exception\PublicationRefusedException;
use PHPUnit\Framework\TestCase;

final class AccommodationPublicationTest extends TestCase
{
    private const LONG_DESCRIPTION = 'A description long enough to go online, fifty characters at least.';

    public function testACompleteDraftCanBePublished(): void
    {
        $accommodation = $this->accommodation();
        $accommodation->publish(hasUpcomingRate: true);

        self::assertSame(AccommodationStatus::Published, $accommodation->getStatus());
    }

    public function testAnUnverifiedOwnerCannotPublish(): void
    {
        $accommodation = $this->accommodation(verifiedOwner: false);

        try {
            $accommodation->publish(hasUpcomingRate: true);
            self::fail('Publishing should have been refused.');
        } catch (PublicationRefusedException $e) {
            self::assertTrue($e->ownerUnverified);
        }

        self::assertSame(AccommodationStatus::Draft, $accommodation->getStatus());
    }

    public function testAnIncompleteListingNamesWhatIsMissing(): void
    {
        $accommodation = $this->accommodation(description: 'Trop court', withDistrict: false);

        try {
            $accommodation->publish(hasUpcomingRate: true);
            self::fail('Publishing should have been refused.');
        } catch (PublicationRefusedException $e) {
            self::assertSame(['description', 'district'], $e->missing);
        }

        self::assertSame(AccommodationStatus::Draft, $accommodation->getStatus());
    }

    public function testAListingWithoutPhotoCannotBePublished(): void
    {
        $owner = new User('owner@example.com', 'Owner');
        $owner->verifyEmail(new \DateTimeImmutable());
        $accommodation = new Accommodation('home', Resort::Euronat, AccommodationType::Bungalow, 6, 3, self::LONG_DESCRIPTION, $owner);

        self::assertSame(['photos'], $accommodation->missingForPublication());
    }

    public function testAListingWithoutAnUpcomingRateCannotGoOnline(): void
    {
        $accommodation = $this->accommodation();

        try {
            $accommodation->publish(hasUpcomingRate: false);
            self::fail('Publishing should have been refused.');
        } catch (PublicationRefusedException $e) {
            self::assertSame(['rates'], $e->missing);
        }

        self::assertSame(AccommodationStatus::Draft, $accommodation->getStatus());
        // Not asked to edit a listing already online: the season may simply be over.
        self::assertSame([], $accommodation->missingForPublication());
    }

    public function testAnArchivedListingCanBePublishedAgain(): void
    {
        $accommodation = $this->accommodation();
        $accommodation->publish(hasUpcomingRate: true);
        $accommodation->archive();
        $accommodation->publish(hasUpcomingRate: true);

        self::assertSame(AccommodationStatus::Published, $accommodation->getStatus());
    }

    public function testASuspendedListingStaysOfflineUntilTheEditorLiftsIt(): void
    {
        $accommodation = $this->accommodation();
        $accommodation->publish(hasUpcomingRate: true);
        $accommodation->suspend();

        // Archiving it must not be a way around the suspension.
        $accommodation->archive();
        self::assertSame(AccommodationStatus::Suspended, $accommodation->getStatus());

        try {
            $accommodation->publish(hasUpcomingRate: true);
            self::fail('Publishing should have been refused.');
        } catch (InvalidStatusTransitionException) {
            self::assertFalse($accommodation->isPublished());
        }

        $accommodation->liftSuspension();
        self::assertFalse($accommodation->isPublished(), 'the owner puts it back online himself');
        $accommodation->publish(hasUpcomingRate: true);
        self::assertTrue($accommodation->isPublished());
    }

    public function testADraftCannotBeArchived(): void
    {
        $this->expectException(InvalidStatusTransitionException::class);

        $this->accommodation()->archive();
    }

    public function testPublishingOrArchivingTwiceChangesNothing(): void
    {
        $accommodation = $this->accommodation();
        $accommodation->publish(hasUpcomingRate: true);
        $accommodation->publish(hasUpcomingRate: true);
        self::assertSame(AccommodationStatus::Published, $accommodation->getStatus());

        $accommodation->archive();
        $accommodation->archive();
        self::assertSame(AccommodationStatus::Archived, $accommodation->getStatus());
    }

    private function accommodation(
        bool $verifiedOwner = true,
        string $description = self::LONG_DESCRIPTION,
        bool $withDistrict = true,
    ): Accommodation {
        $owner = new User('owner@example.com', 'Owner');

        if ($verifiedOwner) {
            $owner->verifyEmail(new \DateTimeImmutable());
        }

        $accommodation = new Accommodation('home', Resort::Chm, AccommodationType::MobileHome, 4, 2, $description, $owner);

        if ($withDistrict) {
            $accommodation->setDistrict(new District('europa', 'Europa', Resort::Chm));
        }

        $accommodation->addPhoto(new Photo($accommodation, 1600, 1066));

        return $accommodation;
    }
}
