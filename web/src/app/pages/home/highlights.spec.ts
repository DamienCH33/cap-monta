import { Accommodation } from '../../core/models/accommodation';
import { pickHighlights } from './highlights';

describe('pickHighlights', () => {
  const home = (slug: string, ...free: boolean[]) =>
    ({ slug, availability: free.map((week) => ({ free: week })) }) as unknown as Accommodation;
  const slugs = (homes: Accommodation[]) => homes.map(({ slug }) => slug);

  const full = home('full', false, false);
  const free = home('free', false, true);
  const other = home('other', true, true);

  it('fills the page with homes that still have a free week', () => {
    expect(slugs(pickHighlights([], [full, free, other], 2))).toEqual(['free', 'other']);
  });

  it('always shows a referral first, even fully booked, and never twice', () => {
    expect(slugs(pickHighlights([full], [full, free, other], 3))).toEqual([
      'full',
      'free',
      'other',
    ]);
  });

  it('never leaves the page empty when nothing is free', () => {
    expect(slugs(pickHighlights([], [full, home('closed')], 3))).toEqual(['full', 'closed']);
  });
});
