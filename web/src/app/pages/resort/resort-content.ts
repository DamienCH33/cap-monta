import { RESORT_PATHS } from '../../core/models/resort-paths';
import { ResortKey } from '../../core/models/search-filters';
import { SitePhotoSlot } from '../../core/models/site-photo';
import { IconName } from '../../shared/icon/icons';

/** Un point court : une icône, un mot-clé, puis sa phrase. */
export interface ResortPoint {
  icon: IconName;
  term: string;
  text: string;
}

export interface ResortContent {
  path: string;
  title: string;
  seoTitle: string;
  seoDescription: string;
  photo: SitePhotoSlot;
  intro: string[];
  zones: { photo: SitePhotoSlot; title: string; text: string; slugs: string[] }[];
  zonesTitle: string;
  zonesLead: string;
  /**
   * Ce que le séjour coûte en plus de la location. Le CHM ne publie pas ce tarif : grille 2026 relevée
   * le 01/01/2027 dans des annonces de propriétaires concordantes. À mettre à jour chaque année.
   */
  cost: {
    title: string;
    lead: string;
    parts: ResortPoint[];
    ratesTitle: string;
    rates: { season: string; price: string }[];
    ratesUnit: string;
    ratesNote: string;
    more: ResortPoint[];
  } | null;
  beaches: { title: string; lead: string; points: ResortPoint[] } | null;
  rules: ResortPoint[];
  faq: { question: string; answer: string }[];
  sources: { label: string; url: string }[];
}

/**
 * Les pages « Location au CHM Montalivet » et « Location à Euronat ». Chaque fait vient du site
 * officiel du domaine (voir `sources`), lu le 1er janvier 2027, ou des annonces en ligne (les frais
 * d'entrée, que le CHM ne publie pas ici). Ni ambiance, ni avis : rien qu'on ne puisse vérifier.
 */
export const RESORT_CONTENT: Record<ResortKey, ResortContent> = {
  chm: {
    path: RESORT_PATHS.chm,
    title: $localize`:@@resort-page.chm.title:Louer au CHM Montalivet, entre particuliers`,
    seoTitle: $localize`:@@resort-page.chm.seo-title:Location au CHM Montalivet entre particuliers`,
    seoDescription: $localize`:@@resort-page.chm.seo-description:Bungalows et mobil-homes de particuliers au CHM Montalivet, domaine naturiste du Médoc : dates libres, quartiers, frais d’entrée, règles d’accès. Demande directe au propriétaire.`,
    photo: 'hero',
    intro: [
      $localize`:@@resort-page.chm.intro1:Le CHM Montalivet est un domaine naturiste de 200 hectares, entre la forêt et l’océan, à Vendays-Montalivet, en Gironde. Il existe depuis 1950 et donne sur deux kilomètres de plage naturiste.`,
      $localize`:@@resort-page.chm.intro2:Une partie des bungalows et des mobil-homes appartient à des particuliers, qui les louent eux-mêmes. Cap Monta réunit leurs annonces : vous voyez les dates libres, puis vous écrivez directement au propriétaire.`,
    ],
    zonesTitle: $localize`:@@resort-page.chm.zones-title:Dans quel quartier louer ?`,
    zonesLead: $localize`:@@resort-page.chm.zones-lead:Le CHM compte une vingtaine de quartiers. Pour choisir, regardez d’abord de quel côté du domaine vous voulez être.`,
    zones: [
      {
        photo: 'dunes',
        title: $localize`:@@resort-page.chm.zone1:Près des dunes et de l’océan`,
        text: $localize`:@@resort-page.chm.zone1-text:La plage est à pied. C’est le côté à choisir si vous y allez plusieurs fois par jour.`,
        slugs: ['la-lande', 'floride', 'europa', 'sables', 'ajoncs'],
      },
      {
        photo: 'central',
        title: $localize`:@@resort-page.chm.zone2:Au cœur du domaine`,
        text: $localize`:@@resort-page.chm.zone2-text:Vous êtes près des commerces du Centre co’, des piscines et des thermes. La plage se rejoint à pied ou à vélo.`,
        slugs: [
          'pins',
          'ecureuils',
          'bruyeres',
          'californie',
          'soleil',
          'polynesie',
          'gironde',
          'atlantique',
          'clairvie',
        ],
      },
      {
        photo: 'roadside',
        title: $localize`:@@resort-page.chm.zone3:Côté avenue`,
        text: $localize`:@@resort-page.chm.zone3-text:Vous êtes sous les pins, plus loin de l’océan que les autres quartiers : un vélo est pratique pour aller à la plage.`,
        slugs: ['basque', 'hawai', 'medoc', 'caraibe', 'gascogne', 'guyane', 'verdure'],
      },
    ],
    cost: {
      title: $localize`:@@resort-page.chm.fee:L’entrée du CHM se paie en plus de la location`,
      lead: $localize`:@@resort-page.chm.fee-lead:Quand vous louez à un particulier, vous payez deux choses, à deux endroits différents.`,
      parts: [
        {
          icon: 'home',
          term: $localize`:@@resort-page.chm.fee1:La location`,
          text: $localize`:@@resort-page.chm.fee1-text:vous la payez au propriétaire, comme convenu avec lui.`,
        },
        {
          icon: 'ticket',
          term: $localize`:@@resort-page.chm.fee2:L’entrée du domaine`,
          text: $localize`:@@resort-page.chm.fee2-text:vous la payez au CHM, à votre arrivée, pour chaque personne.`,
        },
      ],
      ratesTitle: $localize`:@@resort-page.chm.rates:Entrée 2026 du CHM`,
      rates: [
        {
          season: $localize`:@@resort-page.chm.rate1:Été, du 26 juin au 30 août`,
          price: $localize`:@@resort-page.chm.rate1-price:18 €`,
        },
        {
          season: $localize`:@@resort-page.chm.rate2:Printemps et automne`,
          price: $localize`:@@resort-page.chm.rate2-price:10 €`,
        },
        {
          season: $localize`:@@resort-page.chm.rate3:Hiver, de novembre à mars`,
          price: $localize`:@@resort-page.chm.rate3-price:6 €`,
        },
      ],
      ratesUnit: $localize`:@@resort-page.chm.rates-unit:Par personne et par jour, gratuit avant 11 ans. La voiture et les animaux peuvent être en plus.`,
      ratesNote: $localize`:@@resort-page.chm.rates-note:Tarifs relevés dans des annonces de propriétaires. Ceux de 2027 peuvent être plus élevés : demandez-les avant de réserver.`,
      more: [
        {
          icon: 'pencil',
          term: $localize`:@@resort-page.chm.fee4:Les mots à connaître`,
          text: $localize`:@@resort-page.chm.fee4-text:le CHM parle de « séjour chez », car vous séjournez chez un propriétaire. Sur nos annonces, c’est la « redevance du domaine ».`,
        },
        {
          icon: 'clock',
          term: $localize`:@@resort-page.chm.fee5:Au moins 48 heures avant`,
          text: $localize`:@@resort-page.chm.fee5-text:le propriétaire doit vous déclarer au CHM par écrit. Répondez-lui vite quand il vous demande vos informations.`,
        },
      ],
    },
    beaches: null,
    rules: [
      {
        icon: 'shirt-off',
        term: $localize`:@@resort-page.chm.rule1:La nudité est la règle`,
        text: $localize`:@@resort-page.chm.rule1-text:dès que le temps le permet. Elle est obligatoire à la plage, à la piscine et au parc aquatique.`,
      },
      {
        icon: 'users',
        term: $localize`:@@resort-page.chm.rule2:Vous venez seul pour la première fois ?`,
        text: $localize`:@@resort-page.chm.rule2-text:Une personne seule qui n’a jamais séjourné au CHM doit être parrainée par un résident. Parlez-en au propriétaire avant de réserver.`,
      },
      {
        icon: 'id-badge-2',
        term: $localize`:@@resort-page.chm.rule3:Pièce d’identité et badge`,
        text: $localize`:@@resort-page.chm.rule3-text:prenez votre pièce d’identité pour l’arrivée. Le CHM vous remet un badge à votre nom, avec photo, à garder sur vous.`,
      },
      {
        icon: 'flame-off',
        term: $localize`:@@resort-page.chm.rule4:Barbecue au charbon interdit`,
        text: $localize`:@@resort-page.chm.rule4-text:à cause du risque de feu de forêt. Les feux de bois aussi.`,
      },
      {
        icon: 'car',
        term: $localize`:@@resort-page.chm.rule5:Voiture`,
        text: $localize`:@@resort-page.chm.rule5-text:elle est enregistrée à l’accueil. On roule à 10 km/h, et pas du tout entre 0 h 30 et 6 h.`,
      },
      {
        icon: 'paw',
        term: $localize`:@@resort-page.chm.rule6:Animaux`,
        text: $localize`:@@resort-page.chm.rule6-text:chiens et chats doivent être vaccinés, identifiés, tenus en laisse et jamais laissés seuls. Ils n’entrent pas dans les lieux publics : Centre co’, piscine, parc aquatique. Les chiens ne vont pas sur la plage aux heures de surveillance, et ceux de catégories 1 et 2 sont interdits. Vérifiez aussi que le propriétaire accepte les animaux.`,
      },
      {
        icon: 'camera-off',
        term: $localize`:@@resort-page.chm.rule7:Photos`,
        text: $localize`:@@resort-page.chm.rule7-text:seulement dans le cadre de votre famille, jamais d’autres personnes.`,
      },
    ],
    faq: [
      {
        question: $localize`:@@resort-page.chm.faq1:Faut-il être naturiste pour louer au CHM Montalivet ?`,
        answer: $localize`:@@resort-page.chm.faq1-text:Oui. Le règlement du CHM réserve le domaine aux naturistes, y compris quand on loge chez un propriétaire. Si c’est votre première fois, dites-le à l’accueil : le CHM accompagne les débutants.`,
      },
      {
        question: $localize`:@@resort-page.chm.faq2:Les prix sont-ils les mêmes que ceux du CHM ?`,
        answer: $localize`:@@resort-page.chm.faq2-text:Pas forcément : chaque propriétaire fixe les siens. Pour comparer, prenez les mêmes dates et ajoutez l’entrée du domaine au prix de la location.`,
      },
      {
        question: $localize`:@@resort-page.chm.faq3:Comment venir sans voiture ?`,
        answer: $localize`:@@resort-page.chm.faq3-text:Prenez le train TER de Bordeaux Saint-Jean à Lesparre-Médoc, puis le bus 4213 en direction de Grayan jusqu’à l’arrêt « Vendays-Montalivet – CHM ». Vérifiez les horaires avant de partir. Sur place, on trouve des commerces, des restaurants et un loueur de vélos.`,
      },
      {
        question: $localize`:@@resort-page.chm.faq4:La plage est-elle surveillée ?`,
        answer: $localize`:@@resort-page.chm.faq4-text:Oui, en saison. En 2026, la Plage 1 était surveillée tous les jours du 6 juin au 13 septembre, et la Plage 2 du 4 juillet au 30 août. Les dates 2027 sont à vérifier auprès du CHM.`,
      },
      {
        question: $localize`:@@resort-page.chm.faq5:Cap Monta est-il le site du CHM Montalivet ?`,
        answer: $localize`:@@resort-page.independent:Non. Cap Monta est un site indépendant de location entre particuliers au CHM Montalivet et à Euronat. Les propriétaires publient gratuitement, sans commission, et les locataires règlent directement avec eux. Cap Monta n’est affilié ni au CHM ni à Euronat.`,
      },
    ],
    sources: [
      {
        label: $localize`:@@resort-page.chm.source1:Règlement intérieur du CHM`,
        url: 'https://www.chm-montalivet.com/reglement-interieur/',
      },
      {
        label: $localize`:@@resort-page.chm.source2:Plages du CHM`,
        url: 'https://www.chm-montalivet.com/plages-naturistes/',
      },
      {
        label: $localize`:@@resort-page.chm.source3:Venir au CHM`,
        url: 'https://www.chm-montalivet.com/contact/',
      },
    ],
  },
  euronat: {
    path: RESORT_PATHS.euronat,
    title: $localize`:@@resort-page.euronat.title:Louer à Euronat, entre particuliers`,
    seoTitle: $localize`:@@resort-page.euronat.seo-title:Location à Euronat entre particuliers`,
    seoDescription: $localize`:@@resort-page.euronat.seo-description:Louer un chalet de particulier à Euronat, village naturiste du Médoc : villages, plages, règles d’accès et différences avec le CHM Montalivet.`,
    photo: 'euronat-beach',
    intro: [
      $localize`:@@resort-page.euronat.intro1:Euronat est un village naturiste de 335 hectares, dans une pinède de Grayan-et-l’Hôpital, en Gironde. Il donne sur 1,5 km de plage naturiste, à 4 km de Montalivet.`,
      $localize`:@@resort-page.euronat.intro2:On y trouve des chalets, des villas et des mobil-homes, dont certains sont loués par leurs propriétaires. Cap Monta débute à Euronat : il y a encore peu d’annonces, et nous préférons vous le dire.`,
    ],
    zonesTitle: $localize`:@@resort-page.euronat.zones-title:Où loger à Euronat ?`,
    zonesLead: $localize`:@@resort-page.euronat.zones-lead:Une allée de 2,5 km va de l’entrée jusqu’à la plage. Votre village décide donc de ce que vous ferez à pied ou à vélo.`,
    zones: [
      {
        photo: 'euronat-beach',
        title: $localize`:@@resort-page.euronat.zone1:Côté plage`,
        text: $localize`:@@resort-page.euronat.zone1-text:Les villages Amérique du Nord, Amérique du Sud, Afrique et Afrique II sont les plus proches de l’océan.`,
        slugs: [
          'euronat-amerique-du-nord',
          'euronat-amerique-du-sud',
          'euronat-afrique',
          'euronat-afrique-ii',
        ],
      },
      {
        photo: 'euronat-village',
        title: $localize`:@@resort-page.euronat.zone2:Côté village`,
        text: $localize`:@@resort-page.euronat.zone2-text:Europe, Asie et Océanie sont près des commerces et des restaurants.`,
        slugs: ['euronat-europe', 'euronat-asie', 'euronat-oceanie'],
      },
      {
        photo: 'euronat-camping',
        title: $localize`:@@resort-page.euronat.zone3:Côté camping`,
        text: $localize`:@@resort-page.euronat.zone3-text:Polynésie et les parcs de mobil-homes (Lauriers, Mélèzes, Oyats, Acacias, Mimosas, Châtaigniers, Albizzias) sont plus près de l’accueil.`,
        slugs: ['euronat-polynesie'],
      },
    ],
    cost: null,
    beaches: {
      title: $localize`:@@resort-page.euronat.beaches:Trois plages, trois usages`,
      lead: $localize`:@@resort-page.euronat.beaches-lead:La nudité est obligatoire sur les trois.`,
      points: [
        {
          icon: 'beach',
          term: $localize`:@@resort-page.euronat.beach1:Plage centrale`,
          text: $localize`:@@resort-page.euronat.beach1-text:surveillée de mi-juin à mi-septembre.`,
        },
        {
          icon: 'beach',
          term: $localize`:@@resort-page.euronat.beach2:Plage Sud`,
          text: $localize`:@@resort-page.euronat.beach2-text:surveillée du 1er juillet au 31 août.`,
        },
        {
          icon: 'paw',
          term: $localize`:@@resort-page.euronat.beach3:Plage Nord`,
          text: $localize`:@@resort-page.euronat.beach3-text:non surveillée. C’est la seule où les animaux sont tolérés.`,
        },
      ],
    },
    rules: [
      {
        icon: 'users',
        term: $localize`:@@resort-page.euronat.rule1:Vous venez seul ?`,
        text: $localize`:@@resort-page.euronat.rule1-text:Euronat demande une licence naturiste en cours de validité, ou la preuve d’un séjour dans un autre centre naturiste en France.`,
      },
      {
        icon: 'id-badge-2',
        term: $localize`:@@resort-page.euronat.rule2:À l’arrivée`,
        text: $localize`:@@resort-page.euronat.rule2-text:prévoyez une pièce d’identité, le numéro de votre plaque et, si vous avez un animal, son carnet de vaccination et son certificat d’identification.`,
      },
      {
        icon: 'ticket',
        term: $localize`:@@resort-page.euronat.rule3:Les frais du domaine`,
        text: $localize`:@@resort-page.euronat.rule3-text:demandez au propriétaire, avant de réserver, ce qu’il vous restera à payer à Euronat en plus de la location.`,
      },
      {
        icon: 'paw',
        term: $localize`:@@resort-page.euronat.rule4:Animaux`,
        text: $localize`:@@resort-page.euronat.rule4-text:déclarez-les à l’accueil. Ils doivent être vaccinés, identifiés, tenus en laisse et jamais laissés seuls. Ils sont interdits sur la plage centrale et la plage Sud. Vérifiez aussi que le propriétaire les accepte.`,
      },
    ],
    faq: [
      {
        question: $localize`:@@resort-page.euronat.faq1:Que trouve-t-on sur place à Euronat ?`,
        answer: $localize`:@@resort-page.euronat.faq1-text:Plus de 20 commerces et services, dont une boulangerie, des supérettes et des restaurants, des piscines et un centre de thalassothérapie naturiste. En 2026, la piscine était ouverte du 1er avril au 31 octobre et la thalasso du 2 avril au 30 octobre.`,
      },
      {
        question: $localize`:@@resort-page.euronat.faq2:Comment aller à Euronat sans voiture ?`,
        answer: $localize`:@@resort-page.euronat.faq2-text:En juillet et en août, prenez le train de Bordeaux à Lesparre, puis un bus jusqu’à Euronat. Le reste de l’année, Euronat conseille le train jusqu’à Soulac-sur-Mer, à 11 km, puis un taxi.`,
      },
      {
        question: $localize`:@@resort-page.euronat.faq3:Cap Monta est-il le site d’Euronat ?`,
        answer: $localize`:@@resort-page.independent:Non. Cap Monta est un site indépendant de location entre particuliers au CHM Montalivet et à Euronat. Les propriétaires publient gratuitement, sans commission, et les locataires règlent directement avec eux. Cap Monta n’est affilié ni au CHM ni à Euronat.`,
      },
    ],
    sources: [
      {
        label: $localize`:@@resort-page.euronat.source1:Le village d’Euronat`,
        url: 'https://www.euronat.com/village-naturiste-france/',
      },
      {
        label: $localize`:@@resort-page.euronat.source2:Plages d’Euronat`,
        url: 'https://www.euronat.com/village-naturiste-france/plages-naturistes-gironde/',
      },
      {
        label: $localize`:@@resort-page.euronat.source3:Questions fréquentes d’Euronat`,
        url: 'https://www.euronat.com/faq-euronat/',
      },
    ],
  },
};

/** « CHM ou Euronat ? », sur la page Euronat. */
export const RESORT_COMPARISON: { label: string; chm: string; euronat: string }[] = [
  {
    label: $localize`:@@resort-page.cmp1:Commune`,
    chm: 'Vendays-Montalivet',
    euronat: 'Grayan-et-l’Hôpital',
  },
  { label: $localize`:@@resort-page.cmp2:Depuis`, chm: '1950', euronat: '1975' },
  {
    label: $localize`:@@resort-page.cmp3:Superficie`,
    chm: $localize`:@@resort-page.cmp3-chm:200 hectares`,
    euronat: $localize`:@@resort-page.cmp3-euronat:335 hectares`,
  },
  {
    label: $localize`:@@resort-page.cmp4:Plage naturiste`,
    chm: $localize`:@@resort-page.cmp4-chm:2 km, 2 accès`,
    euronat: $localize`:@@resort-page.cmp4-euronat:1,5 km, 3 accès`,
  },
  {
    label: $localize`:@@resort-page.cmp5:Bien-être`,
    chm: $localize`:@@resort-page.cmp5-chm:Thermes`,
    euronat: $localize`:@@resort-page.cmp5-euronat:Thalasso`,
  },
  {
    label: $localize`:@@resort-page.cmp6:Première fois, seul`,
    chm: $localize`:@@resort-page.cmp6-chm:Parrainage d’un résident`,
    euronat: $localize`:@@resort-page.cmp6-euronat:Licence naturiste ou preuve de séjour`,
  },
];
