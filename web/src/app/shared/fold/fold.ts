import { Component, input } from '@angular/core';

import { Icon } from '../icon/icon';
import { IconName } from '../icon/icons';

/**
 * Une ligne à déplier : le titre se voit toujours, le texte s'ouvre au toucher. Un vrai
 * <details> : il marche au clavier, sans JavaScript, et Google lit le texte même fermé.
 */
@Component({
  selector: 'cm-fold',
  imports: [Icon],
  template: `
    <details class="fold" [attr.open]="open() ? '' : null">
      <summary class="fold__title">
        @if (icon(); as name) {
          <span class="fold__icon"><cm-icon [name]="name" [stroke]="1.7" /></span>
        }
        <h3 class="fold__label">{{ label() }}</h3>
        <span class="fold__sign" aria-hidden="true"></span>
      </summary>
      <div class="fold__text" [class.fold__text--icon]="icon()"><ng-content /></div>
    </details>
  `,
  styleUrl: './fold.scss',
})
export class Fold {
  readonly label = input.required<string>();
  readonly icon = input<IconName>();
  /** Ouverte à l'arrivée sur la page. */
  readonly open = input(false);
}
