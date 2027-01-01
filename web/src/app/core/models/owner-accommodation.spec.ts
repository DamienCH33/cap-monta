import {
  byCalendarUrgency,
  checkedLabel,
  cleanName,
  isValidName,
  OwnerAccommodation,
  ownerTitle,
} from './owner-accommodation';

describe('the name an owner gives his home', () => {
  it('is saved on one line, and can be left empty', () => {
    expect(cleanName('  Le petit  nid\nd’Évelyne ')).toBe('Le petit nid d’Évelyne');
    expect(cleanName('   ')).toBeNull();
    expect(isValidName('')).toBe(true);
  });

  it('holds neither a link, nor an email, nor markup', () => {
    for (const name of ["L'été & la mer", 'Saint-Émilion, côté plage', 'Villa 12']) {
      expect(isValidName(name), name).toBe(true);
    }
    for (const name of ['ab', 'a'.repeat(41), 'www.site.fr', 'a@b.fr', '<b>Promo</b>', '- nid']) {
      expect(isValidName(name), name).toBe(false);
    }
  });

  it('replaces the type and district in the owner space', () => {
    const item = { name: null, type: 'mobile_home', district: 'Pins', resort: 'chm' };

    expect(ownerTitle(item)).toBe('Mobil-home · Pins');
    expect(ownerTitle({ ...item, district: null })).toBe('Mobil-home · CHM Montalivet');
    expect(ownerTitle({ ...item, name: 'Le petit nid' })).toBe('Le petit nid');
  });
});

describe('calendar status of an owner accommodation', () => {
  const now = new Date(2027, 6, 15, 10, 0);

  it('says when the calendar was last checked, in days', () => {
    expect(checkedLabel(null, now)).toBe('jamais vérifié');
    expect(checkedLabel(new Date(2027, 6, 15, 8, 0).toISOString(), now)).toBe(
      "vérifié aujourd'hui",
    );
    expect(checkedLabel(new Date(2027, 6, 14, 23, 0).toISOString(), now)).toBe('vérifié hier');
    expect(checkedLabel(new Date(2027, 5, 11, 12, 0).toISOString(), now)).toBe(
      'vérifié il y a 34 jours',
    );
  });

  it('puts the calendars to check first, the never-checked ones on top', () => {
    const item = (slug: string, checkedAt: string | null, upToDate: boolean) =>
      ({ slug, calendarCheckedAt: checkedAt, calendarUpToDate: upToDate }) as OwnerAccommodation;

    const sorted = [
      item('fresh', '2027-07-10T00:00:00+00:00', true),
      item('stale', '2027-05-01T00:00:00+00:00', false),
      item('never', null, false),
    ].sort(byCalendarUrgency);

    expect(sorted.map((a) => a.slug)).toEqual(['never', 'stale', 'fresh']);
  });
});
