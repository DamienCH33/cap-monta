import { Accommodation } from '../../core/models/accommodation';

/**
 * Les logements montrés sur l'accueil. D'abord ceux d'un parrainage : c'est leur récompense, même
 * complets. Les places restantes vont à ceux qui ont au moins une semaine libre dans la frise ;
 * s'il n'y en a pas assez (hors saison), aux autres, pour ne jamais laisser l'accueil vide.
 */
export function pickHighlights(
  featured: readonly Accommodation[],
  all: readonly Accommodation[],
  count: number,
): Accommodation[] {
  const slugs = new Set(featured.map((home) => home.slug));
  const others = all.filter((home) => !slugs.has(home.slug));
  const isFree = (home: Accommodation) => home.availability.some((week) => week.free);

  return [...featured, ...others.filter(isFree), ...others.filter((home) => !isFree(home))].slice(
    0,
    count,
  );
}
