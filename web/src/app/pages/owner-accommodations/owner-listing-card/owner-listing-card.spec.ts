import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { beforeEach, describe, expect, it } from 'vitest';

import { OwnerAccommodation } from '../../../core/models/owner-accommodation';
import { OwnerListingCard } from './owner-listing-card';

describe('OwnerListingCard', () => {
  beforeEach(() => TestBed.configureTestingModule({ providers: [provideRouter([])] }));

  function card(changes: Partial<OwnerAccommodation>): HTMLElement {
    const fixture = TestBed.createComponent(OwnerListingCard);
    fixture.componentRef.setInput('item', {
      slug: 'pins',
      status: 'published',
      resort: 'chm',
      type: 'bungalow',
      district: 'Pins',
      capacity: 4,
      bedrooms: 2,
      surface: null,
      photos: [],
      hasUpcomingRates: false,
      ...changes,
    } as unknown as OwnerAccommodation);
    fixture.detectChanges();

    return fixture.nativeElement as HTMLElement;
  }

  it('signale une annonce sans prix et mène à ses tarifs', () => {
    const online = card({}).querySelector('.card__rates');

    expect(online?.textContent).toContain('En ligne sans prix');
    expect(online?.querySelector('a')?.getAttribute('href')).toBe(
      '/mon-espace/logements/pins/tarifs',
    );
    expect(card({ status: 'draft' }).textContent).toContain(
      'Il faut au moins un tarif à venir pour publier.',
    );
  });

  it('affiche le nom choisi, et garde le type et le quartier dessous', () => {
    const named = card({ name: 'Le petit nid' });

    expect(named.querySelector('.card__title')?.textContent).toBe('Le petit nid');
    expect(named.querySelector('.card__details')?.textContent).toBe(
      'Bungalow · Pins · 4 personnes · 2 chambres',
    );
    expect(card({ name: null }).querySelector('.card__title')?.textContent).toBe('Bungalow · Pins');
  });

  it('propose de corriger une annonce retirée par Cap Monta, pas de la republier', () => {
    const suspended = card({ status: 'suspended' });

    expect(suspended.querySelector('.card__badge')?.textContent).toContain('Retiré par Cap Monta');
    expect(suspended.querySelector('.card__primary')?.textContent?.trim()).toBe(
      "Corriger l'annonce",
    );
    expect(suspended.querySelector('.card__primary button')).toBeNull();
  });

  it('ne dit rien quand un tarif est à venir', () => {
    expect(card({ hasUpcomingRates: true }).querySelector('.card__rates')).toBeNull();
  });
});
