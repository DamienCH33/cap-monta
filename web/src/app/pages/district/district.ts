import { Component, computed, inject, OnInit, signal } from '@angular/core';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { catchError, combineLatest, map, of, switchMap } from 'rxjs';

import { environment } from '../../../environments/environment';
import { Accommodation } from '../../core/models/accommodation';
import { District, DISTRICT_AREAS, DistrictArea } from '../../core/models/district';
import { DISTRICT_TEXTS } from '../../core/models/district-texts';
import { byProximity, districtFacts } from '../../core/models/district-summary';
import { AccommodationService } from '../../core/services/accommodation';
import { DistrictService } from '../../core/services/district';
import { SeoService } from '../../core/services/seo';
import { AccommodationCard } from '../../shared/accommodation-card/accommodation-card';
import { ResortLink } from '../../shared/resort-link/resort-link';
import { Pagination } from '../../shared/pagination/pagination';
import { HttpStatus } from '../../core/services/http-status';
import { SITE_PHOTOS } from '../../core/site-photos';
import { currentLang, currentLangOption } from '../../core/i18n/lang';
import { euros } from '../../core/models/stay-terms';
import { SitePhoto } from '../../shared/site-photo/site-photo';

/**
 * Les points forts des secteurs d'Euronat arrivent de l'API en français (EuronatDistricts) :
 * traduits ici. Un point inconnu (ajouté côté API) s'affiche tel quel.
 */
const HIGHLIGHTS: Record<string, string> = {
  'Côté plage': $localize`:@@district.highlight.beach-side:Côté plage`,
  'Accès direct à la plage Nord': $localize`:@@district.highlight.north-beach:Accès direct à la plage Nord`,
  'La plage Sud à quelques pas': $localize`:@@district.highlight.south-beach:La plage Sud à quelques pas`,
  'Côté village': $localize`:@@district.highlight.village-side:Côté village`,
  'Près des commerces': $localize`:@@district.highlight.shops:Près des commerces`,
  "Près de l'accueil": $localize`:@@district.highlight.reception:Près de l'accueil`,
  'Zone des mobil-homes': $localize`:@@district.highlight.mobile-homes:Zone des mobil-homes`,
};

/** « Au cœur du domaine » dans une phrase ; l'allemand garde ses majuscules (Im Herzen des Geländes). */
function inSentence(label: string): string {
  return 'de' === currentLang() ? label : label.toLowerCase();
}

/** Les trois zones du plan du CHM, avec les mots de l'accueil. */
const AREA_TEXTS: Record<DistrictArea, string> = {
  dunes: $localize`:@@district.area-text.dunes:Côté océan : les dunes et la plage sont à pied.`,
  central: $localize`:@@district.area-text.central:Au cœur du CHM, près des commerces, des piscines et des thermes.`,
  roadside: $localize`:@@district.area-text.roadside:Du côté de l'avenue, au calme sous les pins.`,
};

/** En dessous, la page propose aussi des logements d'autres quartiers. */
const FEW_LISTINGS = 3;

@Component({
  selector: 'cm-district',
  imports: [AccommodationCard, Pagination, ResortLink, RouterLink, SitePhoto],
  templateUrl: './district.html',
  styleUrl: './district.scss',
})
export class DistrictPage implements OnInit {
  highlight(point: string): string {
    return HIGHLIGHTS[point] ?? point;
  }

  readonly euros = euros;

  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly districtApi = inject(DistrictService);
  private readonly accommodations = inject(AccommodationService);
  private readonly seo = inject(SeoService);

  readonly district = signal<District | null>(null);
  readonly missing = signal(false);
  /** L'API ne répond pas : ce n'est pas un quartier introuvable, c'est une panne passagère. */
  readonly unavailable = signal(false);
  private readonly httpStatus = inject(HttpStatus);
  readonly results = signal<Accommodation[]>([]);
  readonly total = signal(0);
  readonly page = signal(1);
  readonly totalPages = signal(1);

  /** Le portrait du quartier d'après ses annonces, seulement quand la page les a toutes. */
  readonly facts = computed(() => (1 === this.totalPages() ? districtFacts(this.results()) : []));

  /** Le texte du quartier, sinon celui de sa zone. Rien si un texte a été écrit en base (intro). */
  readonly presentation = computed(() => {
    const district = this.district();

    if (null === district || district.intro) {
      return null;
    }

    return DISTRICT_TEXTS[district.slug] ?? (district.area ? AREA_TEXTS[district.area] : null);
  });

  readonly elsewhereTitle = computed(() =>
    'euronat' === this.district()?.resort
      ? $localize`:@@district.elsewhere-euronat:D'autres logements à Euronat`
      : $localize`:@@district.elsewhere-chm:D'autres logements au CHM Montalivet`,
  );

  /** Peu ou pas de logement ici : ceux de la même zone, puis du même domaine. */
  readonly elsewhere = signal<Accommodation[]>([]);

  private readonly allDistricts = signal<District[]>([]);

  readonly area = computed(
    () => DISTRICT_AREAS.find((area) => area.key === this.district()?.area) ?? null,
  );

  /** La photo de la zone (dunes, cœur du domaine, avenue), si elle a été ajoutée. */
  readonly areaPhoto = computed(() => {
    const zone = this.area();

    return zone && SITE_PHOTOS[zone.key] ? zone.key : null;
  });

  /** Des quartiers comparables, pas mitoyens : le plan ne nous donne pas l'adjacence réelle. */
  readonly neighbours = computed(() => {
    const current = this.district();

    if (null === current) {
      return [];
    }

    const others = this.allDistricts().filter(
      (district) =>
        district.slug !== current.slug &&
        district.resort === current.resort &&
        district.accommodationCount > 0,
    );

    // Sans zone établie (Pins, Californie), on propose simplement d'autres quartiers du domaine.
    const sameArea = null === current.area ? [] : others.filter((d) => d.area === current.area);

    return (sameArea.length > 0 ? sameArea : others).slice(0, 6);
  });

  readonly neighboursTitle = computed(() => {
    const zone = this.area();

    if (null === zone) {
      return $localize`:@@district.others:Autres quartiers du domaine`;
    }

    return $localize`:@@district.others-in:Autres quartiers ${inSentence(zone.label)}:zone:`;
  });

  /**
   * Un bouton et pas un lien : chaque page de quartier donnait à Google une adresse
   * « /recherche?quartier=… » de plus à lire, pour la même page de recherche.
   */
  searchHere(district: District): void {
    void this.router.navigate(['/recherche'], { queryParams: { quartier: district.slug } });
  }

  ngOnInit(): void {
    this.districtApi.list().subscribe((districts) => this.allDistricts.set(districts));

    // Le slug vient de l'adresse, la page des paramètres : les deux doivent déclencher un rechargement.
    combineLatest([this.route.paramMap, this.route.queryParamMap])
      .pipe(
        map(([params, query]) => ({
          slug: params.get('slug') ?? '',
          page: Number(query.get('page')) || 1,
        })),
        switchMap(({ slug, page }) =>
          this.districtApi.get(slug).pipe(
            switchMap((district) =>
              this.accommodations
                .searchPage({ districts: [district.slug], page })
                .pipe(map((found) => ({ district, found }))),
            ),
            // Slug inconnu (404) ou API injoignable (autre chose) : jamais une page vide.
            catchError((error: { status?: number }) =>
              of(404 === error?.status ? null : ('down' as const)),
            ),
          ),
        ),
      )
      .subscribe((result) => {
        this.missing.set(null === result);
        this.unavailable.set('down' === result);

        if ('down' === result) {
          // 503 et pas 404 : Google réessaie plus tard au lieu de retirer le quartier.
          this.httpStatus.set(503);
          this.seo.noindex();
          this.district.set(null);

          return;
        }

        if (null === result) {
          this.httpStatus.set(404);
          this.seo.apply({
            title: $localize`:@@seo.district.missing-title:Quartier introuvable`,
            description: $localize`:@@seo.district.missing-description:Ce quartier n’existe pas ou n’est pas encore référencé. Voir tous les logements disponibles.`,
            path: '/recherche',
            noindex: true,
          });
        }

        if (null === result) {
          this.district.set(null);
          this.results.set([]);

          return;
        }

        this.district.set(result.district);
        this.results.set(result.found.items);
        this.total.set(result.found.total);
        this.page.set(result.found.page);
        this.totalPages.set(result.found.totalPages);
        this.applySeo(result.district, result.found.total);
        this.loadElsewhere(result.district, result.found.total);
      });
  }

  private loadElsewhere(district: District, total: number): void {
    this.elsewhere.set([]);

    if (total >= FEW_LISTINGS) {
      return;
    }

    this.accommodations
      .search({ resort: district.resort })
      .pipe(catchError(() => of([] as Accommodation[])))
      .subscribe((found) =>
        this.elsewhere.set(
          byProximity(
            found.filter((home) => home.districtSlug !== district.slug),
            { districtSlug: null, area: district.area },
          ).slice(0, 3),
        ),
      );
  }

  private applySeo(district: District, total: number): void {
    const area = DISTRICT_AREAS.find((item) => item.key === district.area);
    const resort = 'euronat' === district.resort ? 'Euronat' : 'CHM Montalivet';
    const count =
      1 === total
        ? $localize`:@@count.listing.one:1 logement`
        : $localize`:@@count.listing.other:${total}:count: logements`;

    this.seo.apply({
      title: $localize`:@@seo.district.title:Location dans le quartier ${district.name}:name: — ${resort}:resort:`,
      description: $localize`:@@seo.district.description:${count}:count: à louer dans le quartier ${district.name}:name: (${resort}:resort:)${area ? `, ${inSentence(area.label)}` : ''}:area:. Calendriers tenus à jour par les propriétaires, réponse sous 72 heures.`,
      path: `/quartier/${district.slug}`,
      // Un quartier sans logement n'a rien à proposer à Google : page pauvre, qui fait baisser
      // l'estime du site entier (« Explorée, actuellement non indexée »). Indexée dès la 1re annonce.
      noindex: 0 === total,
    });

    const prefix = currentLangOption().prefix;
    this.seo.setJsonLd({
      '@context': 'https://schema.org',
      '@type': 'BreadcrumbList',
      itemListElement: [
        {
          '@type': 'ListItem',
          position: 1,
          name: $localize`:@@crumbs.home:Accueil`,
          item: `${environment.siteUrl}${prefix}/`,
        },
        {
          '@type': 'ListItem',
          position: 2,
          name: $localize`:@@header.search:Rechercher`,
          item: `${environment.siteUrl}${prefix}/recherche`,
        },
        {
          '@type': 'ListItem',
          position: 3,
          name: district.name,
          item: `${environment.siteUrl}${prefix}/quartier/${district.slug}`,
        },
      ],
    });
  }
}
