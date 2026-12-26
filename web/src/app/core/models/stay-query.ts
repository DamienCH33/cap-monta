import { Params } from '@angular/router';

/** Ce que le voyageur a saisi pour son séjour : utile sur la fiche (devis), contrairement aux filtres. */
const STAY_PARAMS = [
  'arrivee',
  'depart',
  'voyageurs',
  'adultes',
  'enfants',
  'bebes',
  'animaux',
] as const;

/**
 * Les paramètres à garder d'une recherche vers une fiche : dates et voyageurs seulement. Un
 * filtre (?quartier=…) dans l'adresse d'une fiche en faisait un doublon pour Google.
 */
export function stayParams(params: Params): Params {
  return Object.fromEntries(
    STAY_PARAMS.filter((name) => params[name]).map((name) => [name, params[name]]),
  );
}
