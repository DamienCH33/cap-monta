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

  it('gives page 2 of a list its own address, and page 1 the plain one', () => {
    const seo = TestBed.inject(SeoService);

    seo.apply({ title: 'A', description: 'a', path: '/recherche', page: 2 });
    expect(canonicals()[0]).toMatch(/\/recherche\?page=2$/);
    expect(document.head.querySelector('link[hreflang="en"]')?.getAttribute('href')).toMatch(
      /\/en\/recherche\?page=2$/,
    );

    seo.apply({ title: 'A', description: 'a', path: '/recherche', page: 1 });
    expect(canonicals()[0]).toMatch(/\/recherche$/);
  });

  it('leaves no empty data tag behind on a page that has none', () => {
    const seo = TestBed.inject(SeoService);
    const tags = () => document.head.querySelectorAll('script[type="application/ld+json"]');

    seo.apply({ title: 'A', description: 'a', path: '/' });
    seo.setJsonLd({ name: 'Cap Monta' });
    seo.setJsonLd({ name: 'Cap Monta' });
    expect(tags().length).toBe(1);

    seo.apply({ title: 'B', description: 'b', path: '/recherche' });
    expect(tags().length).toBe(0);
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
