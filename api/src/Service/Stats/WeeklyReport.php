<?php

declare(strict_types=1);

namespace App\Service\Stats;

use App\Service\Mail\MailComposer;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mailer\MailerInterface;

/**
 * The editor's Monday report: the site's figures as plain text, in French (it goes to the
 * editor only), emailed to the moderation address or printed by app:stats.
 *
 * The "Libellé : valeur" lines become tables in the HTML version (MailComposer).
 */
final readonly class WeeklyReport
{
    private const array STATUSES = [
        'pending' => 'En attente',
        'accepted' => 'Acceptées',
        'confirmed' => 'Confirmées',
        'completed' => 'Séjours terminés',
        'declined' => 'Refusées',
        'expired' => 'Expirées',
        'cancelled' => 'Annulées',
    ];

    public function __construct(
        private SiteStats $stats,
        private RequestFollowUp $requests,
        private MailerInterface $mailer,
        private MailComposer $composer,
        #[Autowire('%app.moderation_email%')] private string $editorEmail,
        #[Autowire('%app.front_url%')] private string $frontUrl,
    ) {
    }

    public function send(\DateTimeImmutable $now): void
    {
        $this->mailer->send($this->composer->compose(
            $this->editorEmail,
            sprintf('Bilan de la semaine : %s — Cap Monta', $this->headline($now)),
            $this->text($now),
        ));
    }

    /** "2 demandes, 1 nouveau propriétaire": what the subject line says at a glance. */
    public function headline(\DateTimeImmutable $now): string
    {
        $since = $now->modify('-7 days');
        $requests = $this->stats->requestsSince($since);
        $owners = $this->stats->owners($since)['new'];

        return self::plural($requests, 'demande', 'demandes').', '.self::plural($owners, 'nouveau propriétaire', 'nouveaux propriétaires');
    }

    public function text(\DateTimeImmutable $now): string
    {
        $since = $now->modify('-7 days');
        $today = $now->setTime(0, 0);
        $byStatus = $this->stats->requestsByStatus();
        $owners = $this->stats->owners($since);
        $listings = $this->stats->listingsByStatus();
        $alerts = $this->stats->stayAlerts($today);
        $answer = $this->stats->averageAnswerHours();

        $sections = [
            'Bonjour,',
            'Le bilan de Cap Monta au '.$now->format('d/m/Y').'. Les 7 derniers jours, puis le total depuis le lancement.',
            "DEMANDES DE RÉSERVATION\n\n".self::lines([
                'Cette semaine' => (string) $this->stats->requestsSince($since),
                'Depuis le lancement' => (string) array_sum($byStatus),
                ...array_combine(
                    array_values(self::STATUSES),
                    array_map(static fn (string $status): string => (string) ($byStatus[$status] ?? 0), array_keys(self::STATUSES)),
                ),
                'Réponse en moyenne' => null === $answer ? 'pas encore de réponse' : self::hours($answer),
            ]),
            $this->requests->week($since),
            $this->requests->ownersToChase($now),
            "PROPRIÉTAIRES\n\n".self::lines([
                'Cette semaine' => (string) $owners['new'],
                'Comptes confirmés' => (string) $owners['confirmed'],
                'Avec une annonce' => (string) $owners['publishing'],
            ]),
            $this->channels(),
            "LOGEMENTS\n\n".self::lines([
                'En ligne' => (string) $listings['published'],
                'En brouillon' => (string) $listings['draft'],
                'Archivés' => (string) $listings['archived'],
                'Retirés par toi' => (string) $listings['suspended'],
            ]),
            $this->staleCalendars($now),
            $this->alerts($alerts),
            $this->history($now),
            $this->frontUrl,
            'Cap Monta',
        ];

        return implode("\n\n", array_filter($sections, static fn (string $section): bool => '' !== $section))."\n";
    }

    private function channels(): string
    {
        $channels = $this->stats->ownersByChannel();

        return [] === $channels
            ? ''
            : "D'OÙ VIENNENT LES PROPRIÉTAIRES\n\n".self::lines(array_map('strval', $channels));
    }

    private function staleCalendars(\DateTimeImmutable $now): string
    {
        $stale = $this->stats->staleCalendars($now);

        if ([] === $stale) {
            return "CALENDRIERS\nTous les calendriers en ligne ont été confirmés depuis moins d'un mois.";
        }

        $lines = array_map(
            static fn (array $listing): string => sprintf('- %s, %s (%s)', $listing['slug'], $listing['owner'], null === $listing['checked'] ? 'jamais confirmé' : 'confirmé le '.$listing['checked']),
            $stale,
        );

        return "CALENDRIERS À FAIRE CONFIRMER\nPas confirmés depuis plus d'un mois : les propriétaires à relancer.\n".implode("\n", $lines);
    }

    /**
     * @param array{waiting: list<array{month: string, resort: string, alerts: int}>, unconfirmed: int} $alerts
     */
    private function alerts(array $alerts): string
    {
        $waiting = array_sum(array_column($alerts['waiting'], 'alerts'));
        $text = "ALERTES « PRÉVENEZ-MOI »\n";

        if (0 === $waiting) {
            return $text.'Aucun vacancier en attente.'.(0 === $alerts['unconfirmed'] ? '' : sprintf(' %d alerte(s) pas encore activée(s).', $alerts['unconfirmed']));
        }

        $lines = array_map(static fn (array $row): string => sprintf('- arrivée en %s, %s : %d', $row['month'], $row['resort'], $row['alerts']), $alerts['waiting']);

        return $text.sprintf("%s qui attendent une date libre :\n", self::plural($waiting, 'vacancier', 'vacanciers')).implode("\n", $lines)
            .(0 === $alerts['unconfirmed'] ? '' : sprintf("\n%d alerte(s) pas encore activée(s).", $alerts['unconfirmed']));
    }

    private function history(\DateTimeImmutable $now): string
    {
        $weeks = $this->stats->history($now);

        if ([] === $weeks) {
            return '';
        }

        $lines = array_map(
            static fn (array $week): string => sprintf('- semaine du %s : %s, %s, %s', $week['week'], self::plural($week['requests'], 'demande', 'demandes'), self::plural($week['owners'], 'compte confirmé', 'comptes confirmés'), self::plural($week['listings'], 'logement créé', 'logements créés')),
            $weeks,
        );

        return "SEMAINE PAR SEMAINE\n".implode("\n", $lines);
    }

    /**
     * @param array<string, string> $facts
     */
    private static function lines(array $facts): string
    {
        return implode("\n", array_map(static fn (string $label, string $value): string => $label.' : '.$value, array_keys($facts), $facts));
    }

    private static function hours(float $hours): string
    {
        return $hours < 24
            ? str_replace('.', ',', (string) $hours).' h'
            : str_replace('.', ',', (string) round($hours / 24, 1)).' jours';
    }

    private static function plural(int $count, string $one, string $many): string
    {
        return $count.' '.($count > 1 ? $many : $one);
    }
}
