import { ParamMap } from '@angular/router';

/** L'invitation du propriétaire connecté : /api/owner/me/referral. */
export interface Referral {
  code: string;
  /** Combien de propriétaires invités ont mis une annonce en ligne. */
  published: number;
  /** « 2027-03-31 » tant que son annonce est mise en avant, sinon null. */
  featuredUntil: string | null;
}

/** Le code d'un lien d'invitation (?parrain=…), porté de /proprietaire à l'inscription. */
export function referrerFromQuery(params: ParamMap): string | null {
  const code = params.get('parrain')?.trim().toLowerCase() ?? '';

  return /^[a-z0-9]{4,12}$/.test(code) ? code : null;
}
