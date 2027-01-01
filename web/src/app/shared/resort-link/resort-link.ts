import { Component, computed, input } from '@angular/core';
import { RouterLink } from '@angular/router';

import { currentLang } from '../../core/i18n/lang';
import { RESORT_PATHS } from '../../core/models/resort-paths';
import { ResortKey } from '../../core/models/search-filters';

const LABELS: Record<ResortKey, string> = {
  chm: 'Avant de venir au CHM : « séjour chez », badge, règles et plages',
  euronat: 'Avant de venir à Euronat : plages, villages et règles d’accès',
};

/**
 * Le lien vers la page d'un domaine. Seulement en français, comme la page. Depuis une annonce, il
 * s'ouvre à côté : l'annonce et la demande commencée restent là.
 */
@Component({
  selector: 'cm-resort-link',
  imports: [RouterLink],
  template: `
    @if (french) {
      <a [routerLink]="path()" [target]="aside() ? '_blank' : undefined">{{ label() }}</a>
    }
  `,
  styles: `
    a {
      display: inline-block;
      padding: 6px 0;
      color: var(--blue);
    }
  `,
})
export class ResortLink {
  readonly resort = input.required<ResortKey>();
  readonly aside = input(false);

  readonly french = 'fr' === currentLang();
  readonly path = computed(() => RESORT_PATHS[this.resort()]);
  readonly label = computed(() => LABELS[this.resort()]);
}
