import { Accommodation } from './accommodation';
import { byProximity, districtFacts } from './district-summary';

function home(values: Partial<Accommodation>): Accommodation {
  return {
    slug: 'a',
    type: 'mobile_home',
    maxCapacity: 4,
    bedrooms: 2,
    surface: null,
    amenities: [],
    petsPolicy: 'not_allowed',
    districtSlug: null,
    districtArea: null,
    ...values,
  } as Accommodation;
}

describe('districtFacts', () => {
  it('sums up the listings without inventing what they do not say', () => {
    const facts = districtFacts([
      home({ amenities: ['terrasse', 'wifi'], petsPolicy: 'allowed' }),
      home({ maxCapacity: 6, bedrooms: 3, amenities: ['terrasse'] }),
    ]);
    const value = (label: string) => facts.find((fact) => label === fact.label)?.value;

    expect(value('Types de logement')).toBe('Mobil-home (2)');
    expect(value('Voyageurs')).toBe('4 – 6');
    expect(value('Chambres')).toBe('2 – 3');
    expect(value('Surface')).toBeUndefined();
    expect(value('Animaux')).toBe('acceptés (1)');
    expect(value('Dans tous les logements')).toBe('Terrasse');
    expect(value('Selon le logement')).toBe('Wi-Fi');
  });

  it('says nothing for an empty district', () => {
    expect(districtFacts([])).toEqual([]);
  });
});

describe('byProximity', () => {
  it('puts the same district first, then the same area', () => {
    const homes = [
      home({ slug: 'loin', districtSlug: 'medoc', districtArea: 'roadside' }),
      home({ slug: 'zone', districtSlug: 'bruyeres', districtArea: 'central' }),
      home({ slug: 'quartier', districtSlug: 'pins', districtArea: 'central' }),
    ];

    expect(
      byProximity(homes, { districtSlug: 'pins', area: 'central' }).map((found) => found.slug),
    ).toEqual(['quartier', 'zone', 'loin']);
  });
});
