import { Accommodation, typeLabel } from './accommodation';
import { amenityLabel } from './search-filters';

/** Une ligne « Ce qu'on y loue » : tirée des annonces en ligne, jamais rédigée à l'avance. */
export interface DistrictFact {
  label: string;
  value: string;
}

/** « 4 », ou « 4 – 6 » quand les annonces diffèrent. Null si aucune ne le précise. */
function range(values: (number | null)[]): string | null {
  const known = values.filter((value): value is number => null !== value && value > 0);

  if (0 === known.length) {
    return null;
  }
  const min = Math.min(...known);
  const max = Math.max(...known);

  return min === max ? `${min}` : `${min} – ${max}`;
}

/**
 * Le portrait d'un quartier d'après ses annonces : c'est ce qui distingue sa page de celles
 * des autres quartiers, et il change tout seul quand un propriétaire publie.
 */
export function districtFacts(homes: Accommodation[]): DistrictFact[] {
  if (0 === homes.length) {
    return [];
  }

  const types = new Map<string, number>();
  for (const home of homes) {
    types.set(home.type, (types.get(home.type) ?? 0) + 1);
  }

  const people = range(homes.map((home) => home.maxCapacity));
  const bedrooms = range(homes.map((home) => home.bedrooms));
  const surface = range(homes.map((home) => home.surface));
  const pets = homes.filter((home) => 'allowed' === home.petsPolicy).length;
  const petsAsked = homes.filter((home) => 'on_request' === home.petsPolicy).length;

  const all = [...new Set(homes.flatMap((home) => home.amenities))];
  const everywhere = all.filter((key) => homes.every((home) => home.amenities.includes(key)));
  const somewhere = all.filter((key) => !everywhere.includes(key));
  const names = (keys: string[]) => keys.map(amenityLabel).join(', ');

  const facts: (DistrictFact | null)[] = [
    {
      label: $localize`:@@district.fact.types:Types de logement`,
      value: [...types].map(([type, count]) => `${typeLabel(type)} (${count})`).join(', '),
    },
    people ? { label: $localize`:@@district.fact.people:Voyageurs`, value: people } : null,
    bedrooms ? { label: $localize`:@@district.fact.bedrooms:Chambres`, value: bedrooms } : null,
    surface ? { label: $localize`:@@district.fact.surface:Surface`, value: `${surface} m²` } : null,
    pets + petsAsked > 0
      ? {
          label: $localize`:@@district.fact.pets:Animaux`,
          value: [
            pets > 0 ? $localize`:@@district.fact.pets-yes:acceptés (${pets}:count:)` : null,
            petsAsked > 0
              ? $localize`:@@district.fact.pets-ask:sur demande (${petsAsked}:count:)`
              : null,
          ]
            .filter((part) => null !== part)
            .join(', '),
        }
      : null,
    everywhere.length > 0
      ? {
          label:
            1 === homes.length
              ? $localize`:@@district.fact.amenities:Équipements`
              : $localize`:@@district.fact.amenities-all:Dans tous les logements`,
          value: names(everywhere),
        }
      : null,
    somewhere.length > 0
      ? {
          label: $localize`:@@district.fact.amenities-some:Selon le logement`,
          value: names(somewhere),
        }
      : null,
  ];

  return facts.filter((fact): fact is DistrictFact => null !== fact);
}

/** Les logements les plus proches d'abord : même quartier, puis même zone du plan, puis le reste. */
export function byProximity(
  homes: Accommodation[],
  from: { districtSlug: string | null; area: string | null },
): Accommodation[] {
  const distance = (home: Accommodation): number => {
    if (null !== from.districtSlug && home.districtSlug === from.districtSlug) {
      return 0;
    }

    return null !== from.area && home.districtArea === from.area ? 1 : 2;
  };

  return [...homes].sort((a, b) => distance(a) - distance(b));
}
