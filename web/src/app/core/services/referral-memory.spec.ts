import { TestBed } from '@angular/core/testing';

import { ReferralMemory } from './referral-memory';

describe('ReferralMemory', () => {
  const KEY = 'cap-monta.parrain';

  beforeEach(() => localStorage.clear());
  afterEach(() => vi.useRealTimers());

  it('keeps the last invitation for 30 days, then drops it', () => {
    vi.useFakeTimers({ now: new Date('2027-01-02T12:00:00Z') });
    const memory = TestBed.inject(ReferralMemory);
    expect(memory.recall()).toBeNull();

    memory.remember('abcd2345');
    memory.remember('wxyz6789');
    vi.setSystemTime(new Date('2027-01-31T12:00:00Z'));
    expect(memory.recall()).toBe('wxyz6789');

    vi.setSystemTime(new Date('2027-02-02T12:00:00Z'));
    expect(memory.recall()).toBeNull();
    expect(localStorage.getItem(KEY)).toBeNull();
  });

  it('forgets on demand, and ignores a corrupted or forged storage', () => {
    const memory = TestBed.inject(ReferralMemory);
    memory.remember('abcd2345');
    memory.forget();
    expect(memory.recall()).toBeNull();

    localStorage.setItem(KEY, '{not json');
    expect(memory.recall()).toBeNull();

    localStorage.setItem(KEY, JSON.stringify({ code: '<script>', until: Date.now() + 1000 }));
    expect(memory.recall()).toBeNull();
  });
});
