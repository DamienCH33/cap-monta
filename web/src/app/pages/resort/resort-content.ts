import { RESORT_PATHS } from '../../core/models/resort-paths';
import { ResortKey } from '../../core/models/search-filters';
import { SitePhotoSlot } from '../../core/models/site-photo';

export interface ResortSection {
  title: string;
  paragraphs: string[];
  /** Points courts : un mot-clé en gras, puis sa phrase. */
  points?: { term: string; text: string }[];
}

export interface ResortContent {
  path: string;
  title: string;
  seoTitle: string;
  seoDescription: string;
  photo: SitePhotoSlot;
  intro: string[];
  zones: { title: string; text: string; slugs: string[] }[];
  zonesTitle: string;
  zonesLead: string;
  sections: ResortSection[];
  faq: { question: string; answer: string }[];
  sources: { label: string; url: string }[];
}

/**
 * Les pages « Location au CHM Montalivet » et « Location à Euronat », en français seulement.
 * Chaque fait vient du site officiel du domaine (voir `sources`), lu le 1er janvier 2027, ou des
 * annonces en ligne. Ni prix du domaine, ni ambiance, ni avis : rien qu'on ne puisse vérifier.
 */
export const RESORT_CONTENT: Record<ResortKey, ResortContent> = {
  chm: {
    path: RESORT_PATHS.chm,
    title: 'Louer au CHM Montalivet, entre particuliers',
    seoTitle: 'Location au CHM Montalivet entre particuliers',
    seoDescription:
      'Bungalows et mobil-homes de particuliers au CHM Montalivet, domaine naturiste du Médoc : dates libres, quartiers, « séjour chez », règles d’accès. Demande directe au propriétaire.',
    photo: 'hero',
    intro: [
      'Le CHM Montalivet est un domaine naturiste de 200 hectares, entre la forêt et l’océan, à Vendays-Montalivet, en Gironde. Il existe depuis 1950 et donne sur deux kilomètres de plage naturiste.',
      'Une partie des bungalows et des mobil-homes appartient à des particuliers, qui les louent eux-mêmes. Cap Monta réunit leurs annonces : vous voyez les dates libres, puis vous écrivez directement au propriétaire.',
    ],
    zonesTitle: 'Dans quel quartier louer ?',
    zonesLead:
      'Le CHM compte une vingtaine de quartiers. Pour choisir, regardez d’abord de quel côté du domaine vous voulez être.',
    zones: [
      {
        title: 'Près des dunes et de l’océan',
        text: 'La plage est à pied. C’est le côté à choisir si vous y allez plusieurs fois par jour.',
        slugs: ['la-lande', 'floride', 'europa', 'sables', 'ajoncs'],
      },
      {
        title: 'Au cœur du domaine',
        text: 'Vous êtes près des commerces du Centre co’, des piscines et des thermes. La plage se rejoint à pied ou à vélo.',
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
        title: 'Côté avenue',
        text: 'Vous êtes sous les pins, plus loin de l’océan que les autres quartiers : un vélo est pratique pour aller à la plage.',
        slugs: ['basque', 'hawai', 'medoc', 'caraibe', 'gascogne', 'guyane', 'verdure'],
      },
    ],
    sections: [
      {
        title: 'Le « séjour chez » : ce que vous payez en plus',
        paragraphs: [
          'Quand vous louez à un particulier, vous payez deux choses, à deux endroits différents.',
        ],
        points: [
          {
            term: 'La location',
            text: 'vous la réglez au propriétaire, comme convenu avec lui.',
          },
          {
            term: 'Le « séjour chez »',
            text: 'vous le réglez au CHM. C’est l’entrée dans le domaine des personnes logées chez un propriétaire. D’après les annonces, il donne accès aux piscines et aux animations, et son prix dépend du nombre de personnes, de la durée et de la période. Sur une annonce, il peut s’appeler « redevance du domaine ».',
          },
          {
            term: 'Avant de réserver',
            text: 'demandez au propriétaire, ou à l’accueil du CHM, le tarif du « séjour chez » pour vos dates.',
          },
          {
            term: 'Au moins 48 heures avant',
            text: 'le propriétaire doit vous déclarer au CHM par écrit. Répondez-lui vite quand il vous demande vos informations.',
          },
        ],
      },
      {
        title: 'Ce qu’il faut savoir avant de venir',
        paragraphs: [],
        points: [
          {
            term: 'La nudité est la règle',
            text: 'dès que le temps le permet. Elle est obligatoire à la plage, à la piscine et au parc aquatique.',
          },
          {
            term: 'Vous venez seul pour la première fois ?',
            text: 'Une personne seule qui n’a jamais séjourné au CHM doit être parrainée par un résident. Parlez-en au propriétaire avant de réserver.',
          },
          {
            term: 'Pièce d’identité et badge',
            text: 'prenez votre pièce d’identité pour l’arrivée. Le CHM vous remet un badge à votre nom, avec photo, à garder sur vous.',
          },
          {
            term: 'Barbecue au charbon interdit',
            text: 'à cause du risque de feu de forêt. Les feux de bois aussi.',
          },
          {
            term: 'Voiture',
            text: 'elle est enregistrée à l’accueil. On roule à 10 km/h, et pas du tout entre 0 h 30 et 6 h.',
          },
          {
            term: 'Chien',
            text: 'tenu en laisse, vacciné et identifié. Les chiens de catégories 1 et 2 sont interdits. Vérifiez aussi que le propriétaire accepte les animaux.',
          },
          {
            term: 'Photos',
            text: 'seulement dans le cadre de votre famille, jamais d’autres personnes.',
          },
        ],
      },
    ],
    faq: [
      {
        question: 'Faut-il être naturiste pour louer au CHM Montalivet ?',
        answer:
          'Oui. Le règlement du CHM réserve le domaine aux naturistes, y compris quand on loge chez un propriétaire. Si c’est votre première fois, dites-le à l’accueil : le CHM accompagne les débutants.',
      },
      {
        question: 'Les prix sont-ils les mêmes que ceux du CHM ?',
        answer:
          'Pas forcément : chaque propriétaire fixe les siens. Pour comparer, prenez les mêmes dates et ajoutez le « séjour chez » au prix de la location.',
      },
      {
        question: 'Comment venir sans voiture ?',
        answer:
          'Prenez le train TER de Bordeaux Saint-Jean à Lesparre-Médoc, puis le bus 4213 en direction de Grayan jusqu’à l’arrêt « Vendays-Montalivet – CHM ». Vérifiez les horaires avant de partir. Sur place, on trouve des commerces, des restaurants et un loueur de vélos.',
      },
      {
        question: 'La plage est-elle surveillée ?',
        answer:
          'Oui, en saison. En 2026, la Plage 1 était surveillée tous les jours du 6 juin au 13 septembre, et la Plage 2 du 4 juillet au 30 août. Les dates 2027 sont à vérifier auprès du CHM.',
      },
      {
        question: 'Cap Monta est-il le site du CHM Montalivet ?',
        answer:
          'Non. Cap Monta est un site indépendant de location entre particuliers au CHM Montalivet et à Euronat. Les propriétaires publient gratuitement, sans commission, et les locataires règlent directement avec eux. Cap Monta n’est affilié ni au CHM ni à Euronat.',
      },
    ],
    sources: [
      {
        label: 'Règlement intérieur du CHM',
        url: 'https://www.chm-montalivet.com/reglement-interieur/',
      },
      { label: 'Plages du CHM', url: 'https://www.chm-montalivet.com/plages-naturistes/' },
      { label: 'Venir au CHM', url: 'https://www.chm-montalivet.com/contact/' },
    ],
  },
  euronat: {
    path: RESORT_PATHS.euronat,
    title: 'Louer à Euronat, entre particuliers',
    seoTitle: 'Location à Euronat entre particuliers',
    seoDescription:
      'Louer un chalet de particulier à Euronat, village naturiste du Médoc : villages, plages, règles d’accès et différences avec le CHM Montalivet.',
    photo: 'euronat-beach',
    intro: [
      'Euronat est un village naturiste de 335 hectares, dans une pinède de Grayan-et-l’Hôpital, en Gironde. Il donne sur 1,5 km de plage naturiste, à 4 km de Montalivet.',
      'On y trouve des chalets, des villas et des mobil-homes, dont certains sont loués par leurs propriétaires. Cap Monta débute à Euronat : il y a encore peu d’annonces, et nous préférons vous le dire.',
    ],
    zonesTitle: 'Où loger à Euronat ?',
    zonesLead:
      'Une allée de 2,5 km va de l’entrée jusqu’à la plage. Votre village décide donc de ce que vous ferez à pied ou à vélo.',
    zones: [
      {
        title: 'Côté plage',
        text: 'Les villages Amérique du Nord, Amérique du Sud, Afrique et Afrique II sont les plus proches de l’océan.',
        slugs: [
          'euronat-amerique-du-nord',
          'euronat-amerique-du-sud',
          'euronat-afrique',
          'euronat-afrique-ii',
        ],
      },
      {
        title: 'Côté village',
        text: 'Europe, Asie et Océanie sont près des commerces et des restaurants.',
        slugs: ['euronat-europe', 'euronat-asie', 'euronat-oceanie'],
      },
      {
        title: 'Côté camping',
        text: 'Polynésie et les parcs de mobil-homes (Lauriers, Mélèzes, Oyats, Acacias, Mimosas, Châtaigniers, Albizzias) sont plus près de l’accueil.',
        slugs: ['euronat-polynesie'],
      },
    ],
    sections: [
      {
        title: 'Trois plages, trois usages',
        paragraphs: ['La nudité est obligatoire sur les trois.'],
        points: [
          { term: 'Plage centrale', text: 'surveillée de mi-juin à mi-septembre.' },
          { term: 'Plage Sud', text: 'surveillée du 1er juillet au 31 août.' },
          {
            term: 'Plage Nord',
            text: 'non surveillée. C’est là que les chiens sont admis.',
          },
        ],
      },
      {
        title: 'Ce qu’il faut savoir avant de venir',
        paragraphs: [],
        points: [
          {
            term: 'Vous venez seul ?',
            text: 'Euronat demande une licence naturiste en cours de validité, ou la preuve d’un séjour dans un autre centre naturiste en France.',
          },
          {
            term: 'À l’arrivée',
            text: 'prévoyez une pièce d’identité, le numéro de votre plaque et, si vous avez un animal, son carnet de vaccination et son certificat d’identification.',
          },
          {
            term: 'Les frais du domaine',
            text: 'demandez au propriétaire, avant de réserver, ce qu’il vous restera à payer à Euronat en plus de la location.',
          },
        ],
      },
    ],
    faq: [
      {
        question: 'Que trouve-t-on sur place à Euronat ?',
        answer:
          'Plus de 20 commerces et services, dont une boulangerie, des supérettes et des restaurants, des piscines et un centre de thalassothérapie naturiste. En 2026, la piscine était ouverte du 1er avril au 31 octobre et la thalasso du 2 avril au 30 octobre.',
      },
      {
        question: 'Comment aller à Euronat sans voiture ?',
        answer:
          'En juillet et en août, prenez le train de Bordeaux à Lesparre, puis un bus jusqu’à Euronat. Le reste de l’année, Euronat conseille le train jusqu’à Soulac-sur-Mer, à 11 km, puis un taxi.',
      },
      {
        question: 'Cap Monta est-il le site d’Euronat ?',
        answer:
          'Non. Cap Monta est un site indépendant de location entre particuliers au CHM Montalivet et à Euronat. Les propriétaires publient gratuitement, sans commission, et les locataires règlent directement avec eux. Cap Monta n’est affilié ni au CHM ni à Euronat.',
      },
    ],
    sources: [
      { label: 'Le village d’Euronat', url: 'https://www.euronat.com/village-naturiste-france/' },
      {
        label: 'Plages d’Euronat',
        url: 'https://www.euronat.com/village-naturiste-france/plages-naturistes-gironde/',
      },
      { label: 'Questions fréquentes d’Euronat', url: 'https://www.euronat.com/faq-euronat/' },
    ],
  },
};

/** « CHM ou Euronat ? », sur la page Euronat. */
export const RESORT_COMPARISON: { label: string; chm: string; euronat: string }[] = [
  { label: 'Commune', chm: 'Vendays-Montalivet', euronat: 'Grayan-et-l’Hôpital' },
  { label: 'Depuis', chm: '1950', euronat: '1975' },
  { label: 'Superficie', chm: '200 hectares', euronat: '335 hectares' },
  { label: 'Plage naturiste', chm: '2 km, 2 accès', euronat: '1,5 km, 3 accès' },
  { label: 'Bien-être', chm: 'Thermes', euronat: 'Thalasso' },
  {
    label: 'Première fois, seul',
    chm: 'Parrainage d’un résident',
    euronat: 'Licence naturiste ou preuve de séjour',
  },
];
