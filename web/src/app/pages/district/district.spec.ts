import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { RouterTestingHarness } from '@angular/router/testing';

import { DistrictPage } from './district';

describe('DistrictPage', () => {
  let http: HttpTestingController;

  const home = {
    slug: 'bungalow-hawai',
    resort: 'chm',
    type: 'bungalow',
    district: 'Hawaï',
    districtSlug: 'hawai',
    districtArea: 'roadside',
    capacity: 6,
    maxCapacity: 6,
    bedrooms: 4,
    surface: 35,
    amenities: ['terrasse'],
    petsPolicy: 'allowed',
    priceFrom: 30000,
    availability: [],
    cover: null,
    calendarUpToDate: true,
  };
  const elsewhere = {
    ...home,
    slug: 'bungalow-medoc',
    district: 'Médoc',
    districtSlug: 'medoc',
  };

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideRouter([{ path: 'quartier/:slug', component: DistrictPage }]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  async function open(homes: unknown[]): Promise<HTMLElement> {
    const harness = await RouterTestingHarness.create();
    await harness.navigateByUrl('/quartier/hawai?quartier=la-lande', DistrictPage);
    http.expectOne((r) => r.url.endsWith('/api/districts')).flush({ member: [] });
    http
      .expectOne((r) => r.url.endsWith('/api/districts/hawai'))
      .flush({
        slug: 'hawai',
        name: 'Hawaï',
        resort: 'chm',
        area: 'roadside',
        accommodationCount: homes.length,
        priceMin: homes.length ? 30000 : null,
        priceMax: homes.length ? 30000 : null,
      });
    http
      .expectOne((r) => r.url.endsWith('/api/accommodations') && r.params.has('district[]'))
      .flush({ member: homes, totalItems: homes.length });
    http
      .expectOne((r) => r.url.endsWith('/api/accommodations') && 'chm' === r.params.get('resort'))
      .flush({ member: [home, elsewhere], totalItems: 2 });
    harness.detectChanges();

    return harness.routeNativeElement!;
  }

  const robots = () => document.head.querySelector('meta[name="robots"]')?.getAttribute('content');

  it('is indexed as soon as one home is online, and describes what is really there', async () => {
    const page = await open([home]);

    expect(robots()).toBe('index, follow');
    expect(document.head.querySelector('link[rel="canonical"]')?.getAttribute('href')).toMatch(
      /\/quartier\/hawai$/,
    );
    expect(page.querySelector('.facts')?.textContent).toContain('Bungalow (1)');
    // The district's own text, not the one shared by its whole area.
    expect(page.querySelector('.district__intro')?.textContent).toContain('Espace Robert Poulain');
    // One price: not « 300 € – 300 € ».
    expect(page.querySelector('.stat--wide')?.textContent).not.toContain('–');
    // Never the district's own home among the others, and no filter in a listing's address.
    const links = [...page.querySelectorAll('.card__link')].map((a) => a.getAttribute('href'));
    expect(links).toEqual(['/logement/bungalow-hawai', '/logement/bungalow-medoc']);
  });

  it('stays out of Google while it is empty, but still shows homes to rent nearby', async () => {
    const page = await open([]);

    expect(robots()).toBe('noindex, follow');
    expect(page.querySelector('.facts')).toBeNull();
    expect(page.querySelectorAll('.results--more cm-accommodation-card').length).toBe(1);
  });
});
