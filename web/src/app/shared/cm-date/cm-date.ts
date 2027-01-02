import { formatDate } from '@angular/common';
import { inject, LOCALE_ID, Pipe, PipeTransform } from '@angular/core';

import { firstOfMonth } from '../../core/i18n/dates';

/** Comme `date` d'Angular, avec « 1er » en français. À utiliser partout à sa place. */
@Pipe({ name: 'cmDate' })
export class CmDate implements PipeTransform {
  private readonly locale = inject(LOCALE_ID);

  transform(value: string | number | Date | null | undefined, format: string): string | null {
    return null == value || '' === value
      ? null
      : firstOfMonth(formatDate(value, format, this.locale));
  }
}
