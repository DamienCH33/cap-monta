import { LANGS } from './app/core/i18n/lang';

const languages = LANGS.map((lang) => lang.prefix).filter(Boolean);

/** Aucune route ne reconnaît ce chemin : c'est la page 404 du site qui s'affiche. */
const UNKNOWN_PAGE = '/adresse-illisible';

/** « /logement/%FF » : une adresse qu'on ne peut pas décoder ne mène à aucune page. */
function isMalformed(path: string): boolean {
  try {
    decodeURIComponent(path);

    return false;
  } catch {
    return true;
  }
}

/**
 * La bonne adresse, ou `null` s'il n'y a rien à corriger :
 * - « /en » sans barre finale : l'accueil d'une langue vit à « /en/ » (canonique, sitemap) ;
 * - une adresse indécodable : express.static puis Angular échouaient dessus, et le visiteur
 *   voyait une page d'erreur brute (500). Il arrive sur la page 404, dans sa langue ;
 * - « //ailleurs.fr » : lu comme l'adresse d'un autre site, d'où une erreur 500. Une seule barre
 *   au début, jamais deux : la redirection ne peut pas sortir du site.
 */
export function correctAddress(url: string): string | null {
  const [path] = url.split('?', 1);

  if (/^[/\\]{2,}/.test(path)) {
    return url.replace(/^[/\\]+/, '/');
  }

  if (languages.includes(path)) {
    // Les paramètres suivent (liens de campagne : « /en?utm_source=… »).
    return `${path}/${url.slice(path.length)}`;
  }

  if (isMalformed(path)) {
    const language = languages.find((prefix) => path.startsWith(`${prefix}/`)) ?? '';

    return `${language}${UNKNOWN_PAGE}`;
  }

  return null;
}
