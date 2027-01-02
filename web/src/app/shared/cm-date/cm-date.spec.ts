import { registerLocaleData } from '@angular/common';
import localeFr from '@angular/common/locales/fr';
import { LOCALE_ID } from '@angular/core';
import { TestBed } from '@angular/core/testing';

import { CmDate } from './cm-date';

describe('CmDate', () => {
  function create(): CmDate {
    registerLocaleData(localeFr);
    TestBed.configureTestingModule({
      providers: [CmDate, { provide: LOCALE_ID, useValue: 'fr' }],
    });

    return TestBed.inject(CmDate);
  }

  it('writes the first of the month the French way, and only that day', () => {
    const pipe = create();

    expect(pipe.transform('2027-02-01', 'd MMMM')).toBe('1er février');
    expect(pipe.transform('2027-06-01', 'EEEE d MMMM y')).toBe('mardi 1er juin 2027');
    expect(pipe.transform('2027-07-31', 'd MMMM')).toBe('31 juillet');
    expect(pipe.transform('2027-07-21', 'd MMM yyyy')).toBe('21 juil. 2027');
    expect(pipe.transform('2027-01-01', 'MMMM yyyy')).toBe('janvier 2027');
  });

  it('stays empty without a date', () => {
    expect(create().transform(null, 'd MMMM')).toBeNull();
  });
});
