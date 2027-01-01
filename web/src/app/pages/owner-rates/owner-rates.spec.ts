import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter, Router } from '@angular/router';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { AuthService } from '../../core/services/auth';
import { OwnerFlash } from '../../core/services/owner-flash';
import { OwnerRates } from './owner-rates';

describe('OwnerRates', () => {
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: { snapshot: { paramMap: convertToParamMap({ slug: 'pins' }) } },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  const period = {
    id: 'p1',
    start: '2027-07-03',
    end: '2027-07-31',
    weeklyPrice: 65000,
    nightlyPrice: null,
    minimumNights: 7,
    saturdayArrival: true,
    past: false,
  };

  function open(status: string, periods: object[]) {
    const fixture = TestBed.createComponent(OwnerRates);
    fixture.detectChanges();
    http.expectOne((r) => r.url.endsWith('/assistant')).flush({ available: false });
    http
      .expectOne((r) => r.url.endsWith('/accommodations/pins'))
      .flush({ slug: 'pins', status, type: 'bungalow', resort: 'chm', district: 'Pins' });
    http
      .expectOne((r) => r.url.endsWith('/accommodations/pins/rates'))
      .flush({ slug: 'pins', today: '2027-01-01', periods, copySuggestion: null });
    fixture.detectChanges();

    return { page: fixture.nativeElement as HTMLElement, fixture };
  }

  it("publie un brouillon d'ici dès qu'il a un tarif à venir", () => {
    const navigate = vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    const { page } = open('draft', [period]);

    page.querySelector<HTMLButtonElement>('.copy--publish button')?.click();
    http
      .expectOne((r) => 'POST' === r.method && r.url.endsWith('/accommodations/pins/publish'))
      .flush({ slug: 'pins', status: 'published' });

    expect(navigate).toHaveBeenCalledWith(['/mon-espace/logements']);
    expect(TestBed.inject(OwnerFlash).take()?.message).toBe('Votre annonce est en ligne.');
  });

  it('fait accepter les nouvelles conditions sur place, puis publie', () => {
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    const alice = { displayName: 'Alice', verified: true, termsAccepted: false };
    TestBed.inject(AuthService).login('alice@example.com', 'x').subscribe();
    http.expectOne((r) => r.url.endsWith('/api/login')).flush(alice);
    const { page, fixture } = open('draft', [period]);

    page.querySelector<HTMLButtonElement>('.copy--publish button')?.click();
    fixture.detectChanges();

    // Rien n'est parti : l'API aurait refusé.
    http.expectNone((r) => r.url.endsWith('/publish'));
    const accept = page.querySelector<HTMLButtonElement>('cm-terms-notice button');
    expect(accept?.textContent).toContain('Accepter et publier');

    accept?.click();
    http
      .expectOne((r) => r.url.endsWith('/owner/me/terms'))
      .flush({ ...alice, termsAccepted: true });
    http
      .expectOne((r) => 'POST' === r.method && r.url.endsWith('/accommodations/pins/publish'))
      .flush({ slug: 'pins', status: 'published' });
    fixture.detectChanges();

    expect(page.querySelector('cm-terms-notice')).toBeNull();
  });

  it('dit ce qui manque encore quand la publication est refusée', () => {
    const { page, fixture } = open('draft', [period]);

    page.querySelector<HTMLButtonElement>('.copy--publish button')?.click();
    http
      .expectOne((r) => r.url.endsWith('/publish'))
      .flush(
        { detail: 'Ajoutez au moins une photo.' },
        { status: 422, statusText: 'Unprocessable Content' },
      );
    fixture.detectChanges();

    expect(page.textContent).toContain('Ajoutez au moins une photo.');
    expect(page.querySelector<HTMLButtonElement>('.copy--publish button')?.disabled).toBe(false);
  });

  it('ne propose pas de publier sans tarif, ni une annonce déjà en ligne', () => {
    expect(open('draft', []).page.querySelector('.copy--publish')).toBeNull();
    expect(open('published', [period]).page.querySelector('.copy--publish')).toBeNull();
  });
});
