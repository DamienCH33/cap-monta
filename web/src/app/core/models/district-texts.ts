/**
 * La présentation des quartiers du CHM, par slug. Situation seulement, d'après le plan officiel
 * 2026, la FAQ du CHM (zone piétonne d'Écureuils) et les annonces des propriétaires. Les temps de
 * marche sont des ordres de grandeur. Pas d'ambiance (« calme », « animé ») : les sources se
 * contredisent, elle dépend de l'allée. Un quartier absent d'ici garde le texte de sa zone.
 */
export const DISTRICT_TEXTS: Record<string, string> = {
  'la-lande': $localize`:@@district.text.la-lande:La Lande est l'un des quartiers les plus proches de l'océan : l'accès à la Plage 1 et le parc aquatique sont à quelques minutes à pied, selon l'emplacement. Les commerces du Centre co' se rejoignent aussi à pied, vers l'intérieur du domaine.`,
  pins: $localize`:@@district.text.pins:Pins est côté sud du domaine, près de l'accès à la Plage 2, du tir à l'arc et de la zone nature. Comptez une dizaine de minutes à pied jusqu'à la plage, selon l'emplacement. À vélo, les commerces et le parc aquatique sont tout près.`,
  ecureuils: $localize`:@@district.text.ecureuils:Écureuils est un grand quartier du centre-sud du domaine, du côté de la Plage 2. Comptez dix à quinze minutes à pied jusqu'à la plage, selon l'emplacement. Une partie du quartier est piétonne : les voitures se garent autour.`,
  bruyeres: $localize`:@@district.text.bruyeres:Bruyères touche le Centre co' : commerces, restaurants et services sont à quelques minutes à pied. La Plage 1 et le parc aquatique sont vers l'ouest : comptez dix à quinze minutes à pied, selon l'emplacement.`,
  polynesie: $localize`:@@district.text.polynesie:Polynésie se trouve entre les commerces du Centre co' et la piscine couverte, avec les thermes à côté. Comptez une dizaine de minutes à pied jusqu'à la plage, selon l'emplacement.`,
  hawai: $localize`:@@district.text.hawai:Hawaï est côté est du domaine, près de l'Espace Robert Poulain : clubs enfants, terrains de sport et animations. C'est l'un des quartiers les plus éloignés de la plage : le vélo est pratique pour y aller.`,
  medoc: $localize`:@@district.text.medoc:Médoc est côté est du domaine, près de l'entrée principale, des terrains de sport et des commerces du Centre co'. Comptez une dizaine de minutes à pied jusqu'à la plage, selon l'emplacement.`,
};
