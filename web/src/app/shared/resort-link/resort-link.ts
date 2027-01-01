import { Component, computed, input } from '@angular/core';
import { RouterLink } from '@angular/router';

import { RESORT_PATHS } from '../../core/models/resort-paths';
import { ResortKey } from '../../core/models/search-filters';

export const RESORT_LABELS: Record<ResortKey, { title: string; text: string }> = {
  chm: {
    title: $localize`:@@resort-link.chm:Première fois au CHM Montalivet ?`,
    text: $localize`:@@resort-link.chm-text:Frais d’entrée à prévoir, règles, plages, venir en train.`,
  },
  euronat: {
    title: $localize`:@@resort-link.euronat:Première fois à Euronat ?`,
    text: $localize`:@@resort-link.euronat-text:Villages, plages, règles d’accès, venir sans voiture.`,
  },
};

/**
 * L'encart vers la page d'un domaine. Depuis une annonce, elle s'ouvre à côté : l'annonce et la
 * demande commencée restent là.
 */
@Component({
  selector: 'cm-resort-link',
  imports: [RouterLink],
  template: `
    <a class="card" [routerLink]="path()" [target]="aside() ? '_blank' : undefined">
      <span>
        <strong class="card__title">{{ label().title }}</strong>
        <span class="card__text">{{ label().text }}</span>
      </span>
      <span class="card__arrow" aria-hidden="true">{{ aside() ? '↗' : '→' }}</span>
    </a>
  `,
  styles: `
    :host {
      display: block;
      margin-top: 20px;
    }

    .card {
      display: flex;
      gap: 16px;
      align-items: center;
      justify-content: space-between;
      max-width: 560px;
      padding: 16px 18px;
      color: inherit;
      text-decoration: none;
      background: var(--surface-1);
      border: 1px solid var(--blue);
      border-radius: 14px;

      &:hover .card__title,
      &:focus-visible .card__title {
        text-decoration: underline;
      }
    }

    .card__title {
      display: block;
      font-size: 16px;
      color: var(--blue);
    }

    .card__text {
      display: block;
      margin-top: 2px;
      font-size: 14px;
      line-height: 1.5;
      color: var(--text-secondary);
    }

    .card__arrow {
      flex: none;
      font-size: 22px;
      color: var(--blue);
    }
  `,
})
export class ResortLink {
  readonly resort = input.required<ResortKey>();
  readonly aside = input(false);

  readonly path = computed(() => RESORT_PATHS[this.resort()]);
  readonly label = computed(() => RESORT_LABELS[this.resort()]);
}
