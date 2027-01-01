import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { ResortLink } from './resort-link';

describe('ResortLink', () => {
  beforeEach(() => TestBed.configureTestingModule({ providers: [provideRouter([])] }));

  function link(aside: boolean): HTMLAnchorElement {
    const fixture = TestBed.createComponent(ResortLink);
    fixture.componentRef.setInput('resort', 'chm');
    fixture.componentRef.setInput('aside', aside);
    fixture.detectChanges();

    return fixture.nativeElement.querySelector('a');
  }

  it("ouvre la page du domaine à côté de l'annonce, pour ne pas perdre la demande", () => {
    expect(link(true).getAttribute('href')).toBe('/location-chm-montalivet');
    expect(link(true).getAttribute('target')).toBe('_blank');
  });

  it('ouvre la page normalement ailleurs', () => {
    expect(link(false).getAttribute('target')).toBeNull();
  });
});
