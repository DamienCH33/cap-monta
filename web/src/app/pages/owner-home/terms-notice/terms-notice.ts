import { HttpErrorResponse } from '@angular/common/http';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';

import { apiErrorMessage } from '../../../core/http/api-error';
import { AuthService } from '../../../core/services/auth';

/**
 * Les conditions générales ont changé depuis l'inscription : le propriétaire les accepte, et
 * choisit à part si ses photos peuvent servir sur les réseaux de Cap Monta. Tant qu'il n'a pas
 * accepté, ses annonces en ligne le restent ; l'API refuse seulement d'en publier une nouvelle.
 */
@Component({
  selector: 'cm-terms-notice',
  imports: [RouterLink],
  templateUrl: './terms-notice.html',
  styleUrl: './terms-notice.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class TermsNotice {
  private readonly auth = inject(AuthService);

  /** Jamais cochée d'avance : l'accord pour les photos doit être un geste. */
  readonly socialPhotos = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);

  choose(event: Event): void {
    this.socialPhotos.set((event.target as HTMLInputElement).checked);
  }

  accept(): void {
    if (this.saving()) {
      return;
    }

    this.saving.set(true);
    this.error.set(null);

    this.auth.acceptTerms(this.socialPhotos()).subscribe({
      // La session est à jour : « Mon espace » retire ce bandeau.
      next: () => this.saving.set(false),
      error: (error: HttpErrorResponse) => {
        this.saving.set(false);
        this.error.set(apiErrorMessage(error));
      },
    });
  }
}
