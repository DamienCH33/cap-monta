import { RESORT_PATHS } from './app/core/models/resort-paths';

/**
 * llms.txt : ce qu'est le site, en quelques lignes, et où lire quoi. Aucun chiffre qui change
 * (nombre d'annonces, prix) : il serait faux dès la prochaine annonce.
 */
export function llmsText(siteUrl: string): string {
  return `# Cap Monta

> Cap Monta est un site indépendant de location entre particuliers au CHM Montalivet et à Euronat, deux domaines naturistes du Médoc, en Gironde (France). Les propriétaires publient gratuitement leur bungalow, mobil-home, caravane, chalet ou studio et tiennent leur calendrier. Les locataires leur envoient une demande et les règlent directement. Cap Monta n'est affilié ni au CHM Montalivet ni à Euronat.

Une demande n'est pas une réservation : le propriétaire répond sous 72 heures, et aucun paiement ne passe par Cap Monta.

## Louer

- [Location au CHM Montalivet](${siteUrl}${RESORT_PATHS.chm}) : quartiers, « séjour chez », règles d'accès, venir sans voiture
- [Location à Euronat](${siteUrl}${RESORT_PATHS.euronat}) : villages, plages, règles d'accès, différences avec le CHM
- [Tous les logements](${siteUrl}/recherche) : annonces, dates libres et tarifs des propriétaires
- [Comment ça marche](${siteUrl}/comment-ca-marche) : la demande, la réponse, le paiement

## Propriétaires

- [Publier un logement](${siteUrl}/proprietaire) : gratuit
- [Guide du propriétaire](${siteUrl}/proprietaire/guide)

## Autres langues

- [English](${siteUrl}/en/)
- [Nederlands](${siteUrl}/nl/)
- [Deutsch](${siteUrl}/de/)
`;
}
