import { currentLang } from '../i18n/lang';
import { DistrictArea } from './district';
import { StayTerms } from './stay-terms';

export interface Accommodation {
  slug: string;
  /** Donné par le propriétaire, jamais traduit ; null : le type et le quartier en tiennent lieu. */
  name: string | null;
  resort: string;
  type: string;
  district: string | null;
  districtSlug: string | null;
  districtArea: DistrictArea | null;
  capacity: number;
  maxCapacity: number;
  bedrooms: number;
  surface: number | null;
  amenities: string[];
  petsPolicy: PetsPolicy;
  terms: StayTerms;
  description: string;
  priceFrom: number | null;
  /** Le séjour cherché, dans la liste seulement : absent ou null sans dates. */
  stay?: StayPrice | null;
  availability: AvailabilityWeek[];
  pricePeriods: PricePeriod[];
  /** Photo de couverture : présente sur les cartes comme sur la fiche, null sans photo. */
  cover: Photo | null;
  /** Toutes les photos, couverture en premier. Vide dans la liste de recherche. */
  photos: Photo[];
  /** Le propriétaire a vérifié son calendrier il y a moins de 30 jours. */
  calendarUpToDate: boolean;
}

export interface StayPrice {
  nights: number;
  /** En centimes ; null quand une nuit n'a pas de tarif publié. */
  price: number | null;
  minimumNights: number;
}

export interface Photo {
  url: string;
  thumbUrl: string;
  width: number;
  height: number;
}

export interface JsonLdCollection<T> {
  member: T[];
  totalItems: number;
  view?: { last?: string; next?: string; previous?: string };
}

export interface AvailabilityWeek {
  start: string;
  free: boolean;
}

export interface PricePeriod {
  startDate: string;
  endDate: string;
  weeklyPrice: number | null;
  nightlyPrice: number | null;
  minimumNights: number;
  /** Le propriétaire préfère les arrivées le samedi sur cette période. */
  saturdayArrival: boolean;
}

/**
 * Prix d'une nuit quand le propriétaire n'a donné qu'un prix à la semaine : 1/7, arrondi à
 * l'euro. Même règle que l'API (PriceCalculator::proRata). En centimes.
 */
export function nightlyFromWeek(weeklyCents: number): number {
  return Math.round(weeklyCents / 7 / 100) * 100;
}

const TYPE_LABELS: Record<string, string> = {
  mobile_home: $localize`:@@type.mobile_home:Mobil-home`,
  bungalow: $localize`:@@type.bungalow:Bungalow`,
  caravan: $localize`:@@type.caravan:Caravane`,
  chalet: $localize`:@@type.chalet:Chalet`,
  studio: $localize`:@@type.studio:Studio`,
};

export function typeLabel(type: string): string {
  return TYPE_LABELS[type] ?? $localize`:@@type.other:Logement`;
}

const TYPE_PLURALS: Record<string, string> = {
  mobile_home: $localize`:@@type.mobile_home.plural:Mobil-homes`,
  bungalow: $localize`:@@type.bungalow.plural:Bungalows`,
  caravan: $localize`:@@type.caravan.plural:Caravanes`,
  chalet: $localize`:@@type.chalet.plural:Chalets`,
  studio: $localize`:@@type.studio.plural:Studios`,
};

/** « 10 mobil-homes » dans une phrase. En allemand, un nom garde sa majuscule. */
export function typeCount(type: string, count: number): string {
  const label = (count > 1 ? TYPE_PLURALS[type] : null) ?? typeLabel(type);

  return `${count} ${'de' === currentLang() ? label : label.toLowerCase()}`;
}

/** « Mobil-home · Pins », ou le type seul quand le quartier n'est pas connu. */
export function kindLabel(home: Pick<Accommodation, 'type' | 'district'>): string {
  return [typeLabel(home.type), home.district].filter(Boolean).join(' · ');
}

/** Le nom choisi par le propriétaire, sinon « Mobil-home · Pins ». */
export function homeTitle(home: Pick<Accommodation, 'name' | 'type' | 'district'>): string {
  return home.name ?? kindLabel(home);
}

/** Ce que le propriétaire a décidé pour les animaux. */
export type PetsPolicy = 'allowed' | 'on_request' | 'not_allowed';

export const PETS_POLICIES: { value: PetsPolicy; label: string; hint: string }[] = [
  {
    value: 'allowed',
    label: $localize`:@@pets.allowed:Animaux acceptés`,
    hint: $localize`:@@pets.allowed.hint:Les animaux sont les bienvenus.`,
  },
  {
    value: 'on_request',
    label: $localize`:@@pets.on_request:Animaux sur demande`,
    hint: $localize`:@@pets.on-request.hint:Le voyageur le précise dans sa demande, vous décidez au cas par cas.`,
  },
  {
    value: 'not_allowed',
    label: $localize`:@@pets.not_allowed:Animaux non acceptés`,
    hint: $localize`:@@pets.not-allowed.hint:Les demandes avec un animal sont refusées automatiquement.`,
  },
];

export function petsPolicyLabel(policy: PetsPolicy): string {
  return (
    PETS_POLICIES.find((p) => p.value === policy)?.label ??
    $localize`:@@pets.on_request:Animaux sur demande`
  );
}

export interface AccommodationPage {
  items: Accommodation[];
  total: number;
  page: number;
  totalPages: number;
}
