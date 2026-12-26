import { stayParams } from './stay-query';

describe('stayParams', () => {
  it('keeps the dates and the guests, never a search filter', () => {
    expect(
      stayParams({
        arrivee: '2027-07-10',
        depart: '2027-07-17',
        adultes: '2',
        quartier: 'medoc',
        type: 'bungalow',
        tri: 'prix',
        page: '2',
      }),
    ).toEqual({ arrivee: '2027-07-10', depart: '2027-07-17', adultes: '2' });
    expect(stayParams({ quartier: ['medoc', 'pins'] })).toEqual({});
  });
});
