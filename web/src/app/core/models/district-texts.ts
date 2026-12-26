/**
 * La présentation des quartiers du CHM, par slug, vérifiée le 26/12/2026 sur chm-montalivet.com
 * (La Lande, Pins, Bruyères, Écureuils) et, pour le reste, dans les annonces des propriétaires. Un
 * temps de marche n'est donné que si une annonce du quartier donne un temps ou une distance. Pas d'ambiance (« calme »,
 * « animé ») : elle dépend de l'allée. Un quartier absent d'ici garde le texte de sa zone.
 */
export const DISTRICT_TEXTS: Record<string, string> = {
  'la-lande': $localize`:@@district.text.la-lande:La Lande est l'un des quartiers les plus proches de l'océan : le bas du quartier est à deux pas de la plage et du parc aquatique, côté Plage 1.`,
  pins: $localize`:@@district.text.pins:Pins est proche de la Plage 2 et du tir à l'arc, en bordure d'une zone restée sauvage. À vélo, les commerces du Centre co' et le parc aquatique sont tout près.`,
  ecureuils: $localize`:@@district.text.ecureuils:Écureuils est un grand quartier, du côté de la Plage 2. La zone de location du CHM y est piétonne : les voitures se garent autour.`,
  bruyeres: $localize`:@@district.text.bruyeres:Bruyères est juste à côté du Centre co', avec ses commerces, ses restaurants et ses services. Le parc aquatique et la Plage 1 sont proches aussi.`,
  polynesie: $localize`:@@district.text.polynesie:Polynésie se trouve entre les commerces du Centre co' et la piscine, du côté de la Plage 1. Comptez une dizaine de minutes à pied jusqu'à la plage, selon l'emplacement.`,
  hawai: $localize`:@@district.text.hawai:Hawaï est près de l'Espace Robert Poulain : clubs enfants, tennis, terrains de sport et ateliers. Comptez au moins dix minutes à pied jusqu'à la plage et aux commerces, selon l'emplacement.`,
  medoc: $localize`:@@district.text.medoc:Médoc est proche de l'entrée principale et des terrains de sport, entre la piscine couverte et les commerces du Centre co'. Comptez une dizaine de minutes à pied jusqu'à la plage, selon l'emplacement.`,
};
