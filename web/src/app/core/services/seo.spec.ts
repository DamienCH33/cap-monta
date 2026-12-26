import { TestBed } from '@angular/core/testing';

import { SeoService } from './seo';

describe('SeoService', () => {
  const canonicals = () =>
    [...document.head.querySelectorAll('link[rel="canonical"]')].map((link) =>
      link.getAttribute('href'),
    );

  beforeEach(() => {
    document.head.querySelectorAll('link[rel="canonical"]').forEach((link) => link.remove());
  });
  afterEach(() => vi.restoreAllMocks());

  it('creates the canonical link, then keeps a single one from page to page', () => {
    const seo = TestBed.inject(SeoService);

    seo.apply({ title: 'A', description: 'a', path: '/recherche' });
    seo.apply({ title: 'B', description: 'b', path: '/quartier/pins' });

    expect(canonicals().length).toBe(1);
    expect(canonicals()[0]).toMatch(/\/quartier\/pins$/);
  });

  it('works on the server, whose DOM answers undefined and not null when nothing matches', () => {
    const real = document.head.querySelector.bind(document.head);
    vi.spyOn(document.head, 'querySelector').mockImplementation(
      (selector: string) => real(selector) ?? (undefined as unknown as null),
    );

    TestBed.inject(SeoService).apply({ title: 'A', description: 'a', path: '/recherche' });

    expect(canonicals()[0]).toMatch(/\/recherche$/);
  });
});
