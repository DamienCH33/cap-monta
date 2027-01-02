import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { environment } from '../../../environments/environment';
import { ReferralMemory } from '../../core/services/referral-memory';
import { Register } from './register';

describe('Register', () => {
  beforeEach(() => localStorage.clear());

  const url = `${environment.apiUrl}/api/register`;
  const account = {
    displayName: 'Alice',
    email: 'alice@example.com',
    password: 'chevalpileagrafe',
  };

  it('needs the terms, never ticked in advance, and keeps the photos a separate choice', () => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    const http = TestBed.inject(HttpTestingController);
    const page = TestBed.createComponent(Register).componentInstance;

    expect(page.form.controls.termsAccepted.value).toBe(false);
    expect(page.form.controls.socialPhotos.value).toBe(false);

    page.form.patchValue(account);
    page.submit();
    http.expectNone(url);
    expect(page.showError('termsAccepted')).toBe(true);

    page.form.patchValue({ termsAccepted: true });
    page.submit();
    const request = http.expectOne(url);
    expect(request.request.body).toEqual({
      ...account,
      heardFrom: null,
      referrer: null,
      termsAccepted: true,
      socialPhotos: false,
    });
    request.flush(null, { status: 202, statusText: 'Accepted' });
    expect(page.sent()).toBe(true);
    http.verify();
  });

  it('keeps the invitation of a link opened earlier, until the account is created', () => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    const memory = TestBed.inject(ReferralMemory);
    const http = TestBed.inject(HttpTestingController);
    memory.remember('abcd2345');

    const page = TestBed.createComponent(Register).componentInstance;
    page.form.patchValue({ ...account, termsAccepted: true });
    page.submit();
    const request = http.expectOne(url);
    expect(request.request.body).toMatchObject({ referrer: 'abcd2345' });
    request.flush(null, { status: 202, statusText: 'Accepted' });

    expect(memory.recall()).toBeNull();
  });
});
