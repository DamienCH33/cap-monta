import { Component, computed, inject, OnInit, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { catchError, map, of, switchMap, tap } from 'rxjs';

import { CmDate } from '../../shared/cm-date/cm-date';
import { Accommodation } from '../../core/models/accommodation';
import { Guests, guestsFromQuery, NO_GUESTS, travellerCount } from '../../core/models/guests';
import { SearchCriteria } from '../../core/models/search-criteria';
import {
  activeFilterCount,
  filterChips,
  filtersFromQuery,
  filtersToQuery,
  NO_FILTERS,
  SearchFilters,
  SORT_OPTIONS,
} from '../../core/models/search-filters';
import { StaySuggestion } from '../../core/models/stay-suggestion';
import { isReversed } from '../../core/models/stay-dates';
import { AccommodationService } from '../../core/services/accommodation';
import { LastSearch } from '../../core/services/last-search';
import { SeoService } from '../../core/services/seo';
import { AccommodationCard } from '../../shared/accommodation-card/accommodation-card';

import { SearchBar } from '../../shared/search-bar/search-bar';
import { FilterSheet } from '../../shared/filter-sheet/filter-sheet';
import { District } from '../../core/models/district';
import { DistrictService } from '../../core/services/district';
import { Pagination } from '../../shared/pagination/pagination';
import { StayAlertForm } from '../../shared/stay-alert-form/stay-alert-form';

@Component({
  selector: 'cm-search',
  imports: [
    SearchBar,
    AccommodationCard,
    FilterSheet,
    RouterLink,
    CmDate,
    Pagination,
    StayAlertForm,
  ],
  templateUrl: './search.html',
  styleUrl: './search.scss',
})
export class Search implements OnInit {
  readonly removeFilterLabel = $localize`:@@search.remove-filter:Retirer le filtre `;

  private readonly route = inject(ActivatedRoute);
  private readonly accommodations = inject(AccommodationService);
  private readonly router = inject(Router);
  private readonly seo = inject(SeoService);
  private readonly districtApi = inject(DistrictService);
  private readonly lastSearch = inject(LastSearch);

  readonly criteria = signal<SearchCriteria>({});
  readonly results = signal<Accommodation[]>([]);
  /** Départ avant l'arrivée dans l'adresse : on le dit au lieu d'afficher « aucun logement ». */
  readonly reversedDates = signal(false);
  /** L'API n'a pas répondu : on le dit, et la page reste utilisable pour la recherche suivante. */
  readonly searchFailed = signal(false);
  readonly suggestions = signal<StaySuggestion[]>([]);
  readonly guests = signal<Guests>(NO_GUESTS);
  readonly filters = signal<SearchFilters>(NO_FILTERS);
  readonly sheetOpen = signal(false);

  readonly activeCount = computed(() => activeFilterCount(this.filters()));
  readonly chips = computed(() => {
    const names = new Map<string, string>();

    for (const district of this.districts()) {
      names.set(district.slug, district.name);
      names.set(district.name, district.name);
    }

    return filterChips(this.filters(), (value) => names.get(value) ?? value);
  });
  readonly sortOptions = SORT_OPTIONS;
  readonly districts = signal<District[]>([]);
  /** Les quartiers où il y a quelque chose à louer, en liens sous les résultats. */
  readonly openDistricts = computed(() =>
    this.districts().filter((district) => district.accommodationCount > 0),
  );
  readonly total = signal(0);
  readonly page = signal(1);
  readonly totalPages = signal(1);
  readonly otherFilters = computed(() => {
    const filters = this.filters();

    return filters.types.length > 0 || filters.bedrooms > 0 || filters.amenities.length > 0;
  });

  ngOnInit(): void {
    this.districtApi.list().subscribe((found) => this.districts.set(found));
    this.route.queryParamMap
      .pipe(
        tap((params) => {
          this.lastSearch.remember(this.route.snapshot.queryParams);
          this.guests.set(guestsFromQuery(params));
          this.filters.set(filtersFromQuery(params));
        }),
        map((params): SearchCriteria => {
          const filters = this.filters();

          return {
            arrival: params.get('arrivee') ?? undefined,
            departure: params.get('depart') ?? undefined,
            guests: travellerCount(this.guests()) || undefined,
            pets: this.guests().pets || undefined,
            resort: filters.resort ?? undefined,
            districts: filters.districts,
            types: filters.types,
            bedrooms: filters.bedrooms || undefined,
            amenities: filters.amenities,
            order: filters.order ?? undefined,
            page: Math.max(1, Math.trunc(Number(params.get('page')) || 1)),
          };
        }),
        tap((criteria) => {
          this.applySeo(criteria);
          this.criteria.set(criteria);
          this.reversedDates.set(isReversed(criteria.arrival, criteria.departure));
          this.searchFailed.set(false);
        }),
        switchMap((criteria) =>
          (isReversed(criteria.arrival, criteria.departure)
            ? of({ items: [], total: 0, page: 1, totalPages: 1 })
            : this.accommodations.searchPage(criteria).pipe(
                // Une erreur ne doit pas couper le flux : la recherche suivante doit repartir.
                catchError(() => {
                  this.searchFailed.set(true);

                  return of({ items: [], total: 0, page: 1, totalPages: 1 });
                }),
              )
          ).pipe(
            switchMap((found) => {
              const needsSuggestions =
                found.total === 0 &&
                !!criteria.arrival &&
                !!criteria.departure &&
                !this.reversedDates() &&
                !this.searchFailed();

              const suggestions$ = needsSuggestions
                ? this.accommodations
                    .suggest(criteria)
                    .pipe(catchError(() => of<StaySuggestion[]>([])))
                : of<StaySuggestion[]>([]);

              return suggestions$.pipe(map((suggestions) => ({ found, suggestions })));
            }),
          ),
        ),
      )
      .subscribe(({ found, suggestions }) => {
        // « ?page=999 », ou un vieux lien depuis que des annonces sont parties : la dernière page.
        if (found.page > found.totalPages) {
          this.goToPage(found.totalPages);

          return;
        }

        this.results.set(found.items);
        this.total.set(found.total);
        this.page.set(found.page);
        this.totalPages.set(found.totalPages);
        this.suggestions.set(suggestions);
      });
  }

  /**
   * La liste complète se parcourt page par page, chacune avec son adresse : sinon Google prend la
   * page 2 pour un double de la première. Une recherche avec des critères reste « /recherche ».
   */
  private applySeo(criteria: SearchCriteria): void {
    const { page = 1, ...wishes } = criteria;
    const everything = Object.values(wishes).every(
      (wish) => undefined === wish || (Array.isArray(wish) && 0 === wish.length),
    );
    const listed = everything ? page : 1;

    this.seo.apply({
      title:
        listed > 1
          ? $localize`:@@seo.search.title-page:Logements au CHM Montalivet et à Euronat, page ${listed}:page:`
          : $localize`:@@seo.search.title:Rechercher un logement au CHM Montalivet et à Euronat`,
      description: $localize`:@@seo.search.description:Trouvez un mobil-home ou un bungalow libre sur vos dates, avec les disponibilités affichées directement dans les résultats.`,
      path: '/recherche',
      page: listed,
    });
  }

  private goToPage(page: number): void {
    void this.router.navigate(['/recherche'], {
      queryParams: { page: page > 1 ? page : null },
      queryParamsHandling: 'merge',
      replaceUrl: true,
    });
  }

  applyFilters(filters: SearchFilters): void {
    this.router.navigate(['/recherche'], {
      queryParams: { ...filtersToQuery(filters), page: null },
      queryParamsHandling: 'merge',
      replaceUrl: true,
    });
  }

  onOrderChange(event: Event): void {
    const value = (event.target as HTMLSelectElement).value;
    const order = SORT_OPTIONS.find((option) => option.value === value)?.value ?? null;

    this.applyFilters({ ...this.filters(), order });
  }

  clearDistricts(): void {
    this.applyFilters({ ...this.filters(), districts: [] });
  }

  clearFilters(): void {
    this.applyFilters({ ...NO_FILTERS, order: this.filters().order });
  }
}
