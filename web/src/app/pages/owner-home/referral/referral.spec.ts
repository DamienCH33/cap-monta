import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { convertToParamMap } from '@angular/router';

import { environment } from '../../../../environments/environment';
import { referrerFromQuery } from '../../../core/models/referral';
import { ReferralPanel } from './referral';

describe('ReferralPanel', () => {
  function open() {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    const fixture = TestBed.createComponent(ReferralPanel);
    const request = TestBed.inject(HttpTestingController).expectOne(
      `${environment.apiUrl}/api/owner/me/referral`,
    );

    return { fixture, request, page: fixture.nativeElement as HTMLElement };
  }

  it('shares a link to the owners page with the code, and says until when it is featured', () => {
    const { fixture, request, page } = open();
    request.flush({ code: 'k7m2p9qa', published: 1, featuredUntil: '2027-03-31' });
    fixture.detectChanges();

    expect(fixture.componentInstance.path()).toBe('/proprietaire?parrain=k7m2p9qa');
    expect(page.querySelector('[role="status"]')?.textContent).toContain('2027');
    expect(page.querySelector('cm-share-button')).not.toBeNull();
  });

  it('shows nothing when the API does not answer', () => {
    const { fixture, request, page } = open();
    request.flush(null, { status: 503, statusText: 'Unavailable' });
    fixture.detectChanges();

    expect(page.querySelector('section')).toBeNull();
  });
});

describe('referrerFromQuery', () => {
  it('reads a code, whatever the case, and drops anything else', () => {
    expect(referrerFromQuery(convertToParamMap({ parrain: ' K7M2P9QA ' }))).toBe('k7m2p9qa');
    expect(referrerFromQuery(convertToParamMap({ parrain: '<script>' }))).toBeNull();
    expect(referrerFromQuery(convertToParamMap({}))).toBeNull();
  });
});
