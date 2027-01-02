import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, effect, inject, OnInit, signal } from '@angular/core';
import { ActivatedRoute, convertToParamMap, Params, RouterLink } from '@angular/router';
import { catchError, map, of, switchMap, tap } from 'rxjs';

import { CmDate } from '../../shared/cm-date/cm-date';
import {
  Accommodation,
  homeTitle,
  nightlyFromWeek,
  petsPolicyLabel,
  typeLabel,
} from '../../core/models/accommodation';
import { AMENITIES, amenityLabel } from '../../core/models/search-filters';
import { RESORT_PATHS } from '../../core/models/resort-paths';
import { byProximity } from '../../core/models/district-summary';
import { Availability, BusyPeriod } from '../../core/models/availability';
import { AccommodationService } from '../../core/services/accommodation';
import { LastSearch } from '../../core/services/last-search';
import { HttpStatus } from '../../core/services/http-status';
import { SeoService } from '../../core/services/seo';
import { Calendar } from '../../shared/calendar/calendar';
import { BookingForm } from './booking-form/booking-form';
import { environment } from '../../../environments/environment';
import { guestsFromQuery, travellerCount } from '../../core/models/guests';
import { euros, hasTerms, timeLabel } from '../../core/models/stay-terms';
import { currentLang, currentLangOption } from '../../core/i18n/lang';
import { FavoriteButton } from '../../shared/favorite-button/favorite-button';
import { ShareButton } from '../../shared/share-button/share-button';
import { Icon } from '../../shared/icon/icon';
import { AccommodationCard } from '../../shared/accommodation-card/accommodation-card';
import { ResortLink } from '../../shared/resort-link/resort-link';
import { NavigationOrigin } from '../../core/services/navigation-origin';
import { AuthService } from '../../core/services/auth';
import { OwnerAccommodationService } from '../../core/services/owner-accommodation';
import { PhotoGallery } from './photo-gallery/photo-gallery';
import { ReportListing } from './report-listing/report-listing';

@Component({
  selector: 'cm-accommodation',
  imports: [
    Icon,
    CmDate,
    FavoriteButton,
    ShareButton,
    RouterLink,
    Calendar,
    BookingForm,
    PhotoGallery,
    ReportListing,
    AccommodationCard,
    ResortLink,
  ],
  templateUrl: './accommodation.html',
  styleUrl: './accommodation.scss',
})
export class AccommodationPage implements OnInit {
  readonly euros = euros;
  readonly french = 'fr' === currentLang();

  /** La description reste celle du propriétaire, en français : un lien la fait traduire. */
  resortName(logement: Accommodation): string {
    return 'chm' === logement.resort ? 'CHM Montalivet' : 'Euronat';
  }

  /** Les deux domaines sont naturistes : dit sur chaque fiche, dans la langue de la page. */
  resortKind(logement: Accommodation): string {
    return 'chm' === logement.resort
      ? $localize`:@@resort.chm.kind:domaine naturiste`
      : $localize`:@@resort.euronat.kind:village naturiste`;
  }

  translateUrl(text: string): string {
    return `https://translate.google.com/?sl=fr&tl=${currentLang()}&op=translate&text=${encodeURIComponent(text.slice(0, 4000))}`;
  }
  readonly hasTerms = hasTerms;
  readonly timeLabel = timeLabel;

  /** Ouverte depuis « Voir l'annonce » dans Mes logements : le retour y ramène. */
  private readonly openedFromOwnerSpace = inject(NavigationOrigin).isFromOwnerSpace(
    inject(ActivatedRoute).snapshot.paramMap.get('slug'),
  );

  private readonly auth = inject(AuthService);
  private readonly ownerAccommodations = inject(OwnerAccommodationService);

  /**
   * L'annonce appartient à la personne connectée : on lui montre l'aperçu au lieu du formulaire
   * de demande. C'est l'API qui le dit (404 sur le logement d'un autre), pas le chemin suivi
   * pour arriver ici : déconnecté, ou connecté avec un autre compte, on voit la fiche publique.
   */
  readonly ownedByMe = signal(false);

  /** Le lien de retour ramène à Mes logements seulement pour son propriétaire. */
  readonly fromOwnerSpace = computed(() => this.openedFromOwnerSpace && this.ownedByMe());

  private readonly route = inject(ActivatedRoute);
  private readonly accommodations = inject(AccommodationService);
  private readonly seo = inject(SeoService);

  readonly accommodation = signal<Accommodation | null>(null);
  readonly notFound = signal(false);
  readonly unavailable = signal(false);
  private readonly httpStatus = inject(HttpStatus);
  readonly searchParams = signal<Params>({});
  readonly busy = signal<BusyPeriod[]>([]);
  /**
   * Trois autres logements du même domaine, libres aux dates cherchées s'il y en a : un visiteur
   * venu d'un lien Facebook sur une seule fiche repartait sans voir le reste du site.
   */
  readonly others = signal<Accommodation[]>([]);
  readonly othersForDates = computed(
    () => !!this.searchParams()['arrivee'] && !!this.searchParams()['depart'],
  );

  readonly initialArrival = computed(() => this.searchParams()['arrivee'] ?? '');
  readonly initialDeparture = computed(() => this.searchParams()['depart'] ?? '');
  readonly initialGuests = computed(() => {
    const guests = guestsFromQuery(convertToParamMap(this.searchParams()));

    // Arrivée directe sur la fiche, sans recherche : un adulte, pour afficher un devis tout de suite.
    return travellerCount(guests) > 0 ? guests : { ...guests, adults: 1 };
  });

  readonly homeTitle = homeTitle;
  readonly petsPolicyLabel = petsPolicyLabel;
  readonly amenityLabel = amenityLabel;
  readonly nightlyFromWeek = nightlyFromWeek;

  constructor() {
    effect((onCleanup) => {
      const slug = this.accommodation()?.slug;

      if (!slug || !this.auth.isLoggedIn()) {
        this.ownedByMe.set(false);

        return;
      }

      const check = this.ownerAccommodations.get(slug).subscribe({
        next: () => this.ownedByMe.set(true),
        error: () => this.ownedByMe.set(false),
      });
      onCleanup(() => check.unsubscribe());
    });
  }

  /** « Retour aux résultats » retrouve les filtres ; après un rechargement, dates et voyageurs. */
  private readonly lastSearch = inject(LastSearch).params;
  readonly backParams = computed(() => this.lastSearch ?? this.searchParams());
  readonly cameFromSearch = computed(
    () => null !== this.lastSearch || Object.keys(this.searchParams()).length > 0,
  );

  /** « Mobil-home 6 personnes, 3 chambres · Pins » : deux fiches d'un même quartier se distinguent. */
  heading(logement: Accommodation): string {
    const type = typeLabel(logement.type);
    const people = $localize`:@@seo.fiche.people:${logement.maxCapacity}:count: personnes`;

    const heading = $localize`:@@fiche.heading:${type}:type: ${people}:people:${this.rooms(logement)}:rooms:`;

    return [heading, logement.district].filter(Boolean).join(' · ');
  }

  /** « , 3 chambres », ou rien pour un logement sans chambre séparée. */
  private rooms(logement: Accommodation): string {
    if (logement.bedrooms < 1) {
      return '';
    }

    return `, ${
      1 === logement.bedrooms
        ? $localize`:@@seo.fiche.bedroom.one:${logement.bedrooms}:count: chambre`
        : $localize`:@@seo.fiche.bedroom.other:${logement.bedrooms}:count: chambres`
    }`;
  }

  /** « Mobil-home Europa » : le début du texte alternatif de chaque photo. */
  photoLabel(logement: Accommodation): string {
    return [typeLabel(logement.type), logement.district].filter(Boolean).join(' ');
  }

  ngOnInit(): void {
    this.route.queryParams.subscribe((params) => this.searchParams.set(params));

    // La même page sert d'une fiche à l'autre (lien « logement suivant », retour arrière) :
    // chaque slug repart d'un état propre, et une erreur n'arrête pas l'écoute de la route.
    this.route.paramMap
      .pipe(
        map((params) => params.get('slug') ?? ''),
        tap(() => {
          this.accommodation.set(null);
          this.notFound.set(false);
          this.unavailable.set(false);
        }),
        switchMap((slug) =>
          this.accommodations.getBySlug(slug).pipe(
            map((found) => ({ found, error: null as HttpErrorResponse | null })),
            catchError((error: HttpErrorResponse) => of({ found: null, error })),
          ),
        ),
      )
      .subscribe(({ found, error }) => {
        if (found) {
          this.accommodation.set(found);
          this.applySeo(found);
          this.loadOthers(found);

          return;
        }

        // 404 : le logement n'existe pas ou n'est plus en ligne. Autre chose : l'API ne
        // répond pas, la page doit le dire (503) au lieu de faire croire qu'il est supprimé.
        if (404 !== error?.status) {
          this.unavailable.set(true);
          this.httpStatus.set(503);
          this.seo.noindex();

          return;
        }

        this.notFound.set(true);
        this.httpStatus.set(404);
        this.seo.apply({
          title: $localize`:@@seo.fiche.missing-title:Logement introuvable`,
          description: $localize`:@@seo.fiche.missing-description:Ce logement n’est plus en ligne. Voir les autres logements disponibles.`,
          path: '/recherche',
          noindex: true,
        });
      });

    this.route.paramMap
      .pipe(
        switchMap((params) =>
          this.accommodations.getAvailability(params.get('slug') ?? '').pipe(
            map((availability: Availability) => availability.busy),
            catchError(() => of([])),
          ),
        ),
      )
      .subscribe((busy) => this.busy.set(busy));
  }

  private loadOthers(logement: Accommodation): void {
    this.others.set([]);
    const dated = this.othersForDates();
    const params = this.searchParams();

    this.accommodations
      .search({
        resort: logement.resort,
        ...(dated
          ? {
              arrival: params['arrivee'],
              departure: params['depart'],
              guests: travellerCount(this.initialGuests()),
            }
          : {}),
      })
      .pipe(catchError(() => of([] as Accommodation[])))
      .subscribe((found) =>
        this.others.set(
          byProximity(
            found.filter((other) => other.slug !== logement.slug),
            { districtSlug: logement.districtSlug, area: logement.districtArea },
          ).slice(0, 3),
        ),
      );
  }

  private applySeo(logement: Accommodation): void {
    const type = typeLabel(logement.type);
    const resort = this.resortName(logement);
    // « à Pins, CHM Montalivet », mais « à Euronat (Europe) » : un secteur d'Euronat porte le
    // nom d'un continent, « à Europe » ne se lit pas.
    const place = !logement.district
      ? resort
      : 'chm' === logement.resort
        ? `${logement.district}, ${resort}`
        : `${resort} (${logement.district})`;

    const facts = [
      1 >= logement.bedrooms
        ? $localize`:@@seo.fiche.bedroom.one:${logement.bedrooms}:count: chambre`
        : $localize`:@@seo.fiche.bedroom.other:${logement.bedrooms}:count: chambres`,
      $localize`:@@seo.fiche.people:${logement.maxCapacity}:count: personnes`,
      logement.surface ? `${logement.surface} m²` : null,
    ]
      .filter((fact) => null !== fact)
      .join(', ');

    const price = logement.priceFrom
      ? ' ' +
        $localize`:@@seo.fiche.price:À partir de ${euros(logement.priceFrom)}:price: la semaine.`
      : '';
    // Ce que les voyageurs filtrent, et ce qui distingue deux logements par ailleurs semblables.
    const labels = AMENITIES.filter(
      ({ key, filter }) => filter && logement.amenities.includes(key),
    ).map(({ label }) => label);
    const equipment = labels.length ? ` ${labels.join(' · ')}.` : '';
    // Avec un nom, les chambres laissent leur place : Google coupe les titres trop longs.
    const rooms = logement.name ? '' : this.rooms(logement);
    const kind = $localize`:@@seo.fiche.title:${type}:type: ${logement.maxCapacity}:count: pers.${rooms}:rooms: à ${place}:place:`;

    this.seo.apply({
      title: [logement.name, kind].filter(Boolean).join(' · '),
      bareTitle: true,
      description: $localize`:@@seo.fiche.description:${type}:type: à louer à ${place}:place:, ${this.resortKind(logement)}:kind: : ${facts}:facts:.${price + equipment}:price: Disponibilités à jour.`,
      path: `/logement/${logement.slug}`,
      // La couverture sert d'aperçu quand le lien est partagé (Facebook, WhatsApp…).
      image: logement.cover?.url,
    });

    const site = environment.siteUrl + currentLangOption().prefix;

    this.seo.setJsonLd({
      '@context': 'https://schema.org',
      '@graph': [
        {
          '@type': 'VacationRental',
          identifier: logement.slug,
          name: logement.name ?? kind,
          description: logement.description,
          url: `${site}/logement/${logement.slug}`,
          image: logement.photos.length ? logement.photos.map((photo) => photo.url) : undefined,
          ...this.priceData(logement),
          address: {
            '@type': 'PostalAddress',
            addressLocality:
              'chm' === logement.resort ? 'Vendays-Montalivet' : "Grayan-et-l'Hôpital",
            addressRegion: 'Gironde',
            addressCountry: 'FR',
          },
          containedInPlace: { '@type': 'Place', name: resort },
          // Google lit la taille et les équipements sur le logement contenu dans l'offre.
          containsPlace: {
            '@type': 'Accommodation',
            additionalType: 'EntirePlace',
            numberOfBedrooms: logement.bedrooms,
            occupancy: { '@type': 'QuantitativeValue', value: logement.maxCapacity },
            floorSize: logement.surface
              ? { '@type': 'QuantitativeValue', value: logement.surface, unitCode: 'MTK' }
              : undefined,
            amenityFeature: logement.amenities.map((amenity) => ({
              '@type': 'LocationFeatureSpecification',
              name: amenity,
              value: true,
            })),
          },
        },
        {
          '@type': 'BreadcrumbList',
          itemListElement: this.trail(logement, kind).map(({ name, path }, index) => ({
            '@type': 'ListItem',
            position: index + 1,
            name,
            item: `${site}${path}`,
          })),
        },
      ],
    });
  }

  /** Le prix le plus bas à la semaine, écrit pour Google ; rien quand aucun tarif n'est publié. */
  private priceData(logement: Accommodation): object {
    if (!logement.priceFrom) {
      return {};
    }

    return {
      priceRange: $localize`:@@seo.fiche.price:À partir de ${euros(logement.priceFrom)}:price: la semaine.`,
      makesOffer: {
        '@type': 'Offer',
        priceSpecification: {
          '@type': 'UnitPriceSpecification',
          minPrice: logement.priceFrom / 100,
          priceCurrency: 'EUR',
          unitCode: 'WEE',
        },
      },
    };
  }

  /**
   * « CHM Montalivet › Écureuils » à la place de l'adresse dans Google. Il en faut deux : sans
   * quartier, le logement est le second.
   */
  private trail(logement: Accommodation, kind: string): { name: string; path: string }[] {
    return [
      {
        name: this.resortName(logement),
        path: RESORT_PATHS['chm' === logement.resort ? 'chm' : 'euronat'],
      },
      logement.district && logement.districtSlug
        ? { name: logement.district, path: `/quartier/${logement.districtSlug}` }
        : { name: logement.name ?? kind, path: `/logement/${logement.slug}` },
    ];
  }

  /** Barre du bas sur téléphone : descend jusqu'au formulaire sans changer l'adresse. */
  scrollToRequest(event: Event): void {
    event.preventDefault();
    document.getElementById('demande')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}
