import { TestBed } from '@angular/core/testing';
import { describe, expect, it } from 'vitest';

import { GuestPicker } from './guest-picker';

describe('GuestPicker', () => {
  it('va jusqu’à 12 voyageurs, la plus grande capacité d’un logement', () => {
    const picker = TestBed.createComponent(GuestPicker).componentInstance;
    picker.value.set({ adults: 8, children: 3, infants: 0, pets: 0 });

    picker.increment('children');
    picker.increment('adults');

    expect(picker.value()).toEqual({ adults: 8, children: 4, infants: 0, pets: 0 });
  });
});
