import { officialAddress } from './site-address';

describe('officialAddress', () => {
  const site = 'https://www.capmonta.fr';
  const hosts = new Set(['www.capmonta.fr', 'cap-monta.up.railway.app']);
  const from = (host: string | undefined, url: string) => officialAddress(host, url, site, hosts);

  it('sends the other names to the same page of the site, parameters included', () => {
    expect(from('cap-monta.up.railway.app', '/en/logement/pins?utm_source=facebook')).toBe(
      'https://www.capmonta.fr/en/logement/pins?utm_source=facebook',
    );
    expect(from('CAP-MONTA.up.railway.app', '/')).toBe('https://www.capmonta.fr/');
  });

  it('leaves the site itself alone, and the names it does not know', () => {
    expect(from('www.capmonta.fr', '/recherche')).toBeNull();
    // Le contrôle de santé de Railway doit recevoir un 200, pas un renvoi.
    expect(from('healthcheck.railway.app', '/robots.txt')).toBeNull();
    expect(from(undefined, '/')).toBeNull();
  });

  it('never leads to another site', () => {
    expect(from('cap-monta.up.railway.app', '//pirate.example')).toBe(
      'https://www.capmonta.fr//pirate.example',
    );
    expect(from('cap-monta.up.railway.app', 'http://pirate.example/')).toBeNull();
  });

  it('keeps the proof of ownership of Search Console readable on every name', () => {
    expect(from('cap-monta.up.railway.app', '/google98924236e6847b15.html')).toBeNull();
  });
});
