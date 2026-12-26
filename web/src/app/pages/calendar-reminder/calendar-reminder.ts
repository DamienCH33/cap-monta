import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { ActivatedRoute, RouterLink } from '@angular/router';

import { apiErrorMessage } from '../../core/http/api-error';
import { CalendarReminderService, ConfirmedListing } from '../../core/services/calendar-reminder';
import { SeoService } from '../../core/services/seo';

/**
 * Les pages du rappel mensuel, ouvertes depuis l'email : /calendrier-a-jour/<clé> confirme que
 * rien n'a changé (le clic dans l'email suffit), /calendrier-a-jour/<clé>/arreter propose
 * d'arrêter le rappel (un bouton : ce choix est définitif).
 */
@Component({
  selector: 'cm-calendar-reminder',
  imports: [RouterLink],
  templateUrl: './calendar-reminder.html',
  styleUrl: './calendar-reminder.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CalendarReminderPage {
  private readonly reminders = inject(CalendarReminderService);
  private readonly route = inject(ActivatedRoute).snapshot;
  private readonly key = this.route.paramMap.get('token') ?? '';

  readonly stopping = this.route.url.some((segment) => 'arreter' === segment.path);

  /** null tant que l'API n'a pas répondu. */
  readonly listings = signal<ConfirmedListing[] | null>(null);
  readonly expired = signal(false);
  readonly stopped = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);

  constructor() {
    inject(SeoService).apply({
      title: $localize`:@@seo.reminder.title:Votre calendrier`,
      description: $localize`:@@seo.reminder.description:Confirmez que votre calendrier est à jour.`,
      path: '/mon-espace',
      noindex: true,
    });

    if (!this.stopping) {
      this.confirm();
    }
  }

  confirm(): void {
    this.error.set(null);
    this.reminders.confirm(this.key).subscribe({
      next: (listings) => this.listings.set(listings),
      error: (error: HttpErrorResponse) => this.refused(error),
    });
  }

  stop(): void {
    if (this.saving()) {
      return;
    }

    this.saving.set(true);
    this.error.set(null);
    this.reminders.stop(this.key).subscribe({
      next: () => {
        this.saving.set(false);
        this.stopped.set(true);
      },
      error: (error: HttpErrorResponse) => {
        this.saving.set(false);
        this.refused(error);
      },
    });
  }

  /** 404 : lien trop ancien ou abîmé. Le reste (réseau, serveur) peut se réessayer. */
  private refused(error: HttpErrorResponse): void {
    if (404 === error.status) {
      this.expired.set(true);

      return;
    }

    this.error.set(
      apiErrorMessage(
        error,
        $localize`:@@common.send-failed:L'envoi a échoué. Réessayez dans un instant.`,
      ),
    );
  }
}
