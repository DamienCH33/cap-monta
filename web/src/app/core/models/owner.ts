/** Le propriétaire connecté, tel que /api/login et /api/owner/me le renvoient. */
export interface Owner {
  email: string;
  displayName: string;
  phone: string | null;
  /** Faux tant que l'adresse email n'a pas été confirmée : il ne peut pas publier. */
  verified: boolean;
  /** A accepté la version actuelle des conditions générales : sinon, il ne peut pas publier. */
  termsAccepted: boolean;
  /** Accord séparé : ses photos d'annonce sur les réseaux de Cap Monta. */
  socialPhotos: boolean;
}
