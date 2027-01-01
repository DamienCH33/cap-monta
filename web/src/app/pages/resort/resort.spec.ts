import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { RouterTestingHarness } from '@angular/router/testing';

import { ResortPage } from './resort';

describe('ResortPage', () => {
  let http: HttpTestingController;

  const home = (slug: string, type: string, priceFrom: number | null) => ({
    slug,
    name: null,
    resort: 'chm',
    type,
    district: 'Hawaï',
    districtSlug: 'hawai',
    districtArea: 'roadside',
    capacity: 4,
    maxCapacity: 4,
    bedrooms: 2,
    surface: null,
    amenities: [],
    petsPolicy: 'allowed',
    priceFrom,
    availability: [],
    cover: null,
    calendarUpToDate: true,
  });

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideRouter([
          { path: 'chm', component: ResortPage, data: { resort: 'chm' } },
          { path: 'euronat', component: ResortPage, data: { resort: 'euronat' } },
        ]),
        provideHttpClient(),
        provideHttpClientTesting(),
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  async function open(resort: string, pages: unknown[][]): Promise<HTMLElement> {
    const harness = await RouterTestingHarness.create();
    await harness.navigateByUrl(`/${resort}`, ResortPage);
    http
      .expectOne((r) => r.url.endsWith('/api/districts'))
      .flush({
        member: [
          { slug: 'hawai', name: 'Hawaï', resort: 'chm', area: 'roadside', accommodationCount: 4 },
          {
            slug: 'verdure',
            name: 'Verdure',
            resort: 'chm',
            area: 'roadside',
            accommodationCount: 0,
          },
        ],
      });
    pages.forEach((member, index) =>
      http
        .expectOne(
          (r) =>
            r.url.endsWith('/api/accommodations') &&
            resort === r.params.get('resort') &&
            (index ? `${index + 1}` : null) === r.params.get('page'),
        )
        .flush({
          member,
          totalItems: pages.flat().length,
          view: { last: `/api/accommodations?page=${pages.length}` },
        }),
    );
    harness.detectChanges();

    return harness.routeNativeElement!;
  }

  const text = (page: HTMLElement) => page.textContent!.replace(/\s+/g, ' ');

  it('compte les annonces de toutes les pages et donne leurs premiers prix', async () => {
    const page = text(
      await open('chm', [
        [home('a', 'mobile_home', 20000), home('b', 'mobile_home', 75000)],
        [home('c', 'bungalow', 50000), home('d', 'mobile_home', null)],
      ]),
    );

    expect(page).toContain('Les 4 logements en ligne');
    expect(page).toContain('3 mobil-homes et 1 bungalow, pour 4 personnes');
    expect(page).toContain('200 € à 750 € la semaine, pour les 3 logements');
  });

  it('ne donne aucun prix quand trop peu de propriétaires en affichent', async () => {
    const page = text(await open('euronat', [[home('a', 'chalet', 50000)]]));

    expect(page).toContain("Le logement en ligne aujourd'hui");
    expect(page).not.toContain('premiers prix');
  });

  it('ne fait un lien que vers les quartiers qui ont une annonce', async () => {
    const page = await open('chm', [[home('a', 'bungalow', 30000)]]);

    expect(page.querySelector('a[href="/quartier/hawai"]')).not.toBeNull();
    expect(page.querySelector('a[href="/quartier/verdure"]')).toBeNull();
  });

  it("dit ce que l'entrée du CHM ajoute à la location", async () => {
    const page = text(await open('chm', [[]]));

    expect(page).toContain('L’entrée du CHM se paie en plus de la location');
    // L'année est écrite : un tarif périmé se voit.
    expect(page).toContain('Entrée du CHM en 2027');
    expect(page).toMatch(/Été, du 25 juin au 29 août\s*20\s*€/);
    expect(page).toContain('Prix indicatifs');
  });

  it('garde ses textes quand il n’y a aucune annonce', async () => {
    const page = text(await open('euronat', [[]]));

    expect(page).toContain('Où loger à Euronat');
    expect(page).not.toContain('en ligne aujourd');
  });

  it('replie les questions sans cacher les réponses à Google', async () => {
    const page = await open('chm', [[]]);
    const folds = [...page.querySelectorAll('cm-fold')];
    const beach = folds.find((fold) => fold.textContent!.includes('La plage est-elle surveillée'));

    expect(beach!.querySelector('details')!.hasAttribute('open')).toBe(false);
    expect(beach!.textContent).toContain('En 2026, la Plage 1');
    // La première règle est ouverte : on comprend que les autres s'ouvrent aussi.
    expect(folds.filter((fold) => fold.querySelector('details[open]')).length).toBe(1);
  });
});
