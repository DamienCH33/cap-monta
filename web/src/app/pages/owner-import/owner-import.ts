import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, DestroyRef, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Subscription } from 'rxjs';

import { PETS_POLICIES } from '../../core/models/accommodation';
import {
  AssistantStatus,
  ListingImportView,
  otherErrors,
  rangeRows,
  RangeRow,
  rangesPayload,
  RateRow,
  rateRows,
  ratesPayload,
  rowErrors,
  Violation,
} from '../../core/models/listing-import';
import { DistrictOption, ownerTitle } from '../../core/models/owner-accommodation';
import { AMENITIES, AMENITY_GROUPS } from '../../core/models/search-filters';
import { ApplyPayload, ListingImportService } from '../../core/services/listing-import';
import { OwnerAccommodationService } from '../../core/services/owner-accommodation';
import { OwnerFlash } from '../../core/services/owner-flash';
import { SeoService } from '../../core/services/seo';

type Step = 'paste' | 'reading' | 'check' | 'failed';

/** Le formulaire du logement, pré-rempli par la lecture. */
interface ListingDraft {
  resort: string;
  type: string;
  capacity: number | null;
  bedrooms: number | null;
  surface: number | null;
  district: string;
  amenities: string[];
  petsPolicy: string;
  description: string;
}

export const MIN_TEXT = 30;
export const MAX_TEXT = 12000;

/**
 * « Importer depuis mon annonce » : le propriétaire colle le texte de l'annonce qu'il publie
 * déjà ailleurs, l'assistant le lit (dans le worker, ADR 027), puis il vérifie tout avant que
 * quoi que ce soit ne soit enregistré. Rien n'est publié ici : un nouveau logement part en
 * brouillon, à compléter avec ses photos.
 *
 * ?logement=slug : remplir un logement existant (tarifs et dates prises seulement).
 * ?lecture=id    : reprendre une lecture (après un rechargement, ou en revenant plus tard).
 */
/** Un point qui parle de dates louées, dans les quatre langues (question ou ligne citée). */
const BOOKED =
  /loué|indisponible|réserv|complet|unavailable|booked|rented|vermietet|belegt|nicht verfügbar|verhuurd|bezet|niet-beschikbaar/iu;

@Component({
  selector: 'cm-owner-import',
  imports: [FormsModule, RouterLink],
  templateUrl: './owner-import.html',
  styleUrl: './owner-import.scss',
})
export class OwnerImport {
  private readonly service = inject(ListingImportService);
  private readonly accommodations = inject(OwnerAccommodationService);
  private readonly router = inject(Router);
  private readonly flash = inject(OwnerFlash);
  private readonly destroyRef = inject(DestroyRef);
  private polling: Subscription | null = null;

  private readonly params = inject(ActivatedRoute).snapshot.queryParamMap;
  /** Le logement à remplir ; null : un nouveau brouillon. */
  readonly target = this.params.get('logement');

  readonly step = signal<Step>('paste');
  readonly assistant = signal<AssistantStatus | null>(null);
  readonly targetTitle = signal<string | null>(null);
  readonly districts = signal<DistrictOption[]>([]);

  readonly text = signal('');
  readonly sending = signal(false);
  readonly error = signal<string | null>(null);
  readonly view = signal<ListingImportView | null>(null);

  readonly listing = signal<ListingDraft | null>(null);
  readonly rates = signal<RateRow[]>([]);
  readonly ranges = signal<RangeRow[]>([]);
  readonly violations = signal<Violation[]>([]);
  readonly saving = signal(false);
  /** Déjà enregistrée : le logement à ouvrir. */
  readonly appliedTo = signal<string | null>(null);

  readonly minText = MIN_TEXT;
  readonly maxText = MAX_TEXT;
  readonly types = [
    { value: 'mobile_home', label: $localize`:@@owner.import.type-mobile-home:Mobil-home` },
    { value: 'bungalow', label: $localize`:@@owner.import.type-bungalow:Bungalow` },
    { value: 'caravan', label: $localize`:@@owner.import.type-caravan:Caravane` },
    { value: 'chalet', label: $localize`:@@owner.import.type-chalet:Chalet` },
    { value: 'studio', label: $localize`:@@owner.import.type-studio:Studio` },
  ];
  readonly petsPolicies = PETS_POLICIES;
  readonly amenityGroups = AMENITY_GROUPS.map((group) => ({
    ...group,
    options: AMENITIES.filter((amenity) => amenity.group === group.key),
  }));

  readonly length = computed(() => this.text().trim().length);
  readonly canSend = computed(
    () => this.length() >= MIN_TEXT && this.length() <= MAX_TEXT && !this.sending(),
  );
  readonly proposal = computed(() => this.view()?.proposal ?? null);
  readonly resortDistricts = computed(() =>
    this.districts().filter((district) => district.resort === this.listing()?.resort),
  );
  /** Écrits dans l'annonce et toujours pas cochés : la liste se vide au fil des coches. */
  readonly amenitiesToConfirm = computed(() => {
    const ticked = this.listing()?.amenities ?? [];
    const written = this.proposal()?.listing.amenitiesToConfirm ?? [];

    return AMENITIES.filter(({ key }) => written.includes(key) && !ticked.includes(key)).map(
      ({ label }) => label,
    );
  });
  readonly rateErrors = computed(() => rowErrors(this.violations(), 'periods', this.rates()));
  readonly rangeErrors = computed(() => rowErrors(this.violations(), 'unavailable', this.ranges()));
  readonly generalErrors = computed(() => otherErrors(this.violations()));
  readonly keptRates = computed(() => this.rates().filter((row) => row.keep).length);
  readonly keptRanges = computed(() => this.ranges().filter((row) => row.keep).length);

  readonly resorts = [
    { value: 'chm', label: 'CHM Montalivet' },
    { value: 'euronat', label: 'Euronat' },
  ];

  /**
   * Ce qu'il faut encore remplir pour créer le brouillon : les champs obligatoires du formulaire
   * du logement. Vide quand on complète un logement existant (seuls tarifs et dates partent).
   */
  readonly missing = computed(() => {
    const draft = this.listing();
    if (null !== this.target || null === draft) {
      return [];
    }

    return [
      '' === draft.resort ? $localize`:@@owner.import.missing-resort:le domaine` : null,
      '' === draft.type ? $localize`:@@owner.import.missing-type:le type` : null,
      null === draft.capacity ? $localize`:@@owner.import.missing-capacity:la capacité` : null,
      null === draft.bedrooms
        ? $localize`:@@owner.import.missing-bedrooms:le nombre de chambres`
        : null,
    ].filter((label): label is string => null !== label);
  });

  /** Sur grand écran, le texte d'origine reste ouvert à côté du formulaire. */
  readonly wide = signal(
    'undefined' !== typeof window && window.matchMedia?.('(min-width: 64rem)').matches === true,
  );

  constructor() {
    inject(SeoService).apply({
      title: $localize`:@@owner.import.seo-title:Importer mon annonce`,
      description: $localize`:@@owner.import.seo-description:Remplissez votre annonce à partir du texte que vous publiez déjà.`,
      path: '/mon-espace/importer',
      noindex: true,
    });

    this.service.assistant().subscribe({
      next: (status) => this.assistant.set(status),
      error: () => this.assistant.set({ available: false, reason: null, until: null }),
    });
    this.accommodations.districts().subscribe({
      next: (list) => this.districts.set(list),
      error: () => this.districts.set([]),
    });

    if (null !== this.target) {
      this.accommodations.get(this.target).subscribe({
        next: (item) => this.targetTitle.set(ownerTitle(item)),
        error: () =>
          this.error.set(
            $localize`:@@owner.import.target-not-found:Ce logement est introuvable dans votre espace.`,
          ),
      });
    }

    const reading = this.params.get('lecture');
    if (null !== reading) {
      this.step.set('reading');
      this.follow(reading);
    }
  }

  read(): void {
    if (!this.canSend()) {
      return;
    }

    this.sending.set(true);
    this.error.set(null);
    this.service.create(this.text().trim()).subscribe({
      next: (view) => {
        this.sending.set(false);
        // L'adresse garde la lecture : un rechargement ou un retour plus tard la retrouve.
        void this.router.navigate([], {
          queryParams: { lecture: view.id },
          queryParamsHandling: 'merge',
          replaceUrl: true,
        });
        this.show(view);
        if ('pending' === view.status) {
          this.follow(view.id);
        }
      },
      error: (error: HttpErrorResponse) => {
        this.sending.set(false);
        this.error.set(
          errorMessage(error, $localize`:@@owner.import.send-failed:L’envoi a échoué. Réessayez.`),
        );
      },
    });
  }

  /** Recommencer avec un autre texte : la lecture en cours n'est pas perdue, elle reste en base. */
  restart(): void {
    this.polling?.unsubscribe();
    this.view.set(null);
    this.violations.set([]);
    this.error.set(null);
    this.step.set('paste');
    void this.router.navigate([], {
      queryParams: { lecture: null },
      queryParamsHandling: 'merge',
      replaceUrl: true,
    });
  }

  patchListing(changes: Partial<ListingDraft>): void {
    this.listing.update((draft) => (null === draft ? null : { ...draft, ...changes }));
  }

  toggleAmenity(key: string, checked: boolean): void {
    const current = this.listing()?.amenities ?? [];
    this.patchListing({
      amenities: checked ? [...new Set([...current, key])] : current.filter((a) => a !== key),
    });
  }

  patchRate(index: number, changes: Partial<RateRow>): void {
    this.rates.update((rows) =>
      rows.map((row, i) => {
        if (i !== index) {
          return row;
        }
        const next = { ...row, ...changes };
        // Une ligne proposée décochée faute de dates se coche d'elle-même une fois complétée.
        const completed =
          ('start' in changes || 'end' in changes) &&
          '' !== next.start &&
          '' !== next.end &&
          (null !== next.weekly || null !== next.nightly);

        return completed && !row.keep ? { ...next, keep: true } : next;
      }),
    );
  }

  /** Un stepper − / + comme sur le formulaire du logement ; vide → la valeur de départ. */
  nudge(field: 'capacity' | 'bedrooms', delta: number): void {
    const limits = { capacity: [1, 12], bedrooms: [0, 6] }[field];
    const current = this.listing()?.[field] ?? null;
    const value = null === current ? ('capacity' === field ? 4 : 2) : current + delta;
    this.patchListing({ [field]: Math.min(limits[1], Math.max(limits[0], value)) });
  }

  addRate(): void {
    this.rates.update((rows) => [
      ...rows,
      {
        label: $localize`:@@owner.import.new-period:Nouvelle période`,
        keep: true,
        start: '',
        end: '',
        weekly: null,
        nightly: null,
        minimumNights: 1,
        saturdayArrival: false,
        hints: [],
      },
    ]);
  }

  addRange(): void {
    this.ranges.update((rows) => [...rows, { keep: true, start: '', end: '', hint: null }]);
  }

  /** Le point à vérifier mène à la ligne dont il parle, sinon à la section des tarifs. */
  goTo(question: string): void {
    const row = this.rates().findIndex((rate) => question.includes(`« ${rate.label} »`));
    const target =
      row >= 0 ? `rate-${row}` : BOOKED.test(question) ? 'ranges-title' : 'rates-title';
    document.getElementById(target)?.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }

  patchRange(index: number, changes: Partial<RangeRow>): void {
    this.ranges.update((rows) =>
      rows.map((row, i) => (i === index ? { ...row, ...changes } : row)),
    );
  }

  save(): void {
    const view = this.view();
    const listing = this.listing();

    if (null === view || null === listing) {
      return;
    }

    const payload: ApplyPayload = {
      periods: ratesPayload(this.rates()),
      unavailable: rangesPayload(this.ranges()),
    };
    if (null !== this.target) {
      payload.slug = this.target;
    } else {
      payload.accommodation = {
        ...listing,
        district: '' === listing.district ? null : listing.district,
      };
    }

    this.saving.set(true);
    this.violations.set([]);
    this.error.set(null);

    this.service.apply(view.id, payload).subscribe({
      next: ({ slug, created }) => {
        this.saving.set(false);
        this.flash.set({
          slug,
          tone: 'ok',
          message: created
            ? $localize`:@@owner.import.created:Brouillon créé à partir de votre annonce. Ajoutez vos photos, relisez, puis publiez.`
            : $localize`:@@owner.import.added:Tarifs et dates prises ajoutés depuis votre annonce.`,
        });
        void this.router.navigate(
          created
            ? ['/mon-espace/logements', slug, 'modifier']
            : ['/mon-espace/logements', slug, 'tarifs'],
        );
      },
      error: (error: HttpErrorResponse) => {
        this.saving.set(false);
        const body = error.error as { violations?: Violation[]; slug?: string } | null;
        if (409 === error.status && body?.slug) {
          this.appliedTo.set(body.slug);
        }
        this.violations.set(body?.violations ?? []);
        this.error.set(
          errorMessage(
            error,
            $localize`:@@owner.import.save-failed:L’enregistrement a échoué. Réessayez.`,
          ),
        );
      },
    });
  }

  /** L'adresse du logement déjà rempli par cette lecture. */
  appliedLink(slug: string): string[] {
    return ['/mon-espace/logements', slug, 'modifier'];
  }

  private follow(id: string): void {
    this.polling?.unsubscribe();
    this.polling = this.service
      .watch(id)
      .pipe(takeUntilDestroyed(this.destroyRef))
      .subscribe({
        next: (view) => this.show(view),
        error: () => {
          this.step.set('paste');
          this.error.set(
            $localize`:@@owner.import.reading-not-found:Cette lecture est introuvable. Collez de nouveau votre annonce.`,
          );
        },
      });
  }

  private show(view: ListingImportView): void {
    this.view.set(view);
    this.text.set(view.text);
    this.appliedTo.set(view.appliedTo);

    if ('pending' === view.status) {
      this.step.set('reading');
    } else if ('failed' === view.status || null === view.proposal) {
      this.step.set('failed');
    } else if (this.step() !== 'check') {
      this.fill(view);
      this.step.set('check');
    }
  }

  private fill(view: ListingImportView): void {
    const proposal = view.proposal;
    if (null === proposal) {
      return;
    }

    const listing = proposal.listing;
    this.listing.set({
      resort: listing.resort ?? '',
      type: listing.type ?? '',
      capacity: listing.capacity,
      bedrooms: listing.bedrooms,
      surface: listing.surface,
      district: listing.district ?? '',
      amenities: listing.amenities,
      // Pas écrit dans l'annonce : la règle par défaut du site, que le propriétaire peut changer.
      petsPolicy: listing.petsPolicy ?? 'on_request',
      description: listing.description,
    });
    this.rates.set(rateRows(proposal.periods));
    this.ranges.set(rangeRows(proposal.unavailable));
  }
}

/** Les refus de l'API (application/problem+json) portent « detail », et des violations. */
function errorMessage(error: HttpErrorResponse, fallback: string): string {
  if (0 === error.status) {
    return $localize`:@@owner.import.offline:Connexion impossible. Vérifiez votre connexion et réessayez.`;
  }
  if (503 === error.status) {
    return $localize`:@@owner.import.paused:L’assistant est en pause pour le moment. Réessayez plus tard, ou remplissez le formulaire vous-même.`;
  }

  const body = error.error as { detail?: string; violations?: Violation[] } | null;

  return body?.detail ?? body?.violations?.[0]?.message ?? fallback;
}
