import { RenderMode, ServerRoute } from '@angular/ssr';

/**
 * Ces pages ne sont remplies que dans le navigateur : leur balise « noindex » n'existe pas dans
 * le HTML envoyé. L'en-tête le dit à Google dès la première lecture.
 */
const NOINDEX = { 'X-Robots-Tag': 'noindex, follow' };

export const serverRoutes: ServerRoute[] = [
  // Pages privées : rendues dans le navigateur uniquement. Le serveur n'a pas le
  // cookie de session, il conclurait toujours « personne n'est connecté ».
  { path: 'connexion', renderMode: RenderMode.Client, headers: NOINDEX },
  { path: 'inscription', renderMode: RenderMode.Client, headers: NOINDEX },
  { path: 'mot-de-passe-oublie', renderMode: RenderMode.Client, headers: NOINDEX },
  { path: 'nouveau-mot-de-passe', renderMode: RenderMode.Client, headers: NOINDEX },
  { path: 'mon-espace', renderMode: RenderMode.Client, headers: NOINDEX },
  { path: 'mon-espace/**', renderMode: RenderMode.Client, headers: NOINDEX },
  // Lien privé du voyageur : rien à indexer, et la clé n'a pas à passer par le serveur de rendu.
  { path: 'demande/**', renderMode: RenderMode.Client, headers: NOINDEX },
  // Lien privé d'une alerte « Prévenez-moi » : même règle.
  { path: 'alerte/**', renderMode: RenderMode.Client, headers: NOINDEX },
  // Liens du rappel de calendrier : même règle.
  { path: 'calendrier-a-jour/**', renderMode: RenderMode.Client, headers: NOINDEX },
  // Liste lue dans le navigateur (demandes retenues sur cet appareil) : rien à rendre côté serveur.
  { path: 'mes-demandes', renderMode: RenderMode.Client, headers: NOINDEX },
  { path: 'favoris', renderMode: RenderMode.Client, headers: NOINDEX },

  // Tout le reste est rendu côté serveur : c'est ce qui rend le site indexable.
  { path: '**', renderMode: RenderMode.Server },
];
