import { HttpClient } from '@angular/common/http';
import { inject, Injectable } from '@angular/core';
import { map, Observable, tap } from 'rxjs';

import { environment } from '../../../environments/environment';
import { Analytics } from './analytics';

/** Une annonce en ligne du propriétaire, dont le calendrier vient d'être confirmé. */
export interface ConfirmedListing {
  slug: string;
  title: string;
}

/**
 * Les liens du rappel mensuel « votre calendrier est-il à jour ? » : ils portent une clé signée
 * par l'API, et marchent sans se connecter.
 */
@Injectable({ providedIn: 'root' })
export class CalendarReminderService {
  private readonly http = inject(HttpClient);
  private readonly analytics = inject(Analytics);
  private readonly baseUrl = `${environment.apiUrl}/api/calendar-reminders`;

  confirm(key: string): Observable<ConfirmedListing[]> {
    return this.http
      .post<{
        listings: ConfirmedListing[];
      }>(`${this.baseUrl}/${encodeURIComponent(key)}/confirm`, null)
      .pipe(
        tap(() => this.analytics.event('calendrier-confirme-email')),
        map((answer) => answer.listings),
      );
  }

  stop(key: string): Observable<void> {
    return this.http.post<void>(`${this.baseUrl}/${encodeURIComponent(key)}/stop`, null);
  }
}
