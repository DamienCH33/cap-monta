import { Component, computed, inject, OnInit, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { catchError, forkJoin, map, of, switchMap } from 'rxjs';

import { environment } from '../../../environments/environment';
import { currentLangOption } from '../../core/i18n/lang';
import { Accommodation, typeCount } from '../../core/models/accommodation';
import { District } from '../../core/models/district';
import { ResortKey } from '../../core/models/search-filters';
import { euros } from '../../core/models/stay-terms';
import { AccommodationService } from '../../core/services/accommodation';
import { DistrictService } from '../../core/services/district';
import { SeoService } from '../../core/services/seo';
import { AccommodationCard } from '../../shared/accommodation-card/accommodation-card';
import { Fold } from '../../shared/fold/fold';
import { Icon } from '../../shared/icon/icon';
import { RESORT_LABELS } from '../../shared/resort-link/resort-link';
import { SitePhoto } from '../../shared/site-photo/site-photo';
import { RESORT_COMPARISON, RESORT_CONTENT } from './resort-content';

/** Les annonces montrées sur la page ; les autres sont dans la recherche. */
const SHOWN = 3;

/** « Location au CHM Montalivet » et « Location à Euronat » : la page de présentation d'un domaine. */
@Component({
  selector: 'cm-resort',
  imports: [AccommodationCard, Fold, Icon, RouterLink, SitePhoto],
  templateUrl: './resort.html',
  styleUrl: './resort.scss',
})
export class ResortPage implements OnInit {
  private readonly accommodations = inject(AccommodationService);
  private readonly districtApi = inject(DistrictService);
  private readonly seo = inject(SeoService);
  private readonly router = inject(Router);

  readonly resort = inject(ActivatedRoute).snapshot.data['resort'] as ResortKey;
  readonly content = RESORT_CONTENT[this.resort];
  readonly other = RESORT_CONTENT['chm' === this.resort ? 'euronat' : 'chm'];
  readonly otherText = RESORT_LABELS['chm' === this.resort ? 'euronat' : 'chm'].text;
  readonly comparison = 'euronat' === this.resort ? RESORT_COMPARISON : [];

  private readonly homes = signal<Accommodation[]>([]);
  private readonly districts = signal<District[]>([]);

  readonly total = computed(() => this.homes().length);
  readonly shown = computed(() => this.homes().slice(0, SHOWN));

  readonly people = computed(() => {
    const counts = this.homes().map((home) => home.maxCapacity);

    return counts.length ? [...new Set([Math.min(...counts), Math.max(...counts)])].join('–') : '';
  });

  /** « 10 mobil-homes et 8 bungalows », compté sur les annonces en ligne. */
  readonly types = computed(() => {
    const counts = new Map<string, number>();
    for (const home of this.homes()) {
      counts.set(home.type, (counts.get(home.type) ?? 0) + 1);
    }

    return new Intl.ListFormat(currentLangOption().tag).format(
      [...counts].sort((a, b) => b[1] - a[1]).map(([type, count]) => typeCount(type, count)),
    );
  });

  /** Les premiers prix affichés par les propriétaires : calculés, jamais écrits à l'avance. */
  readonly prices = computed(() => {
    const known = this.homes()
      .map((home) => home.priceFrom)
      .filter((price): price is number => null !== price && price > 0);

    return known.length < 3
      ? null
      : { count: known.length, min: euros(Math.min(...known)), max: euros(Math.max(...known)) };
  });

  /** Seuls les quartiers qui ont une annonce ont un lien : les autres pages sont vides. */
  readonly zones = computed(() =>
    this.content.zones.map((zone) => ({
      ...zone,
      districts: this.districts().filter(
        (district) => zone.slugs.includes(district.slug) && district.accommodationCount > 0,
      ),
    })),
  );

  /** Un bouton et pas un lien : même raison que sur la page quartier (searchHere). */
  seeAll(): void {
    void this.router.navigate(['/recherche'], { queryParams: { domaine: this.resort } });
  }

  ngOnInit(): void {
    this.seo.apply({
      title: this.content.seoTitle,
      description: this.content.seoDescription,
      path: this.content.path,
    });
    const site = environment.siteUrl + currentLangOption().prefix;

    this.seo.setJsonLd({
      '@context': 'https://schema.org',
      '@type': 'BreadcrumbList',
      itemListElement: [
        {
          '@type': 'ListItem',
          position: 1,
          name: $localize`:@@crumbs.home:Accueil`,
          item: `${site}/`,
        },
        {
          '@type': 'ListItem',
          position: 2,
          name: this.content.seoTitle,
          item: `${site}${this.content.path}`,
        },
      ],
    });

    this.districtApi
      .list()
      .pipe(catchError(() => of([] as District[])))
      .subscribe((districts) => this.districts.set(districts));

    this.accommodations
      .searchPage({ resort: this.resort })
      .pipe(
        switchMap((first) =>
          first.totalPages < 2
            ? of(first.items)
            : forkJoin(
                Array.from({ length: first.totalPages - 1 }, (_, index) =>
                  this.accommodations.searchPage({ resort: this.resort, page: index + 2 }),
                ),
              ).pipe(map((pages) => [first, ...pages].flatMap((page) => page.items))),
        ),
        catchError(() => of([] as Accommodation[])),
      )
      .subscribe((homes) => {
        const free = (home: Accommodation) => Number(home.availability.some((week) => week.free));

        // Ceux qui ont une semaine libre en vue d'abord : les autres ont l'air complets.
        this.homes.set([...homes].sort((a, b) => free(b) - free(a)));
      });
  }
}
