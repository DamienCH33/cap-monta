<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Accommodation;
use App\I18n\Translator;
use App\Service\CalendarReminder\CalendarReminderDesk;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The links of the calendar reminder. No session: the signed key of the email stands for the
 * owner, and only allows these two things. POST only: a mail scanner that opens the links
 * changes nothing.
 */
final readonly class CalendarReminderController
{
    public function __construct(
        private CalendarReminderDesk $desk,
        private Translator $translator,
    ) {
    }

    #[Route('/api/calendar-reminders/{key}/confirm', name: 'api_calendar_reminder_confirm', methods: ['POST'])]
    public function confirm(string $key): JsonResponse
    {
        $online = $this->desk->confirm($key) ?? throw new NotFoundHttpException();
        $locale = $this->translator->locale();

        return new JsonResponse([
            'listings' => array_map(
                static fn (Accommodation $home): array => ['slug' => $home->getSlug(), 'title' => $home->title($locale)],
                $online,
            ),
        ]);
    }

    #[Route('/api/calendar-reminders/{key}/stop', name: 'api_calendar_reminder_stop', methods: ['POST'])]
    public function stop(string $key): JsonResponse
    {
        if (!$this->desk->stop($key)) {
            throw new NotFoundHttpException();
        }

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
