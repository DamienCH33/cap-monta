import { DatePipe } from '@angular/common';
import { HttpErrorResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { toSignal } from '@angular/core/rxjs-interop';
import { catchError, map, Observable, of } from 'rxjs';

import { apiErrorMessage } from '../../core/http/api-error';
import { typeLabel } from '../../core/models/accommodation';
import { OwnerAccommodation } from '../../core/models/owner-accommodation';
import {
  byYear,
  nextPeriodDates,
  OwnerRates as Rates,
  RatePeriod,
  toCents,
  toEuros,
} from '../../core/models/owner-rates';
import { AuthService } from '../../core/services/auth';
import { ListingImportService } from '../../core/services/listing-import';
import { OwnerAccommodationService } from '../../core/services/owner-accommodation';
import { OwnerFlash } from '../../core/services/owner-flash';
import { OwnerRatesService } from '../../core/services/owner-rates';
import { SeoService } from '../../core/services/seo';
import { TermsNotice } from '../owner-home/terms-notice/terms-notice';

/** Le formulaire d'une période, en euros : ce que le propriétaire tape. */
interface Draft {
  /** null : nouvelle période. */
  id: string | null;
  start: string;
  end: string;
  weekly: number | null;
  nightly: number | null;
  minimumNights: number;
  saturdayArrival: boolean;
}

/**
 * La grille tarifaire d'un logement, saison par saison. Une période = des dates, un prix à la
 * semaine et/ou à la nuit, un minimum de nuits (bloquant) et la préférence du samedi
 * (indicative). « Reprendre les tarifs de l'an dernier » recopie une saison en un clic.
 */
@Component({
  selector: 'cm-owner-rates',
  imports: [DatePipe, FormsModule, RouterLink, TermsNotice],
  templateUrl: './owner-rates.html',
  styleUrl: './owner-rates.scss',
})
export class OwnerRates {
  private readonly service = inject(OwnerRatesService);
  private readonly auth = inject(AuthService);
  private readonly accommodations = inject(OwnerAccommodationService);
  private readonly flash = inject(OwnerFlash);
  private readonly router = inject(Router);

  readonly slug = inject(ActivatedRoute).snapshot.paramMap.get('slug') ?? '';

  readonly rates = signal<Rates | null>(null);
  private readonly listing = signal<OwnerAccommodation | null>(null);

  readonly title = computed(() => {
    const item = this.listing();

    return null === item
      ? ''
      : `${typeLabel(item.type)} · ${item.district ?? ('chm' === item.resort ? 'CHM Montalivet' : 'Euronat')}`;
  });

  /** Brouillon ou annonce retirée : avec un tarif à venir, on peut la publier d'ici. */
  readonly offline = computed(() => 'published' !== (this.listing()?.status ?? 'published'));

  readonly loadFailed = signal(false);
  readonly draft = signal<Draft | null>(null);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly confirmDelete = signal<string | null>(null);
  readonly showPast = signal(false);

  readonly upcoming = computed(() => byYear((this.rates()?.periods ?? []).filter((p) => !p.past)));
  readonly past = computed(() => (this.rates()?.periods ?? []).filter((p) => p.past));

  /** La copie n'a de sens que si l'année cible n'a encore aucun tarif. */
  readonly copy = computed(() => this.rates()?.copySuggestion ?? null);

  readonly toEuros = toEuros;

  /** « Importer depuis mon annonce » : seulement si l'assistant peut lire tout de suite. */
  readonly assistantAvailable = toSignal(
    inject(ListingImportService)
      .assistant()
      .pipe(
        map((status) => status.available),
        catchError(() => of(false)),
      ),
    { initialValue: false },
  );

  constructor() {
    inject(SeoService).apply({
      title: $localize`:@@owner.rates.title:Tarifs`,
      description: $localize`:@@owner.rates.seo-description:Vos tarifs par période.`,
      path: '/mon-espace/logements',
      noindex: true,
    });

    this.accommodations.get(this.slug).subscribe({
      next: (item) => this.listing.set(item),
      error: () => undefined,
    });

    // Arrivée depuis l'import (« tarifs ajoutés ») ou le formulaire (« ajoutez un tarif »).
    const flash = this.flash.take();
    if (flash?.slug === this.slug) {
      this.notice.set(flash.message);
    }

    this.service.get(this.slug).subscribe({
      next: (rates) => this.rates.set(rates),
      error: () => this.loadFailed.set(true),
    });
  }

  add(): void {
    const rates = this.rates();

    if (null === rates) {
      return;
    }

    const dates = nextPeriodDates(rates.periods, rates.today);
    this.open({
      id: null,
      ...dates,
      weekly: null,
      nightly: null,
      minimumNights: 1,
      saturdayArrival: false,
    });
  }

  edit(period: RatePeriod): void {
    this.open({
      id: period.id,
      start: period.start,
      end: period.end,
      weekly: toEuros(period.weeklyPrice),
      nightly: toEuros(period.nightlyPrice),
      minimumNights: period.minimumNights,
      saturdayArrival: period.saturdayArrival,
    });
  }

  /** Prix d'une nuit déduit de la semaine, en euros : la règle de PriceCalculator côté API. */
  nightlyEuros(weekly: number): number {
    return Math.round(weekly / 7);
  }

  patch(changes: Partial<Draft>): void {
    this.draft.update((draft) => (null === draft ? null : { ...draft, ...changes }));
  }

  cancel(): void {
    this.draft.set(null);
    this.error.set(null);
  }

  save(): void {
    const draft = this.draft();

    if (null === draft) {
      return;
    }

    const input = {
      start: draft.start,
      end: draft.end,
      weeklyPrice: toCents(draft.weekly),
      nightlyPrice: toCents(draft.nightly),
      minimumNights: Number(draft.minimumNights),
      saturdayArrival: draft.saturdayArrival,
    };

    // Rien à envoyer : on le dit ici plutôt que d'attendre le refus de l'API.
    if (null === input.weeklyPrice && null === input.nightlyPrice) {
      this.error.set(
        $localize`:@@owner.rates.price-required:Indiquez au moins un prix : à la semaine ou à la nuit.`,
      );

      return;
    }

    const request =
      null === draft.id
        ? this.service.create(this.slug, input)
        : this.service.update(this.slug, draft.id, input);

    this.run(request, () => {
      this.draft.set(null);
      this.notice.set(
        null !== draft.id
          ? $localize`:@@owner.rates.notice-updated:Période modifiée.`
          : this.offline()
            ? $localize`:@@owner.rates.notice-added-offline:Période ajoutée.`
            : $localize`:@@owner.rates.notice-added:Période ajoutée : elle apparaît déjà sur votre annonce.`,
      );
    });
  }

  remove(period: RatePeriod): void {
    this.run(this.service.remove(this.slug, period.id), () => {
      this.confirmDelete.set(null);
      this.notice.set(
        $localize`:@@owner.rates.notice-removed:Période supprimée. Sur ces dates, les demandes arriveront avec un prix « à convenir ».`,
      );
    });
  }

  copyYear(from: number, to: number): void {
    this.run(this.service.copy(this.slug, from), (rates) => {
      const copied = rates.copied ?? 0;
      const skipped = rates.skipped ?? 0;
      const done =
        1 === copied
          ? $localize`:@@owner.rates.copy-done-one:1 période de ${from}:fromYear: recopiée sur ${to}:toYear:, aux mêmes jours de la semaine. Ajustez les prix si besoin.`
          : $localize`:@@owner.rates.copy-done-other:${copied}:count: périodes de ${from}:fromYear: recopiées sur ${to}:toYear:, aux mêmes jours de la semaine. Ajustez les prix si besoin.`;
      const ignored =
        1 === skipped
          ? $localize`:@@owner.rates.copy-skipped-one:1 ignorée (déjà couverte ou passée).`
          : $localize`:@@owner.rates.copy-skipped-other:${skipped}:count: ignorées (déjà couvertes ou passées).`;
      this.notice.set(
        0 === copied
          ? $localize`:@@owner.rates.copy-none:Rien à recopier : les dates de ${to}:toYear: sont déjà couvertes.`
          : done + (skipped ? ` ${ignored}` : ''),
      );
    });
  }

  /** Les conditions ont changé : on les accepte ici, et l'annonce part en ligne. */
  readonly termsAsked = signal(false);

  /** Le dernier pas quand il ne manquait que le tarif. */
  publish(): void {
    if (this.auth.mustAcceptTerms()) {
      this.termsAsked.set(true);

      return;
    }

    this.termsAsked.set(false);
    this.saving.set(true);
    this.error.set(null);
    this.notice.set(null);

    this.accommodations.publish(this.slug).subscribe({
      next: () => {
        this.flash.set({
          slug: this.slug,
          message: $localize`:@@owner.listings.success-published:Votre annonce est en ligne.`,
          tone: 'ok',
        });
        void this.router.navigate(['/mon-espace/logements']);
      },
      error: (error: HttpErrorResponse) => {
        this.saving.set(false);
        this.error.set(
          apiErrorMessage(
            error,
            $localize`:@@owner.listings.action-failed:L'opération n'a pas abouti. Réessayez.`,
          ),
        );
      },
    });
  }

  private open(draft: Draft): void {
    this.draft.set(draft);
    this.error.set(null);
    this.notice.set(null);
    this.confirmDelete.set(null);
  }

  private run(request: Observable<Rates>, done: (rates: Rates) => void): void {
    this.saving.set(true);
    this.error.set(null);

    request.subscribe({
      next: (rates) => {
        this.rates.set(rates);
        this.saving.set(false);
        done(rates);
      },
      error: (error: HttpErrorResponse) => {
        this.saving.set(false);
        this.error.set(
          apiErrorMessage(
            error,
            $localize`:@@owner.rates.save-failed:L’enregistrement a échoué. Réessayez.`,
          ),
        );
      },
    });
  }
}
