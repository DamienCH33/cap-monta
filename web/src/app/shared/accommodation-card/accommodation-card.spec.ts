import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { provideRouter } from '@angular/router';

import { Accommodation, StayPrice } from '../../core/models/accommodation';
import { AccommodationCard } from './accommodation-card';

describe('AccommodationCard', () => {
  const price = async (stay: StayPrice | null, priceFrom: number | null = 40000) => {
    TestBed.configureTestingModule({
      imports: [AccommodationCard],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    });
    const fixture = TestBed.createComponent(AccommodationCard);
    fixture.componentRef.setInput('accommodation', {
      slug: 'mobil-home-pins',
      name: null,
      resort: 'chm',
      type: 'mobile_home',
      district: 'Pins',
      districtSlug: 'pins',
      districtArea: null,
      bedrooms: 2,
      maxCapacity: 4,
      surface: null,
      cover: null,
      availability: [],
      priceFrom,
      stay,
    } as unknown as Accommodation);
    await fixture.whenStable();

    return (fixture.nativeElement as HTMLElement)
      .querySelector('.card__price')!
      .textContent!.replace(/\s+/g, ' ')
      .trim();
  };

  it('affiche le prix de la semaine cherchée, pas le plus bas de l’année', async () => {
    expect(await price({ nights: 7, price: 80000, minimumNights: 7 })).toBe('800 € pour 7 nuits');
  });

  it('dit « dès » quand aucune date n’est choisie', async () => {
    expect(await price(null)).toBe('dès 400 € / semaine');
  });

  it('ne montre pas un prix d’une autre saison quand ces dates n’ont pas de tarif', async () => {
    expect(await price({ nights: 7, price: null, minimumNights: 1 })).toBe('Nous consulter');
  });

  it('dit le minimum de nuits plutôt qu’un prix impossible à réserver', async () => {
    expect(await price({ nights: 3, price: 34300, minimumNights: 7 })).toBe('7 nuits minimum');
  });
});
