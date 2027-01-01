/** Preuve de propriété de Google Search Console : lue sur chaque adresse, sans suivre de renvoi. */
const SEARCH_CONSOLE = /^\/google[0-9a-f]+\.html$/;

/**
 * Le site n'a qu'une adresse, celle de SITE_URL. Les autres noms qui mènent ici (l'ancienne adresse
 * de Railway, « www ») renvoient vers elle, sur la même page : un lien déjà partagé continue de
 * marcher, et Google ne voit pas le site en double.
 *
 * Seulement pour un nom connu : le contrôle de santé de Railway arrive avec le sien.
 *
 * @returns l'adresse où renvoyer, ou `null` si la demande est déjà au bon endroit
 */
export function officialAddress(
  host: string | undefined,
  url: string,
  siteUrl: string,
  knownHosts: ReadonlySet<string>,
): string | null {
  const name = host?.toLowerCase() ?? '';

  if (!knownHosts.has(name) || new URL(siteUrl).host === name) {
    return null;
  }

  return url.startsWith('/') && !SEARCH_CONSOLE.test(url) ? `${siteUrl}${url}` : null;
}
