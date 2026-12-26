import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';

import { environment } from '../../../../environments/environment';
import { AuthService } from '../../../core/services/auth';
import { TermsNotice } from './terms-notice';

describe('TermsNotice', () => {
  const url = `${environment.apiUrl}/api/owner/me/terms`;
  let fixture: ComponentFixture<TermsNotice>;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(TermsNotice);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  const element = () => fixture.nativeElement as HTMLElement;

  it('never ticks the photos in advance, and accepts the terms without them', () => {
    expect(element().querySelector('input')?.checked).toBe(false);

    element().querySelector('button')?.click();

    const request = http.expectOne(url);
    expect(request.request.body).toEqual({ termsAccepted: true, socialPhotos: false });
    request.flush({
      email: 'alice@example.com',
      displayName: 'Alice',
      phone: null,
      verified: true,
      termsAccepted: true,
      socialPhotos: false,
    });
    expect(TestBed.inject(AuthService).currentOwner()?.termsAccepted).toBe(true);
  });

  it('sends the photo choice when ticked, and says when it failed', async () => {
    element().querySelector('input')?.click();
    element().querySelector('button')?.click();

    const request = http.expectOne(url);
    expect(request.request.body).toEqual({ termsAccepted: true, socialPhotos: true });
    request.flush(null, { status: 500, statusText: 'Server Error' });

    await fixture.whenStable();
    expect(element().querySelector('[role="alert"]')).not.toBeNull();
  });
});
