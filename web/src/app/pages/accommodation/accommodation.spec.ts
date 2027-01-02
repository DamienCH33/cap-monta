import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { Title } from '@angular/platform-browser';
import { provideRouter } from '@angular/router';
import { RouterTestingHarness } from '@angular/router/testing';

import { AuthService } from '../../core/services/auth';
import { NavigationOrigin } from '../../core/services/navigation-origin';
import { AccommodationPage } from './accommodation';

describe('AccommodationPage', () => {
  let http: HttpTestingController;

  const listing = {
    slug: 'bungalow-hawai',
    name: null as string | null,
    resort: 'chm',
    type: 'bungalow',
    district: 'Hawaï' as string | null,
    districtSlug: 'hawai' as string | null,
    capacity: 4,
    maxCapacity: 4,
    bedrooms: 2,
    surface: 69,
    amenities: [],
    description: 'Un bungalow.',
    priceFrom: null as number | null,
    availability: [],
    pricePeriods: [],
    cover: null,
    photos: [],
    calendarUpToDate: true,
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideRouter([{ path: 'logement/:slug', component: AccommodationPage }]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  async function open(changes: Partial<typeof listing> = {}): Promise<RouterTestingHarness> {
    const harness = await RouterTestingHarness.create();
    await harness.navigateByUrl('/logement/bungalow-hawai', AccommodationPage);
    http
      .expectOne((r) => r.url.endsWith('/api/accommodations/bungalow-hawai'))
      .flush({ ...listing, ...changes });
    http
      .expectOne((r) => r.url.endsWith('/availability'))
      .flush({ slug: 'bungalow-hawai', busy: [] });
    // Les autres logements du domaine, sous la fiche.
    http
      .expectOne((r) => r.url.endsWith('/api/accommodations') && 'chm' === r.params.get('resort'))
      .flush({ member: [listing, { ...listing, slug: 'mobil-home-pins' }], totalItems: 2 });
    harness.detectChanges();

    return harness;
  }

  /** Les données que la page donne à Google : le logement, puis le chemin qui y mène. */
  const structured = (): Record<string, unknown>[] =>
    JSON.parse(document.head.querySelector('#cm-json-ld')?.textContent ?? '{}')['@graph'];

  const steps = (trail: Record<string, unknown>) =>
    (trail['itemListElement'] as { name: string; item: string }[]).map(({ name, item }) => [
      name,
      new URL(item).pathname,
    ]);

  it('suggests other homes of the resort under the listing, never the listing itself', async () => {
    const harness = await open();
    const titles = harness.routeNativeElement?.querySelectorAll('.others cm-accommodation-card');

    expect(titles?.length).toBe(1);
    expect(harness.routeNativeElement?.querySelector('.others__title')?.textContent).toContain(
      "D'autres logements à découvrir",
    );
  });

  it('tells two similar homes apart by their equipment, without numbering them', async () => {
    const show = async (slug: string, amenities: string[]) => {
      const harness = await RouterTestingHarness.create();
      await harness.navigateByUrl(`/logement/${slug}`, AccommodationPage);
      http
        .expectOne((r) => r.url.endsWith(`/api/accommodations/${slug}`))
        .flush({ ...listing, slug, amenities });
      http.expectOne((r) => r.url.endsWith('/availability')).flush({ slug, busy: [] });
      http
        .expectOne((r) => r.url.endsWith('/api/accommodations'))
        .flush({ member: [], totalItems: 0 });

      return document.querySelector('meta[name="description"]')?.getAttribute('content');
    };

    // « Chauffage » n'est pas un filtre de recherche : il ne prend pas de place dans le résumé.
    const summary = await show('bungalow-hawai-4-personnes-2', [
      'parking',
      'chauffage',
      'climatisation',
    ]);

    expect(TestBed.inject(Title).getTitle()).toBe(
      'Bungalow 4 pers., 2 chambres à Hawaï, CHM Montalivet',
    );
    expect(summary).toContain('69 m². Climatisation · Place de parking. ');
  });

  it('puts the name given by the owner in the title, what the home is below', async () => {
    const harness = await open({ name: 'Le petit nid' });
    const page = harness.routeNativeElement;

    expect(page?.querySelector('h1')?.textContent).toBe('Le petit nid');
    expect(page?.querySelector('.head__kind')?.textContent).toBe(
      'Bungalow 4 personnes, 2 chambres · Hawaï',
    );
    expect(TestBed.inject(Title).getTitle()).toContain(
      'Le petit nid · Bungalow 4 pers. à Hawaï, CHM Montalivet',
    );
    expect(structured()[0]['name']).toBe('Le petit nid');
  });

  it('gives Google the price per week and the path to the home', async () => {
    await open({ priceFrom: 50000 });
    const [home, trail] = structured();

    expect(home['makesOffer']).toMatchObject({
      priceSpecification: { minPrice: 500, priceCurrency: 'EUR', unitCode: 'WEE' },
    });
    expect(steps(trail)).toEqual([
      ['CHM Montalivet', '/location-chm-montalivet'],
      ['Hawaï', '/quartier/hawai'],
    ]);
  });

  it('never invents a price, and ends the path on the home itself without a district', async () => {
    await open({ name: 'Le petit nid', priceFrom: null, district: null, districtSlug: null });
    const [home, trail] = structured();

    expect(home).not.toHaveProperty('makesOffer');
    expect(home).not.toHaveProperty('priceRange');
    expect(steps(trail)).toEqual([
      ['CHM Montalivet', '/location-chm-montalivet'],
      ['Le petit nid', `/logement/${listing.slug}`],
    ]);
  });

  it('keeps the title as before when the owner gave no name', async () => {
    const page = (await open()).routeNativeElement;

    expect(page?.querySelector('h1')?.textContent).toBe('Bungalow 4 personnes, 2 chambres · Hawaï');
    expect(page?.querySelector('.head__kind')).toBeNull();
  });

  it('keeps the summary tidy when a home has no equipment to show', async () => {
    await open();

    const summary = document.querySelector('meta[name="description"]')?.getAttribute('content');
    expect(summary).toContain('69 m². Disponibilités à jour.');
    expect(summary).not.toMatch(/\.\s*\./);
  });

  it('shows the booking form to a visitor, even after opening it from the owner space in the same tab', async () => {
    // The owner opened it from his space, then logged out: the flag is still in memory.
    TestBed.inject(NavigationOrigin).openedFromOwnerSpace('bungalow-hawai');

    const harness = await open();

    expect(harness.routeNativeElement!.querySelector('cm-booking-form')).not.toBeNull();
    expect(harness.routeNativeElement!.textContent).not.toContain('Aperçu de votre annonce');
    expect(harness.routeNativeElement!.textContent).not.toContain('Retour à mes logements');
  });

  it('shows the preview to the owner, whatever page he came from', async () => {
    TestBed.inject(AuthService).login('alice@example.com', 'x').subscribe();
    http
      .expectOne((r) => r.url.endsWith('/api/login'))
      .flush({ displayName: 'Alice', verified: true });

    const harness = await open();
    http
      .expectOne((r) => r.url.endsWith('/api/owner/accommodations/bungalow-hawai'))
      .flush({ slug: 'bungalow-hawai' });
    harness.detectChanges();

    expect(harness.routeNativeElement!.textContent).toContain('Aperçu de votre annonce');
    expect(harness.routeNativeElement!.querySelector('cm-booking-form')).toBeNull();
  });

  it('shows the booking form to another logged-in owner', async () => {
    TestBed.inject(AuthService).login('bob@example.com', 'x').subscribe();
    http
      .expectOne((r) => r.url.endsWith('/api/login'))
      .flush({ displayName: 'Bob', verified: true });

    const harness = await open();
    http
      .expectOne((r) => r.url.endsWith('/api/owner/accommodations/bungalow-hawai'))
      .flush(null, { status: 404, statusText: 'Not Found' });
    harness.detectChanges();

    expect(harness.routeNativeElement!.querySelector('cm-booking-form')).not.toBeNull();
  });
});
