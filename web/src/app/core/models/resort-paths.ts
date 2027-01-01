import type { ResortKey } from './search-filters';

/**
 * La page de présentation de chaque domaine, en français seulement. Dans un fichier à part : le
 * serveur la lit aussi (sitemap, llms.txt), sans les textes traduits de search-filters.ts.
 */
export const RESORT_PATHS: Record<ResortKey, string> = {
  chm: '/location-chm-montalivet',
  euronat: '/location-euronat',
};
