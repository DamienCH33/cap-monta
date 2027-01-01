import { describe, expect, it } from 'vitest';

import { correctAddress } from './page-address';

describe('correctAddress', () => {
  it('ajoute la barre finale à l’accueil d’une langue, paramètres compris', () => {
    expect(correctAddress('/en')).toBe('/en/');
    expect(correctAddress('/de?utm_source=mail')).toBe('/de/?utm_source=mail');
  });

  it('envoie une adresse illisible vers la page 404, dans la langue demandée', () => {
    expect(correctAddress('/logement/%FF')).toBe('/adresse-illisible');
    expect(correctAddress('/nl/logement/%E0%A4%A')).toBe('/nl/adresse-illisible');
  });

  it('garde une seule barre au début : jamais de redirection vers un autre site', () => {
    expect(correctAddress('//evil.example')).toBe('/evil.example');
    expect(correctAddress('///evil.example/a?b=//c')).toBe('/evil.example/a?b=//c');
    expect(correctAddress('/\\evil.example')).toBe('/evil.example');
    expect(correctAddress('//')).toBe('/');
  });

  it('laisse passer toutes les autres adresses', () => {
    for (const url of ['/', '/en/', '/english', '/recherche?q=%FF', '/logement/caf%C3%A9']) {
      expect(correctAddress(url)).toBeNull();
    }
  });
});
