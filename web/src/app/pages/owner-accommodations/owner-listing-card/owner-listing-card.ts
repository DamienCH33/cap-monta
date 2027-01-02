import { ChangeDetectionStrategy, Component, computed, inject, input, output } from '@angular/core';
import { RouterLink } from '@angular/router';

import {
  AccommodationStatus,
  bedroomCount,
  OwnerAccommodation,
  ownerKind,
  ownerTitle,
  peopleCount,
  statusLabel,
} from '../../../core/models/owner-accommodation';
import { NavigationOrigin } from '../../../core/services/navigation-origin';
import { Icon } from '../../../shared/icon/icon';
import { ListingShare } from '../listing-share/listing-share';

const HINTS: Record<AccommodationStatus, string> = {
  draft: $localize`:@@owner.listings.hint-draft:Visible uniquement par vous. Publiez-le pour qu'il apparaisse dans les recherches.`,
  published: $localize`:@@owner.listings.hint-published:Visible par tous les visiteurs du site.`,
  archived: $localize`:@@owner.listings.hint-archived:Retiré du site. Son adresse et ses demandes passées sont conservées.`,
  suspended: $localize`:@@owner.listings.hint-suspended:Retiré par Cap Monta : le motif est dans l'email que vous avez reçu. Corrigez l'annonce, puis répondez à cet email pour qu'elle soit remise en ligne.`,
};

/**
 * Un logement dans « Mes logements ». Trois étages : la photo et l'identité du logement
 * (trois « Bungalow · Europa » se distinguent d'abord par leur photo), l'action principale
 * à droite, puis les outils du quotidien (calendrier, tarifs, fiche, partage) en boutons
 * icône + libellé. « Retirer du site », rare et lourd de conséquences, passe en retrait.
 */
@Component({
  selector: 'cm-owner-listing-card',
  imports: [RouterLink, Icon, ListingShare],
  templateUrl: './owner-listing-card.html',
  styleUrl: './owner-listing-card.scss',
  changeDetection: ChangeDetectionStrategy.OnPush,
  host: {
    '[class]': "'card card--' + item().status",
    '[class.card--new]': 'highlighted()',
  },
})
export class OwnerListingCard {
  readonly item = input.required<OwnerAccommodation>();
  readonly highlighted = input(false);
  /** Le logement dont une action est en cours sur la page (null : aucun). */
  readonly busy = input<string | null>(null);
  readonly error = input<string | undefined>();
  readonly notice = input<string | undefined>();

  readonly publish = output<void>();
  readonly archive = output<void>();

  /** « Voir l'annonce » le note : le lien de retour de la fiche ramènera ici. */
  readonly origin = inject(NavigationOrigin);

  readonly title = computed(() => ownerTitle(this.item()));
  /** Nom accessible de la barre d'outils de la carte. */
  readonly toolsLabel = computed(() => {
    const title = this.title();

    return $localize`:@@owner.listings.tools-label:Outils : ${title}:title:`;
  });
  readonly status = computed(() => statusLabel(this.item().status));
  readonly hint = computed(() => HINTS[this.item().status]);
  /** Affiché seulement sans tarif à venir : ce que cela empêche. */
  readonly ratesNotice = computed(() =>
    'published' === this.item().status
      ? $localize`:@@owner.listings.no-rate-online:En ligne sans prix : les vacanciers ne voient pas ce que coûte leur séjour.`
      : $localize`:@@owner.listings.no-rate-offline:Il faut au moins un tarif à venir pour publier.`,
  );
  readonly cover = computed(() => this.item().photos[0]?.thumbUrl ?? null);
  readonly working = computed(() => this.busy() === this.item().slug);
  readonly locked = computed(() => null !== this.busy());

  readonly details = computed(() => {
    const item = this.item();
    const parts = [peopleCount(item.capacity), bedroomCount(item.bedrooms)];

    if (item.name) {
      parts.unshift(ownerKind(item));
    }

    if (item.surface) {
      parts.push(`${item.surface} m²`);
    }

    return parts.join(' · ');
  });
}
