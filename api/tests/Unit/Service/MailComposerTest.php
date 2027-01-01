<?php

declare(strict_types=1);

namespace App\Tests\Unit\Service;

use App\I18n\Translator;
use App\Service\Mail\MailComposer;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Twig\Environment;

final class MailComposerTest extends KernelTestCase
{
    public function testTheHtmlVersionIsBuiltFromTheText(): void
    {
        $text = <<<TXT
            Bonjour <Jeanne>,

            Séjour : du samedi 4 juillet au samedi 11 juillet (7 nuits)
            Prix : 700 €

            Son message :
            « Nous venons avec <b>un chien</b> »

            Suivre ou annuler votre demande :
            https://cap-monta.test/demande/abc123

            Vous pouvez en créer un ici : https://cap-monta.test/inscription

            Répondez avant le jeudi 24 septembre à 14h00 : passé ce délai, la demande expire
            et le voyageur en est prévenu.

            Voir aussi https://ailleurs.example/piege

            Jeanne Martin
            jeanne@example.com

            Cap Monta
            TXT;

        $email = $this->composer()->compose('jeanne@example.com', 'Votre demande — Cap Monta', $text);
        $html = (string) $email->getHtmlBody();

        self::assertSame($text, $email->getTextBody());
        self::assertSame('"Cap Monta" <noreply@cap-monta.test>', $email->getFrom()[0]->toString());
        // What a guest types is escaped, never interpreted.
        self::assertStringContainsString('Bonjour &lt;Jeanne&gt;', $html);
        self::assertStringContainsString('&lt;b&gt;un chien&lt;/b&gt;', $html);
        self::assertStringNotContainsString('<b>un chien', $html);
        // The summary becomes a table, the lone link a labelled button, the inline one a link.
        self::assertMatchesRegularExpression('#>Séjour</td>\s*<td[^>]*>du samedi 4 juillet#u', $html);
        self::assertMatchesRegularExpression('#<a href="https://cap-monta.test/demande/abc123"[^>]*>Suivre ma demande</a>#', $html);
        self::assertStringContainsString('<a href="https://cap-monta.test/inscription"', $html);
        // A link to another site stays text.
        self::assertStringNotContainsString('href="https://ailleurs.example', $html);
        // A sentence wrapped by hand is joined back; a contact block keeps its lines.
        self::assertStringContainsString('la demande expire et le voyageur', $html);
        self::assertStringContainsString('Jeanne Martin<br>jeanne@example.com', $html);
        // The subject is the title, without the name the header already carries.
        self::assertMatchesRegularExpression('#<h1[^>]*>Votre demande</h1>#', $html);
        self::assertStringContainsString('src="https://cap-monta.test/email/logo.png"', $html);
        // The layout signs: the text signature is not repeated in the body.
        self::assertStringNotContainsString('>Cap Monta</p>', $html);
    }

    public function testAListKeepsOneItemPerLineWithItsAnswerInBold(): void
    {
        $text = <<<'TXT'
            DEMANDES DE LA SEMAINE
            - Mobil-home · La Lande, 28 décembre 2026 au 4 janvier 2027, <b>Jeanne</b> : acceptée en 5 h
            - Bungalow · Floride : https://cap-monta.test/logement/floride
            Une alerte pas encore activée.
            TXT;

        $html = (string) $this->composer()->compose('editeur@example.com', 'Bilan — Cap Monta', $text)->getHtmlBody();

        self::assertMatchesRegularExpression('#DEMANDES DE LA SEMAINE</p>\s*<ul#', $html);
        self::assertMatchesRegularExpression('#<li[^>]*>Mobil-home · La Lande, 28 décembre 2026 au 4 janvier 2027, &lt;b&gt;Jeanne&lt;/b&gt; : <strong>acceptée en 5 h</strong></li>#u', $html);
        self::assertMatchesRegularExpression('#<li[^>]*>Bungalow · Floride : <a href="https://cap-monta.test/logement/floride"[^>]*>[^<]*</a></li>#u', $html);
        self::assertMatchesRegularExpression('#</ul>\s*<p[^>]*>Une alerte pas encore activée.</p>#u', $html);
    }

    public function testOnlyTheFirstButtonStandsOutAndAClosingOneLeavesTheCard(): void
    {
        $email = $this->composer()->compose('jan@example.com', 'Kalender — Cap Monta', <<<TXT
            Hallo Jan,

            https://cap-monta.test/nl/calendrier-a-jour/CLE

            https://cap-monta.test/nl/calendrier-a-jour/CLE/arreter

            Cap Monta
            TXT, 'nl');
        $html = (string) $email->getHtmlBody();

        self::assertSame(1, substr_count($html, 'bgcolor="#0f3b55" style="border-radius:999px;'));
        self::assertLessThan(strpos($html, 'Damien Chauveau'), strpos($html, 'CLE/arreter"'));
        self::assertStringContainsString('href="https://cap-monta.test/nl/proprietaire"', $html);
        // The home page of a language lives at "/nl/": without the slash, the logo led to a 404.
        self::assertSame(2, substr_count($html, 'href="https://cap-monta.test/nl/"'));
    }

    private function composer(): MailComposer
    {
        $twig = self::getContainer()->get(Environment::class);
        self::assertInstanceOf(Environment::class, $twig);

        $translator = self::getContainer()->get(Translator::class);
        self::assertInstanceOf(Translator::class, $translator);

        return new MailComposer($twig, $translator, 'noreply@cap-monta.test', 'https://cap-monta.test');
    }
}
