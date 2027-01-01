import { HttpErrorResponse } from '@angular/common/http';
import {
  afterNextRender,
  ChangeDetectionStrategy,
  Component,
  ElementRef,
  inject,
  input,
  output,
  signal,
} from '@angular/core';
import { RouterLink } from '@angular/router';

import { apiErrorMessage } from '../../../core/http/api-error';
import { AuthService } from '../../../core/services/auth';

/**
 * Les conditions générales ont changé depuis l'inscription : le propriétaire les accepte, et
 * choisit à part si ses photos peuvent servir sur les réseaux de Cap Monta. Tant qu'il n'a pas
 * accepté, ses annonces en ligne le restent ; l'API refuse seulement d'en publier une nouvelle.
 * Affiché dans « Mon espace », et là où il publie : accepter y termine la publication.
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

  /** Sur une page de publication : accepter publie aussitôt, le bouton le dit. */
  readonly publishing = input(false);
  readonly accepted = output<void>();

  /** Jamais cochée d'avance : l'accord pour les photos doit être un geste. */
  readonly socialPhotos = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);

  constructor() {
    const host = inject<ElementRef<HTMLElement>>(ElementRef).nativeElement;

    // Affiché en réponse à un clic sur « Publier » : on y amène le regard et le clavier.
    afterNextRender(() => {
      if (this.publishing()) {
        host.querySelector<HTMLElement>('section')?.focus({ preventScroll: true });
        host.scrollIntoView?.({ block: 'center' });
      }
    });
  }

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
      next: () => {
        this.saving.set(false);
        this.accepted.emit();
      },
      error: (error: HttpErrorResponse) => {
        this.saving.set(false);
        this.error.set(apiErrorMessage(error));
      },
    });
  }
}
