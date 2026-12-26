import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter, UrlSegment } from '@angular/router';

import { environment } from '../../../environments/environment';
import { CalendarReminderPage } from './calendar-reminder';

describe('CalendarReminderPage', () => {
  const api = `${environment.apiUrl}/api/calendar-reminders/cle.signee`;
  let http: HttpTestingController;
  let fixture: ComponentFixture<CalendarReminderPage>;

  function open(...path: string[]): HTMLElement {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: {
            snapshot: {
              paramMap: convertToParamMap({ token: 'cle.signee' }),
              url: ['calendrier-a-jour', 'cle.signee', ...path].map((p) => new UrlSegment(p, {})),
            },
          },
        },
      ],
    });
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(CalendarReminderPage);
    fixture.detectChanges();

    return fixture.nativeElement as HTMLElement;
  }

  afterEach(() => http.verify());

  it('confirms on arrival: the click in the email is enough', () => {
    const page = open();
    const request = http.expectOne(`${api}/confirm`);
    expect(request.request.method).toBe('POST');
    request.flush({ listings: [{ slug: 'pins', title: 'Bungalow · Europa' }] });
    fixture.detectChanges();

    expect(page.querySelector('a[href="/logement/pins"]')?.textContent).toContain('Europa');
  });

  it('sends an expired link to the owner space, and lets a network error be retried', () => {
    const page = open();
    http.expectOne(`${api}/confirm`).flush(null, { status: 503, statusText: 'Unavailable' });
    fixture.detectChanges();
    expect(page.querySelector('[role="alert"]')).not.toBeNull();

    page.querySelector('button')?.click();
    http.expectOne(`${api}/confirm`).flush(null, { status: 404, statusText: 'Not Found' });
    fixture.detectChanges();
    expect(page.querySelector('a[href="/mon-espace"]')).not.toBeNull();
  });

  it('stops the reminder only after the button, never on arrival', () => {
    const page = open('arreter');
    http.expectNone(() => true);

    page.querySelector('button')?.click();
    http.expectOne(`${api}/stop`).flush(null);
    fixture.detectChanges();

    expect(page.querySelector('[role="status"]')).not.toBeNull();
    expect(page.querySelector('button')).toBeNull();
  });
});
