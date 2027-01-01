import { ChangeDetectionStrategy, Component, input } from '@angular/core';
import { RouterLink } from '@angular/router';

import {
  bedroomCount,
  checkedLabel,
  OwnerAccommodation,
  ownerKind,
  ownerTitle,
  peopleCount,
} from '../../../core/models/owner-accommodation';
import { Icon } from '../../../shared/icon/icon';

/**
 * Les logements en ligne du tableau de bord, un par ligne : photo et capacité pour distinguer
 * trois « Bungalow · Europa », état du calendrier (icône + mot, jamais la couleur seule),
 * puis les deux outils du quotidien.
 */
@Component({
  selector: 'cm-calendar-list',
  imports: [RouterLink, Icon],
  templateUrl: './calendar-list.html',
  styleUrl: './calendar-list.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
})
export class CalendarList {
  readonly items = input.required<OwnerAccommodation[]>();

  readonly checkedLabel = checkedLabel;

  name(item: OwnerAccommodation): string {
    return ownerTitle(item);
  }

  details(item: OwnerAccommodation): string {
    return [
      ...(item.name ? [ownerKind(item)] : []),
      peopleCount(item.capacity),
      bedroomCount(item.bedrooms),
    ].join(' · ');
  }
}
