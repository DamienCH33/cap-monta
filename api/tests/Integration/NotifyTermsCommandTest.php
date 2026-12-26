<?php

declare(strict_types=1);

namespace App\Tests\Integration;

use App\Entity\User;
use App\Reference\TermsOfUse;
use App\Tests\DatabaseTestCase;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\MailerAssertionsTrait;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Mime\Email;

final class NotifyTermsCommandTest extends DatabaseTestCase
{
    use MailerAssertionsTrait;

    public function testTellsOnceTheConfirmedOwnersWhoHaveNotAccepted(): void
    {
        $now = new \DateTimeImmutable();
        $old = new User('ancien@example.com', 'Ancien');
        $old->verifyEmail($now);
        $dutch = new User('nl@example.com', 'Jan');
        $dutch->verifyEmail($now);
        $dutch->acceptTerms('2026-09-17', $now);
        $dutch->setLocale('nl');
        $accepted = new User('accord@example.com', 'Accord');
        $accepted->verifyEmail($now);
        $accepted->acceptTerms(TermsOfUse::VERSION, $now);
        $unconfirmed = new User('fantome@example.com', 'Fantôme');

        $em = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $em);
        foreach ([$old, $dutch, $accepted, $unconfirmed] as $user) {
            $em->persist($user);
        }
        $em->flush();

        $this->runConsole();
        self::assertEmailCount(2);

        $emails = [];
        foreach (self::getMailerMessages() as $message) {
            self::assertInstanceOf(Email::class, $message);
            $emails[$message->getTo()[0]->getAddress()] = $message;
        }
        self::assertSame(['ancien@example.com', 'nl@example.com'], [...array_keys($emails)]);
        self::assertSame('Nos conditions générales changent — Cap Monta', $emails['ancien@example.com']->getSubject());
        self::assertMatchesRegularExpression('#^http://\S+/mon-espace$#m', (string) $emails['ancien@example.com']->getTextBody());
        self::assertMatchesRegularExpression('#^http://\S+/nl/mon-espace$#m', (string) $emails['nl@example.com']->getTextBody());

        // The hourly job runs again: nobody is told twice.
        $this->runConsole();
        self::assertEmailCount(2);
    }

    private function runConsole(): void
    {
        $tester = new CommandTester(new Application(self::$kernel)->find('app:terms:notify'));
        self::assertSame(0, $tester->execute([]));
    }
}
