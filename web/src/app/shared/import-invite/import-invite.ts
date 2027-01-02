import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { catchError, map, of } from 'rxjs';

import { ListingImportService } from '../../core/services/listing-import';
import { Icon } from '../icon/icon';

/**
 * « J'ai déjà une annonce ailleurs », en haut du formulaire d'un nouveau logement : la même
 * invitation que le premier pas (FirstListing), et comme elle absente si l'assistant ne peut
 * pas lire tout de suite.
 */
@Component({
  selector: 'cm-import-invite',
  imports: [RouterLink, Icon],
  template: `
    @if (available()) {
      <a class="invite" routerLink="/mon-espace/importer">
        <cm-icon name="upload" class="invite__icon" />
        <span class="invite__body">
          <strong i18n="@@owner.entry.first-import-title">J'ai déjà une annonce ailleurs</strong>
          <span i18n="@@owner.entry.first-import-text">
            Collez son texte : logement, tarifs et dates prises sont remplis pour vous. Vous relisez
            tout avant d'enregistrer.
          </span>
          <span class="invite__go" i18n="@@owner.entry.first-import-go"
            >Importer mon annonce →</span
          >
        </span>
      </a>
    }
  `,
  styleUrl: './import-invite.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class ImportInvite {
  readonly available = toSignal(
    inject(ListingImportService)
      .assistant()
      .pipe(
        map((status) => status.available),
        catchError(() => of(false)),
      ),
    { initialValue: false },
  );
}
