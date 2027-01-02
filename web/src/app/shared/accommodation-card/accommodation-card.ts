import { Component, computed, inject, input } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { map } from 'rxjs';

import { CmDate } from '../cm-date/cm-date';
import { DISTRICT_AREAS, DistrictArea } from '../../core/models/district';
import { FavoriteButton } from '../favorite-button/favorite-button';
import { stayParams } from '../../core/models/stay-query';
import { euros } from '../../core/models/stay-terms';
import { Icon } from '../icon/icon';
import { IconName } from '../icon/icons';

import { Accommodation, homeTitle, kindLabel } from '../../core/models/accommodation';

@Component({
  selector: 'cm-accommodation-card',
  imports: [CmDate, RouterLink, Icon, FavoriteButton],
  templateUrl: './accommodation-card.html',
  styleUrl: './accommodation-card.scss',
})
export class AccommodationCard {
  readonly euros = euros;
  readonly freeSuffix = $localize`:@@card.week-free: : libre`;
  readonly takenSuffix = $localize`:@@card.week-taken: : indisponible`;

  /** Dates et voyageurs suivent jusqu'à la fiche ; les filtres de la recherche, non. */
  readonly stay = toSignal(inject(ActivatedRoute).queryParams.pipe(map(stayParams)), {
    initialValue: {},
  });

  readonly accommodation = input.required<Accommodation>();
  /** Mis en avant par un parrainage : toujours dit sur la carte. Accueil seulement. */
  readonly featured = input(false);
  /** Visible dès l'ouverture de la page : sa photo n'attend pas. */
  readonly eager = input(false);
  readonly area = computed(() => {
    const key = this.accommodation().districtArea;

    return DISTRICT_AREAS.find((area) => area.key === key) ?? null;
  });

  readonly areaIcons: Record<DistrictArea, IconName> = {
    dunes: 'ripple',
    central: 'trees',
    roadside: 'building-store',
  };
  readonly homeTitle = homeTitle;
  readonly kindLabel = kindLabel;

  readonly freeLabel = computed(() => {
    const free = this.accommodation().availability.filter((week) => week.free).length;

    return 0 === free
      ? $localize`:@@card.no-free-week:Aucune semaine libre`
      : 1 === free
        ? $localize`:@@card.free-week.one:1 semaine libre`
        : $localize`:@@card.free-week.other:${free}:count: semaines libres`;
  });

  stripLabel(): string {
    const weeks = this.accommodation().availability;
    const free = weeks.filter((week) => week.free).length;

    return 1 >= free
      ? $localize`:@@card.strip-label.one:${free}:free: semaine libre sur ${weeks.length}:total:`
      : $localize`:@@card.strip-label.other:${free}:free: semaines libres sur ${weeks.length}:total:`;
  }
}
