import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';

import { CmDate } from '../../../shared/cm-date/cm-date';
import { Referral } from '../../../core/models/referral';
import { AuthService } from '../../../core/services/auth';
import { ShareButton } from '../../../shared/share-button/share-button';

/**
 * « Invitez un voisin » : le lien personnel du propriétaire. Quand la personne invitée met sa
 * première annonce en ligne, les deux sont mis en avant sur l'accueil pendant 30 jours.
 */
@Component({
  selector: 'cm-referral',
  imports: [CmDate, ShareButton],
  templateUrl: './referral.html',
  styleUrl: './referral.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ReferralPanel {
  /** null tant que le lien n'est pas arrivé, ou si l'API ne répond pas : rien ne s'affiche. */
  readonly referral = signal<Referral | null>(null);
  readonly path = computed(() => `/proprietaire?parrain=${this.referral()?.code ?? ''}`);
  readonly message = $localize`:@@referral.message:Je loue mon logement sur Cap Monta, le site des propriétaires du CHM et d'Euronat. C'est gratuit et sans commission :`;

  constructor() {
    inject(AuthService)
      .referral()
      .subscribe({
        next: (referral) => this.referral.set(referral),
        error: () => undefined,
      });
  }
}
