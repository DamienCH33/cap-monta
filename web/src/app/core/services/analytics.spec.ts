import { Component } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { provideRouter, Router } from '@angular/router';

import { Analytics } from './analytics';

describe('Analytics.cleanPath', () => {
  it('never lets a personal tracking link or a query string leave the site', () => {
    expect(Analytics.cleanPath('/demande/3fa9c0de12?x=1')).toBe('/demande/:lien');
    expect(Analytics.cleanPath('/en/demande/3fa9c0de12/annuler#top')).toBe(
      '/en/demande/:lien/annuler',
    );
    expect(Analytics.cleanPath('/nl/alerte/AZJx.c2lnbmVk/activer')).toBe(
      '/nl/alerte/:lien/activer',
    );
    expect(Analytics.cleanPath('/calendrier-a-jour/AZJx.c2lnbmVk')).toBe(
      '/calendrier-a-jour/:lien',
    );
    expect(Analytics.cleanPath('/nouveau-mot-de-passe?token=secret')).toBe('/nouveau-mot-de-passe');
    expect(Analytics.cleanPath('/recherche?arrivee=2027-07-01&adultes=2')).toBe('/recherche');
    expect(Analytics.cleanPath('/logement/bungalow-europa')).toBe('/logement/bungalow-europa');
    expect(Analytics.cleanPath('?x=1')).toBe('/');
  });
});

describe('Analytics.event', () => {
  @Component({ template: '' })
  class Blank {}

  afterEach(() => delete window.umami);

  it('sends an event from a personal link without its key, in the address or the referrer', async () => {
    const sent: Record<string, unknown>[] = [];
    // Comme le vrai script : sans fonction, il joint l'adresse complète de la page.
    const page = {
      url: '/calendrier-a-jour/AZJx.c2lnbmVk',
      referrer: 'https://cap-monta.test/alerte/AZJx.c2lnbmVk',
    };
    window.umami = {
      track: (event, data) =>
        void sent.push('function' === typeof event ? event(page) : { ...page, name: event, data }),
    };
    TestBed.configureTestingModule({
      providers: [provideRouter([{ path: 'calendrier-a-jour/:token', component: Blank }])],
    });
    await TestBed.inject(Router).navigateByUrl('/calendrier-a-jour/AZJx.c2lnbmVk');

    TestBed.inject(Analytics).event('calendrier-confirme-email', { rang: 1 });

    expect(sent).toEqual([
      {
        url: '/calendrier-a-jour/:lien',
        referrer: 'https://cap-monta.test',
        name: 'calendrier-confirme-email',
        data: { rang: 1 },
      },
    ]);
  });
});
