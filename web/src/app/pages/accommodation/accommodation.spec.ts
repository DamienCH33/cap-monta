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
    district: 'Hawaï',
    capacity: 4,
    maxCapacity: 4,
    bedrooms: 2,
    surface: 69,
    amenities: [],
    description: 'Un bungalow.',
    priceFrom: null,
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
      'Bungalow 4 pers., 2 chambres à Hawaï, CHM Montalivet | Cap Monta',
    );
    expect(summary).toContain('69 m². Climatisation · Place de parking. ');
  });

  it('puts the name given by the owner in the title, what the home is below', async () => {
    // Posé par index.html, absent de la page de test.
    const jsonLd = document.head.appendChild(document.createElement('script'));
    jsonLd.id = 'cm-json-ld';
    jsonLd.type = 'application/ld+json';

    const harness = await open({ name: 'Le petit nid' });
    const page = harness.routeNativeElement;

    expect(page?.querySelector('h1')?.textContent).toBe('Le petit nid');
    expect(page?.querySelector('.head__kind')?.textContent).toBe(
      'Bungalow 4 personnes, 2 chambres · Hawaï',
    );
    expect(TestBed.inject(Title).getTitle()).toContain(
      'Le petit nid · Bungalow 4 pers. à Hawaï, CHM Montalivet',
    );
    expect(JSON.parse(jsonLd.textContent ?? '').name).toBe('Le petit nid');
    jsonLd.remove();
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
