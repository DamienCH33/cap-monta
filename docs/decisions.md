# Décisions d'architecture

Format court : le contexte, la décision, ce qu'elle coûte. Une décision remplacée n'est pas effacée, elle est marquée comme telle.

---

## 001 — Monorepo `api/` + `web/`

**Contexte.** Un seul développeur, un contrat d'API qui va bouger souvent pendant les lots 1 à 3.

**Décision.** Un dépôt, deux dossiers. Railway déploie un service par dossier (Root Directory), la CI filtre par chemin.

**Coût.** Historique Git commun. Séparable plus tard avec `git filter-repo` si besoin.

---

## 002 — Symfony 8.1 plutôt que 7.4 LTS

**Contexte.** Projet en développement actif, pas une appli à laisser tourner des années sans y toucher.

**Décision.** Symfony 8.1, montée vers 8.2 (novembre 2026), 8.3, puis 8.4 LTS (novembre 2027).

**Coût.** Une montée de version mineure tous les six mois. Sur Symfony, c'est quelques dépréciations à traiter, et ça se montre.

---

## 003 — Les chevauchements de séjours sont interdits par PostgreSQL

**Contexte.** Le bug classique des moteurs de réservation maison : deux requêtes concurrentes vérifient la dispo, toutes les deux voient « libre », toutes les deux écrivent.

**Décision.** Colonne `sejour daterange` en bornes `[)` (arrivée incluse, départ exclu) et contrainte `EXCLUDE USING gist (logement_id WITH =, sejour WITH &&)` avec l'extension `btree_gist`. Le code applicatif vérifie aussi, pour renvoyer un message propre, mais c'est la base qui garantit.

**Coût.** Type non géré nativement par Doctrine : type DBAL custom + migration écrite à la main pour la contrainte.

---

## 004 — Redis : trois usages, pas plus

1. Cache du calendrier 12 mois par logement, invalidé à chaque changement d'indisponibilité.
2. Verrou `resa:logement:{id}` (Symfony Lock) pendant la création d'une demande. Il évite de faire échouer une transaction sur la contrainte d'exclusion quand on peut l'éviter ; la contrainte reste le filet de sécurité.
3. Rate limiter sur `/api/agent/*` et `/api/demandes`, pour protéger le quota du fournisseur d'IA.

La recherche n'est pas mise en cache : quelques dizaines d'annonces, PostgreSQL répond en millisecondes.

---

## 005 — Messenger sur transport Doctrine

**Contexte.** Besoin de messages différés (expiration d'une demande à 48 h).

**Décision.** Transport Doctrine sur PostgreSQL. Le `DelayStamp` y fonctionne, les messages survivent à un redémarrage de Redis, et ça évite une dépendance à `ext-redis` côté transport.

**Coût.** Un worker `messenger:consume` à faire tourner sur Railway.

---

## 006 — Calendrier géré sur Cap Monta en V1, iCal en deux temps

**Contexte.** Certains propriétaires diffusent peut-être aussi sur Airbnb ou Abritel.

**Décision.**
- V1 : le propriétaire gère ses disponibilités sur Cap Monta.
- Lot 3 : **export** iCal (un flux `.ics` par logement, URL à jeton). Peu coûteux, utile tout de suite : le proprio l'ajoute à son agenda ou à Airbnb.
- **Import** iCal seulement quand un propriétaire multi-diffuse réellement. L'import est un polling toutes les X heures : il réduit le risque de double réservation, il ne le supprime pas. Pas la peine de le construire pour un cas hypothétique.
- Le modèle est prêt dès la première migration : `Indispo.source` accepte `ical`, et `Indispo.uidExterne` (nullable) stocke l'UID de l'événement importé.

---

## 007 — Angular en SSR hybride dès le premier commit

**Contexte.** Le trafic de ce type de site vient de Google. Une SPA pure n'est pas indexée correctement.

**Décision.** Pages publiques (accueil, recherche, fiche logement) rendues côté serveur avec meta et JSON-LD. Espace propriétaire en rendu client derrière authentification.

**Coût.** Discipline sur l'accès à `window` / `document` dès le début.

---

## 008 — L'IA assiste, elle ne décide pas

Si le fournisseur d'IA tombe, le calendrier, la recherche et les demandes fonctionnent. Les agents proposent (extraction d'annonce, brouillon de réponse), un humain valide. Aucun agent ne confirme une réservation ni n'invente un tarif.

---

## 003 bis — Révision de 003 : deux colonnes DATE, contrainte sur expression (14/09/2026)

**Ce qui change.** Pas de colonne `daterange`, donc pas de type DBAL custom ni de fonction DQL pour `&&`. Les entités portent `startDate` et `endDate` en `date_immutable`, types gérés nativement par Doctrine.

**La garantie ne bouge pas.** PostgreSQL accepte une contrainte d'exclusion sur une expression :

    EXCLUDE USING gist (accommodation_id WITH =, daterange(start_date, end_date, '[)') WITH &&)

Mêmes bornes `[)` — arrivée incluse, départ exclu — même index gist, même impossibilité d'insérer deux séjours qui se chevauchent.

**Côté requêtes.** Le chevauchement s'écrit en DQL ordinaire : `u.startDate < :departure AND u.endDate > :arrival`.

---

## 010 — Les contraintes d'exclusion échappent à Doctrine

Doctrine ne sait ni générer ni reconnaître une contrainte `EXCLUDE`. À chaque `make:migration`, il propose donc un `DROP INDEX <table>_no_overlap` : **ces lignes doivent être supprimées de la migration générée**, dans `up()` comme dans `down()`.

`tests/Integration/DatabaseConstraintsTest.php` vérifie que les contraintes sont toujours en base. Si une migration en supprime une, la CI casse.


---

## 011 — Règles de séjour : le minimum de nuits bloque, le jour d'arrivée informe (22/09/2026)

**Contexte.** Au CHM, beaucoup de propriétaires louent du samedi au samedi en haute saison. Refuser d'avance un mardi–jeudi, c'est parfois leur faire perdre une location qu'ils auraient prise (deux nuits entre deux semaines).

**Décision.** Deux natures de règles, par période tarifaire :
- **Minimum de nuits : bloquant.** Une demande plus courte est refusée (devis `stay_too_short`, 409 à la création). Décision de Damien : « si ça ne respecte pas le nombre de nuits, c'est mort ».
- **Arrivée le samedi : préférence.** `PricePeriod.saturdayArrival`. Le devis renvoie `outsideRules: true`, le visiteur le voit, la demande part quand même et arrive marquée « hors de vos règles » (`BookingRequest.outsideRules`). Le propriétaire décide.

Les trous entre périodes sont permis : le séjour est « à convenir », le propriétaire fixe le prix en acceptant (obligatoire dans ce cas).

---

## 012 — Cycle de vie d'une demande : une machine à états, une seule porte (22/09/2026)

**Décision.** Workflow Symfony `booking_request` (state machine) : `pending → accepted | declined | expired`, `pending | accepted → cancelled`. Seul `App\Service\Booking\BookingDesk` applique les transitions ; il tient le calendrier à jour (accepter crée l'indisponibilité liée à la demande, annuler la supprime), invalide le cache Redis du calendrier public et envoie les emails **après** l'écriture en base.

- **Accepter** prend le verrou Redis `resa:logement:{id}` (ADR 004), revérifie les dates, puis refuse d'office les autres demandes en attente sur les mêmes dates, avec un email : le voyageur n'attend pas 48 h un refus déjà certain.
- **Expiration à 48 h** : message `ExpireBookingRequest` avec `DelayStamp`, transport Doctrine (ADR 005). Filet : `app:booking-requests:expire` (cron horaire en production). Une réponse arrivée après le délai fait expirer la demande au lieu de l'accepter.
- **Emails par le worker** (`SendEmailMessage` routé sur `async`) : une panne SMTP ne fait plus échouer la requête HTTP. Synchrones en test pour pouvoir les vérifier.

**Coût.** Un worker `messenger:consume async` à faire tourner partout : en dev il démarre avec `symfony server:start` (`api/.symfony.local.yaml`), sur Railway ce sera un service à part.

---

## 013 — Suivi sans compte par jeton, coordonnées après acceptation (22/09/2026)

**Contexte.** `GET /api/booking-requests/{id}` renvoyait l'email et le téléphone du voyageur à quiconque connaissait l'identifiant. Or un UUID v7 commence par un horodatage : ce n'est pas un secret.

**Décision.** La lecture par identifiant est supprimée. Le voyageur reçoit un lien privé `/demande/{jeton}` (48 caractères hexadécimaux aléatoires, `BookingRequest.trackingToken`) pour suivre et annuler sa demande. Le propriétaire voit nom, message, dates et voyageurs ; **email et téléphone seulement après acceptation**, et le voyageur reçoit alors ceux du propriétaire. C'est la promesse écrite sous le formulaire de demande.

---

## 014 — Redis en panne : le site dégrade, il ne tombe pas (22/09/2026) — révisé par 021

**Décision.** Redis sert au confort, pas à la vérité (ADR 004) ; sa panne ne doit donc bloquer personne.
- **Cache du calendrier public** : lecture en base si le cache ne répond pas ; l'invalidation qui échoue est journalisée, pas propagée.
- **Limiteurs de débit** (`FloodGuard`) : ils laissent passer et journalisent. Un site ouvert quelques minutes sans plafond vaut mieux qu'un site fermé.
- **Verrou `resa:logement:{id}`** : l'acceptation continue sans lui. La contrainte d'exclusion PostgreSQL reste le vrai garde-fou contre la double réservation.

Tests : `tests/Unit/Service/RedisOutageTest.php`.

---

## 015 — Animaux : une règle par logement, trois valeurs (22/09/2026)

**Décision.** `Accommodation.petsPolicy` : `allowed`, `on_request` (défaut, et valeur des logements existants), `not_allowed`.
- `not_allowed` **bloque** comme le minimum de nuits (ADR 011) : devis `pets_not_allowed`, 409 à la création, et la recherche avec `pets ≥ 1` écarte ces logements.
- `on_request` **informe** : la demande part, le voyageur est invité à préciser l'animal dans son message.

---

## 016 — Relance du propriétaire à H+24 (22/09/2026)

> Remplacée par l'ADR 035.

**Décision.** À la création d'une demande, deux messages différés : `RemindOwnerOfBookingRequest` à +24 h puis `ExpireBookingRequest` à +48 h. La relance n'envoie rien si la demande a déjà reçu une réponse ou si elle a expiré entre-temps : le gestionnaire relit l'état au moment où il s'exécute, jamais celui de la création.

---

## 017 — Emails HTML dérivés du texte (22/09/2026)

**Décision.** Les mailers écrivent un seul texte ; `App\Service\Mail\MailComposer` en tire la version HTML (gabarit `templates/emails/layout.html.twig`) : un lien seul sur sa ligne devient un bouton, les lignes « Libellé : valeur » un tableau, un message entre « » une citation ; les lignes coupées à la main sont recollées. Un seul texte à maintenir, les tests continuent de lire le texte, et un client mail sans HTML ne perd rien. Ce que le voyageur écrit est échappé.

**Limite assumée.** La mise en forme dépend de conventions d'écriture du texte. Si un email a besoin un jour d'une mise en page propre (facture, récapitulatif riche), il aura son propre gabarit Twig.

---

## 018 — Équipements : liste fermée, par rubriques (22/09/2026)

**Décision.** 19 équipements en 4 rubriques (confort, cuisine, extérieur, pratique), définis dans `web/src/app/core/models/search-filters.ts`. Pas de texte libre : « clim », « climatisation » et « Clim réversible » casseraient le filtre de recherche. Ce qui manque va dans la description. Le filtre de la recherche ne propose que les 8 plus demandés (`filter: true`) ; les clés ne changent jamais, elles sont en base et dans les liens partagés.

---

## 019 — Prix d'un séjour : semaines entières, puis prorata (22/09/2026)

**Contexte.** Avec un prix à la semaine seul, un séjour de 4 nuits coûtait une semaine entière (arrondi à la semaine supérieure), alors que le propriétaire acceptait 2 nuits minimum.

**Décision.** Par période tarifaire : chaque semaine entière au prix semaine ; les nuits restantes à **1/7 du prix semaine** (arrondi à l'euro) si le séjour fait une semaine ou plus, sinon au prix à la nuit (ou 1/7 de la semaine s'il n'y en a pas) ; jamais plus cher qu'une semaine. Une semaine à cheval sur deux périodes est partagée au prorata. La fiche affiche « ≈ 93 € / nuit » quand seul le prix semaine existe, et la règle en une phrase.

---

## 020 — Réponses concurrentes et délai de réponse (22/09/2026)

- **Verrouillage optimiste** (`BookingRequest.version`) : deux changements d'état lus en même temps (le propriétaire accepte pendant que le voyageur annule, ou le worker fait expirer) ne s'écrivent plus l'un sur l'autre ; le second reçoit un 409 « rechargez la page ». Indépendant de Redis.
- **Délai de réponse** (72 h depuis l'ADR 035) : 48 h, mais jamais au-delà de minuit la veille de l'arrivée ; relance à mi-délai. Arrivée au plus tôt **demain** (le propriétaire doit pouvoir répondre). Airbnb, Abritel et Booking.com donnent 24 h : 48 h est déjà large pour des particuliers, on n'allonge pas (le voyageur attend et ses autres options partent).
- **Fuseau** : toute l'API raisonne en heure de Paris (`Kernel::boot`), le serveur Railway étant en UTC.

---

## 021 — Redis : rien de ce qui protège ou décide n'en dépend (22/09/2026)

**Révision de l'ADR 014.** « Laisser passer quand Redis tombe » gardait le site debout mais ouvrait les protections : une panne Redis, et la connexion redevenait testable à l'infini. Nouvelle règle, par rôle :

| Rôle | Où | Si Redis tombe |
|---|---|---|
| Vérité (pas de double réservation, pas de réponses qui s'écrasent) | PostgreSQL : contrainte d'exclusion, `BookingRequest.version` | rien ne change |
| Protections (limites de connexion, d'inscription, de demandes…) | PostgreSQL : pool `rate_limiter.cache` (table `cache_items`), sans verrou | rien ne change |
| Confort (cache du calendrier, verrou `resa:logement:{id}` qui transforme une course en 409 propre) | Redis | lecture en base / acceptation sans verrou, journalisé |

- Délais Redis à 1 s (service `app.redis`, `LOCK_DSN`) au lieu de 30 s par défaut : un Redis muet ne fige pas les pages.
- `GET /api/health` : `database` / `cache` / `worker` ; 503 seulement si la base est tombée (le seul cas où l'hébergeur doit redémarrer), `degraded` sinon. À brancher sur le health check Railway et un service de surveillance (UptimeRobot ou équivalent) qui alerte sur `degraded`.
- `ResilientLoginRateLimiter` supprimé : sans Redis dans la boucle, il n'a plus de raison d'être.

**Pourquoi garder Redis ?** Le cache calendrier et le verrou restent de vrais gains, mesurables, et c'est un point d'architecture à savoir défendre : « Redis accélère, PostgreSQL décide ».

---

## 022 — Test d'intrusion du 22/09 : IP du client, en-têtes, signalements (22/09/2026)

Test d'intrusion local (autorisation, injections, XSS, logique de réservation, upload, CORS, CSRF, en-têtes). Tenu : accès entre propriétaires (404 partout), injections SQL/DQL, XSS (y compris le JSON-LD rendu côté serveur), affectation de masse, jeton de suivi, énumération, upload, CORS, CSRF.

Corrigé :
- **IP du client falsifiable** : `TRUSTED_PROXIES=127.0.0.1` faisait croire l'en-tête `X-Forwarded-For` → chaque requête pouvait se donner une IP et remettre les limites à zéro. Vide par défaut ; en production, seulement le réseau privé de l'hébergeur (`PRIVATE_SUBNETS` sur Railway, Symfony garde l'adresse ajoutée par le dernier proxy de confiance).
- **Connexion** : `App\Security\LoginRateLimiter`, trois compteurs dont un **par adresse email quelle que soit l'IP** (20 / heure). Contrepartie assumée : un attaquant peut bloquer la connexion d'un compte une heure ; « mot de passe oublié » reste ouvert.
- **Front** : `X-Powered-By` retiré, CSP minimale (`frame-ancestors 'none'`, `object-src 'none'`, `base-uri`, `form-action`), `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS derrière HTTPS. Pas de `script-src` : Angular injecte des scripts en ligne au rendu serveur (à reprendre avec `autoCsp` plus tard).
- **`/api/health`** : état global seul pour tout le monde ; détail avec l'en-tête `X-Health-Token` = `HEALTH_TOKEN`.
- `expose_php = Off` (php.ini local ; à reprendre dans l'image de production).

**Signaler une annonce** (fin du lot 3) : `POST /api/accommodations/{slug}/reports`, entité `ListingReport` gardée (preuve de traitement, LCEN/DSA), email à `APP_MODERATION_EMAIL` (« URGENT » si une personne est reconnaissable), commande `app:accommodation:suspend <slug> --reason=…` qui retire l'annonce et prévient le propriétaire. Vrai code **404** (et 503 si l'API ne répond pas) pour un logement ou un quartier inexistant, via `RESPONSE_INIT`.

**À régler au déploiement** : `APP_ENV=prod` et `APP_DEBUG=0` (sinon traces complètes dans les erreurs), `TRUSTED_PROXIES`, `NG_ALLOWED_HOSTS` (sinon le serveur Angular répond 400), `HEALTH_TOKEN`, `APP_MODERATION_EMAIL`, type MIME et `nosniff` sur les photos (stockage objet).

---

## 023 — Import d'annonce : on mesure avant de construire (23/09/2026)

**Contexte.** L'agent du lot 4 lit une annonce en texte libre et propose des périodes tarifaires. Un agent qui « a l'air de marcher » sur trois exemples ne prouve rien ; un tarif inventé publié au nom d'un propriétaire, c'est grave.

**Décision.** Le jeu d'évaluation existe avant l'agent : 20 annonces réelles de location au CHM avec la réponse attendue, écrite à la main, et une commande `app:listing-import:eval` qui note n'importe quelle série de réponses. Règles principales (détail dans `api/evals/listing-import/README.md`) :
- **Aucun montant absent du texte.** Mesuré automatiquement : chaque montant renvoyé est cherché parmi les nombres de l'annonce.
- Un prix sans dates garde son prix et laisse les dates vides ; un prix sans unité est marqué `unknown`. Le propriétaire complète, il n'a jamais à corriger une valeur devinée.
- Le modèle **ne calcule pas** : « 1200 € pour 2 semaines » reste un prix de séjour, la conversion est faite en PHP.
- Notation stricte : une période « presque juste » est fausse.
- Le même objet `ListingExtraction` valide la sortie de l'agent et les réponses attendues.
- **Formulaire de l'annonce** (type, capacité, chambres, surface, quartier, équipements, animaux) : ce que renvoie le modèle est trié par le PHP en quatre cases — équipement de la liste (pré-coché), hors liste (`otherFeatures`, montré au propriétaire, laissé dans sa description), règle de la maison (son champ), valeur inventée ou impossible (refusée, jamais enregistrée). Rien n'est coché s'il n'est pas écrit ; une photo ne pourra que suggérer. Les éléments hors liste seront journalisés : la liste grandira d'après ce que les propriétaires écrivent (ADR 018).
- Téléphones et emails du texte : repérés par expression régulière (`ContactDetector`), pas par l'IA.

**Coût.** Les annonces réelles sont des textes de tiers : elles restent hors du dépôt public (`evals/listing-import/cases/` ignoré par git). La CI ne vérifie que trois exemples inventés ; le score réel se mesure en local.

---

## 024 — La liste des équipements est vérifiée par l'API (23/09/2026)

**Contexte.** L'ADR 018 fermait la liste des équipements, mais seul le front la connaissait : l'API acceptait n'importe quelle chaîne de 40 caractères. Une requête forgée pouvait enregistrer « jacuzzi », et l'agent du lot 4 aurait pu en faire autant.

**Décision.** Enum `App\Enum\Amenity` (19 clés, les mêmes que le front) et `Assert\Choice` sur la création et la modification d'un logement : une clé inconnue → 422 « Équipement inconnu ». `AmenityListSyncTest` compare l'enum à `web/src/app/core/models/search-filters.ts` et casse si l'une des deux listes change seule.

**Coût.** Ajouter un équipement = deux fichiers (l'enum et le fichier du front, qui porte le libellé et la rubrique). Les logements déjà en base ne sont pas revérifiés : en développement, les fixtures n'utilisent que des clés de la liste.

---

## 025 — L'import d'annonce : Mistral gratuit, un appel, un schéma strict, et le PHP qui vérifie (23/09/2026)

> Le fournisseur et le modèle ont changé le 02/01/2027 : voir ADR 041. Le reste est toujours valable.

**Contexte.** Lot 4b : brancher un modèle sur le jeu d'évaluation de l'ADR 023. Contrainte posée par Damien : **ne rien payer**, ni pour le développement ni plus tard.

**Décision.**
- **Mistral, formule gratuite « Experiment »** : un numéro de téléphone, pas de carte bancaire. Modèle **`ministral-8b-2512`** par défaut (remplacé par `ministral-14b-2512` après l'évaluation du 23/09, voir ADR 028). Vérifié le 23/09 sur le compte de Damien : le niveau gratuit ne sert que les modèles de sa page Limites, `mistral-small-latest` et `mistral-small-2603` répondaient 429 (code 1300), `mistral-large-2512` 403 (« not available in your subscription tier »), `ministral-8b-2512` 200 avec 625 000 tokens et 188 requêtes par minute. `symfony/ai` 0.13 ne connaissant pas ce nom daté, il est déclaré dans `config/packages/ai.yaml` (avec `ministral-14b-2512` pour comparer). Société et hébergement européens, bon niveau en français. Contrepartie écrite par Mistral : les requêtes de cette formule peuvent servir à entraîner ses modèles. D'où la règle suivante.
- **Les coordonnées ne partent jamais** : `ContactDetector::mask()` remplace téléphones et emails par `[téléphone]` / `[email]` avant l'envoi. Le reste du texte est l'annonce que le propriétaire publie déjà en public.
- **`symfony/ai-bundle` + `symfony/ai-mistral-platform`**, sans `symfony/ai-agent` : **un seul appel** au modèle, pas une boucle d'agent. Les vérifications prévues comme « outils » (chevauchement, question au propriétaire) sont sûres et gratuites en PHP : `ExtractionRules` ajoute la question quel que soit l'avis du modèle. Un outil ne sera ajouté que si l'évaluation montre qu'il améliore le score.
- **Changer de fournisseur** (un autre fournisseur, ou un modèle local avec Ollama) = installer le pont `symfony/ai-*-platform` voulu et changer le service injecté dans `ListingImporter`. Le code métier ne bouge pas ; l'évaluation compare sur les mêmes 20 annonces.
- **Schéma JSON strict** (`ListingImportSchema`) : toutes les clés, rien d'autre, listes fermées en `enum` (équipements, type, animaux, unités, quartiers connus). Le PHP revérifie tout (`ListingExtraction::fromArray()`, quartier ramené à un nom connu) : le schéma est une première barrière, pas la seule.
- **La consigne** (`config/prompts/listing-import.md`) ne reprend **aucun exemple du jeu d'évaluation** : sinon le score mesurerait la mémoire du modèle, pas sa lecture.
- **Une panne n'est pas une exception** : `ListingImportResult` sans extraction et avec l'erreur (ADR 008).
- **Questions de métier tranchées** : un prix sans unité reste `unknown` (l'écran d'import proposera « semaine », usage du CHM, confirmé d'un clic) ; « septembre (disponible à partir du 29 août) » commence le 29 août (location du samedi au samedi, le 29/08/2026 est un samedi) ; des lignes barrées perdues au copier-coller donnent des périodes qui se chevauchent → question, jamais de choix à la place du propriétaire.

**Coût.** Zéro euro, mais une formule gratuite a des plafonds de débit que Mistral ne publie pas (visibles dans son espace d'administration) et peut changer. Si elle disparaît, le site continue sans import (ADR 008) et on bascule sur un autre fournisseur. `symfony/ai` est en 0.x : `ListingImporterMistralTest` fait passer une vraie requête par le pont Mistral avec une réponse simulée pour détecter une rupture à la montée de version.

---

## 026 — Types de logement : chalet et studio, pas de tente ni d'emplacement (23/09/2026)

**Contexte.** Damien a relevé que le CHM propose aussi des tentes, des studios, des hébergements insolites et des emplacements. Vérification le 23/09 sur les sites du CHM, d'Euronat et de CôtéMonta.

**Décision.** Deux types de plus : **`chalet`** et **`studio`**, ce que les particuliers louent à Euronat (annonces CôtéMonta Euronat : studios, chalet bois, « chalet-appartement »). **Pas** de tente, d'hébergement insolite ni d'emplacement : au CHM comme à Euronat, ce sont les locations de l'exploitant du camping, pas des biens de propriétaires, et Cap Monta met en relation des particuliers. Une villa pourra s'ajouter le jour où un propriétaire d'Euronat en propose une.

**Coût.** Front et API à tenir d'accord (`AccommodationType`, `ACCOMMODATION_TYPES`). Le type est une chaîne en base : aucune migration. Les fixtures restent sur les trois types du CHM.

---

## 027 — L'assistant de lecture tourne à part, et échoue proprement (23/09/2026)

**Contexte.** Première version : un appel au fournisseur d'IA, et en cas de panne « échec » et un formulaire vide. Damien : « fais quelque chose de plus propre ». Deux autres contraintes : ne rien payer (formule gratuite à plafonds, ADR 025) et qu'un robot ne puisse pas épuiser ces plafonds.

**Décision.**
- **Jamais pendant la requête du propriétaire.** `POST /api/owner/listing-imports` enregistre le texte (entité `ListingImport`) et répond 202 tout de suite ; le worker Messenger fait la lecture (`RunListingImport`) ; le front interroge `GET /api/owner/listing-imports/{id}`. Un fournisseur lent ne fige aucune page.
- **Le texte n'est jamais perdu** : il est en base dès le POST et revient dans chaque réponse, même en échec. Le propriétaire peut quitter la page et revenir.
- **Chaque panne a sa conduite** (`ListingImportFailure`, `ListingImporter::classify()`) :
  | Cause | Nouveaux essais | Pause de l'assistant pour tous |
  |---|---|---|
  | fournisseur injoignable, erreur 5xx | 3 essais en tout (15 s, puis 1 min) | 5 min après le dernier échec |
  | plafond du fournisseur (429) | idem, en respectant le délai qu'il demande (2 min au plus) | 30 min |
  | réponse illisible | 1 essai de plus | aucune |
  | mauvaise clé, modèle inconnu | aucun, l'erreur est journalisée | 1 h |
  Les nouveaux essais sont programmés par le handler lui-même (`DelayStamp`), pas par la stratégie de Messenger (1 min à 4 h, faite pour les emails).
- **Pause partagée** (`AssistantAvailability`, pool `assistant.cache` dans PostgreSQL : le serveur web et le worker voient la même) : pendant une pause, `GET …/assistant` dit `available: false` et le front ne propose pas un bouton qui ne mènerait qu'à une erreur. Sans clé configurée, l'assistant est simplement `disabled`. `/api/health` affiche `assistant: ok | paused | off` ; `paused` rend l'état `degraded`.
- **Messages pour le propriétaire**, en clair, qui disent toujours que son texte est gardé et que le formulaire marche sans l'assistant.
- **Protection du quota gratuit** : adresse email confirmée ; 10 lectures par propriétaire et par jour ; 300 pour tout le site ; le même texte (à la casse et aux espaces près) collé à nouveau dans les 30 jours renvoie la lecture précédente sans rappeler le fournisseur ; texte de 30 à 12 000 caractères.

**Coût.** Une table de plus, un message Messenger de plus (le worker tourne déjà), et un écran qui interroge l'API toutes les deux ou trois secondes au lieu d'attendre une seule réponse. Les textes collés restent en base : à purger après quelques mois (tâche à prévoir avant la mise en ligne).

---

## 028 — Importer son annonce : on vérifie tout, on enregistre tout ou rien (24/09/2026)

**Contexte.** Lot 4c : la lecture de l'assistant (ADR 025, 027) devient un vrai logement. Un tarif mal lu publié au nom d'un propriétaire est la faute à éviter ; une saisie refaite à la main parce qu'une ligne coince, l'autre.

**Décision.**
- **Un écran de vérification avant tout enregistrement** (`/mon-espace/importer`). L'API prépare les lignes (`ImportProposal`) : centimes, deux bornes, un prix semaine et un prix nuit. Ce qui demande une décision est signalé et, si la ligne ne peut pas être enregistrée telle quelle, **proposé décoché** : dates manquantes, période passée (tarifs d'une autre année), au-delà de deux ans. Un prix sans unité est proposé **à la semaine**, l'usage du CHM, et signalé. Un prix du séjour (« 1200 € les 2 semaines ») est ramené à la semaine (ou à la nuit sous 7 nuits) en PHP, seulement si ses dates sont connues.
- **Tout ou rien** : `POST /api/owner/listing-imports/{id}/apply` revérifie chaque ligne avec les règles de la page Tarifs (`RateRules`, mêmes messages) et renvoie les refus par ligne (`periods[2].end`) ; une seule ligne refusée et rien n'est écrit. Le navigateur n'est pas cru sur parole.
- **Nouveau logement → brouillon**, jamais publié d'office : il lui manque au moins les photos (et la case « aucune personne »). Le propriétaire arrive sur le formulaire habituel pour finir.
- **Logement existant** (`?logement=slug`) : seulement tarifs et dates prises. Un tarif qui chevauche les siens est refusé (à lui de choisir) ; des dates prises qui recouvrent son calendrier sont ajoutées **autour** de ce qu'il a déjà, jamais par-dessus.
- **Une lecture s'utilise une fois** (`ListingImport.accommodation`, `appliedAt`) : un double clic ne crée pas deux brouillons.
- **Les coordonnées sortent de la description** proposée : sur Cap Monta, le voyageur les reçoit à l'acceptation (ADR 013).
- **Jeu de contrôle** : `evals/listing-import/holdout/`, 10 annonces jamais regardées pendant les réglages. On ne corrige rien en regardant ses échecs ; s'il faut le faire, on en relève un autre.

**Coût.** Une migration, un écran long sur mobile quand l'annonce détaille chaque semaine. Les dates « libres » d'une annonce ne deviennent rien : le propriétaire bloque le reste dans son calendrier.

**Mise à jour du 24/09 (tour 2).** Premier score sur 10 annonces jamais vues : 1/10 (26/38 périodes, 0 prix inventé), contre 14/20 sur les annonces de réglage. Les règles avaient appris les 20 premières annonces. Tour 2 : uniquement des corrections générales (une ligne invalide est écartée au lieu de faire échouer toute la lecture, mois abrégés, prix conditionnels « si 2 semaines », unité lue à côté du montant, surface ≠ parcelle, « chauffe-eau », quelques synonymes d'équipements cochés d'office quand ils ne laissent aucun doute, question sur des tarifs d'une année passée, règle de fin de mois écrite). Le jeu de contrôle v1 rejoint le jeu de réglage (`cases/`) et un jeu v2 de 10 annonces neuves le remplace.

**Mesures du 24/09 après le tour 3** (température 0, ministral-14b-2512, gratuit) :

| Jeu | Réussies | Périodes | Prix inventés | Équipements inventés |
|---|---|---|---|---|
| 30 annonces de réglage | 15/30 | 66/70 (7 en trop) | 0 | 0 |
| **Contrôle v2, 10 annonces jamais vues** | **2/10** | **11/17 (5 en trop)** | **0** | 1 |

C'est le score de référence de l'import, et il reste la référence : deux défauts du PHP trouvés en lisant ces échecs (« FLORIDE 32 – 3 couchages » pris pour une fourchette, « couchages 2 adultes ») sont corrigés, mais le jeu v2 est désormais « vu » et ne mesure plus rien. Un nouveau score demanderait un jeu v3.

**Décision : on arrête de régler la lecture.** Chaque tour consomme un jeu de contrôle (10 à 12 annonces sur les ~180 de CôtéMonta) pour un gain qui s'amenuise ; le plafond est celui d'un petit modèle gratuit. La règle dure tient sur tous les passages (0 prix inventé), et l'écran de vérification fait le reste : le propriétaire corrige, le texte d'origine sous les yeux, rien n'est enregistré sans lui. L'import est une aide à la saisie, pas une saisie automatique. Pistes si on y revient : un plus gros modèle quand un budget existera, ou mesurer « champs à corriger par le propriétaire » plutôt que « annonce parfaite ».

## 029 — Conditions du séjour et devis complet (25/09/2026)

**Contexte.** Benchmark du 22/09 : CôtéMonta, Airbnb et les sites des domaines disent tous l'acompte, la caution, l'annulation et les horaires ; nos fiches non. Et notre devis annonçait « redevances et taxe de séjour en plus » sans chiffre : le voyageur découvrait le vrai prix à l'arrivée.

**Décision.**
- **Un objet `StayTerms` intégré au logement** (colonnes `terms_*`) : heures d'arrivée et de départ, acompte en %, caution, annulation **en texte libre** (entre particuliers, aucune politique standard ne s'impose), ménage et linge en option, taxe de séjour par adulte et par nuit, redevance du domaine par personne et par nuit. Montants en centimes. **Tout est facultatif et `null` veut dire « non précisé »**, jamais « gratuit » : on n'invente pas de conditions.
- **C'est le propriétaire qui donne les montants**, y compris la taxe et la redevance. Les barèmes changent chaque année et d'un domaine à l'autre ; les coder ici, c'est afficher un jour un chiffre faux.
- **Le devis additionne les frais obligatoires** (taxe : adultes seulement, les mineurs en sont exemptés ; redevance : chaque personne, bébés jamais comptés) dans `estimatedTotal`, liste les options (ménage, linge) sans les ajouter, et dit dans `unknownFees` ce que le propriétaire n'a pas chiffré. Le paramètre `adults` du devis vaut par défaut toutes les personnes.
- La demande garde `estimatedPrice` = le loyer seul : c'est ce que le propriétaire accepte ; les frais restent affichés, pas négociés.
- Horaires choisis dans une liste (07:00 → 22:00 par demi-heures) : pas de champ `time` natif, qui s'affiche en AM/PM sur un navigateur anglais.

**Coût.** Une migration, un bloc de plus dans le formulaire. Les annonces existantes affichent « non précisé » tant que le propriétaire ne remplit rien.

## 030 — Favoris et partage sans compte (25/09/2026)

**Contexte.** Une famille compare deux ou trois mobil-homes avant d'écrire. Sans favoris, elle garde des onglets ouverts ; sans partage, elle recopie des liens.

**Décision.** Favoris dans le navigateur (`localStorage`, 50 au plus), comme « Mes demandes » : aucun compte voyageur, rien côté serveur, liste vide en navigation privée. `/favoris?liste=a,b,c` rend une sélection partageable ; le destinataire peut l'ajouter à ses favoris. Sur la fiche, « Partager » ouvre la feuille de partage du téléphone, sinon un menu (copier, WhatsApp, email) ; l'aperçu du lien vient des balises Open Graph. Le cœur change de forme (plein / vide), pas seulement de couleur.

**Coût.** Les favoris ne suivent pas d'un appareil à l'autre sans passer par le lien.

## 031 — Site en anglais, néerlandais et allemand (25/09/2026)

**Contexte.** Une bonne part de la clientèle du CHM et d'Euronat vient des Pays-Bas, d'Allemagne et du Royaume-Uni. Les concurrents ont au moins l'anglais ; nous, rien.

**Décision.**
- **i18n d'Angular à la compilation** (`$localize`, attributs `i18n` avec des identifiants `@@` stables), un build par langue : français à la racine, `/en`, `/nl`, `/de`. Pas de bibliothèque de traduction à l'exécution : rien de plus à télécharger, le HTML rendu côté serveur est déjà dans la bonne langue, donc indexable. Une traduction manquante **casse le build** (`i18nMissingTranslation: error`).
- **Traduit : tout le parcours voyageur** (accueil, recherche, fiche, quartier, demande, suivi, favoris, « comment ça marche »). **Reste en français** : l'espace propriétaire (les propriétaires sont francophones) et les pages légales (le texte qui engage est le français). Ces pages n'ont pas de variantes `hreflang` et le pied de page le dit.
- **Le texte du propriétaire n'est jamais traduit automatiquement** : il garde `lang="fr"` et un lien « Traduire » ouvre Google Traduction. Cohérent avec la décision de cadrage de ne pas lisser les annonces.
- Dates et montants au format de la langue (`Intl`), le français garde ses formats maison.
- SEO : `hreflang` + `x-default` (le français) sur chaque page traduite, canonique dans la langue de la page, `og:locale`, sitemap avec une entrée par langue et ses alternatives.
- Messages d'erreur de l'API en français : dans les autres langues, le front les remplace par un message traduit plus général.
- Téléphone du voyageur : le format international est accepté (+31, +49…), sinon un Néerlandais ne pouvait pas envoyer sa demande.

**Coût.** Quatre builds au lieu d'un (≈ 30 s de plus). Chaque nouveau texte doit être traduit trois fois avant de passer la CI : `npm run i18n:extract` puis compléter `src/locale/messages.{en,nl,de}.json`. Les emails envoyés aux voyageurs restent en français pour l'instant.

## 032 — Données personnelles : durées de conservation et effacement (25/09/2026)

**Contexte.** Audit du 25/09 : rien n'était jamais effacé (demandes, textes d'import, signalements, comptes jamais confirmés, emails en échec), et un propriétaire ne pouvait pas fermer son compte. La politique de confidentialité annonçait des durées que rien n'appliquait.

**Décision.**
- `app:privacy:purge`, lancée par la tâche horaire (idempotente) : demandes **anonymisées** un an après la fin du séjour, six mois après l'envoi si elles n'ont pas abouti ; textes d'import effacés après 30 jours ; signalements après un an ; comptes jamais confirmés et sans annonce après 7 jours ; emails en échec après 30 jours. Les durées sont des constantes de la commande et figurent mot pour mot dans la politique de confidentialité : l'une ne change pas sans l'autre.
- Anonymiser plutôt que supprimer les demandes : dates, montants et statut restent (historique du propriétaire, statistiques), plus rien ne désigne une personne, et le lien de suivi meurt (nouveau jeton).
- « Supprimer mon compte » : mot de passe redemandé ; refusé tant que des séjours acceptés sont à venir (le voyageur doit être prévenu par une annulation, pas découvrir une annonce disparue) ; les demandes en attente reçoivent un refus motivé ; photos effacées du stockage ; tout le reste part par les cascades de la base.

**Coût.** Une tâche planifiée de plus à surveiller. Un propriétaire qui supprime son compte perd son historique.

## 033 — Mise en production : relais, sessions, garde-fous (25/09/2026)

**Contexte.** Audit du 25/09 : le serveur Node ne relayait pas `/api` (décision 009 jamais appliquée), les sessions vivaient dans des fichiers du conteneur, et la protection CSRF reposait sur SameSite=Lax seul.

**Décision.**
- `server.ts` relaie `/api` et `/media` vers l'API (réseau privé Railway), sans ajouter d'adresse à `X-Forwarded-For`. Au rendu serveur, les appels partent directement vers l'adresse interne (`fetch` global redirigé) ; les URL restent relatives dans l'application, ce qui garde le cache de transfert : le navigateur ne refait pas les appels du rendu. Condition : les lectures publiques envoient `Cache-Control: public` (Angular ne transfère pas une réponse `private`).
- Sessions dans PostgreSQL (`PdoSessionHandler`, table `sessions` créée par migration) : survivent aux déploiements, partagées entre instances, et ne dépendent pas de Redis.
- Écritures de l'espace propriétaire : refusées si l'en-tête `Origin` n'est pas le site (403) ou si le corps n'est pas du JSON (415). Ferme les deux trous de SameSite=Lax (formulaire `text/plain`, sous-domaine voisin).
- Conflits de la base (contrainte d'exclusion, index unique) : 409 avec une phrase, jamais 500.
- Images Docker : FrankenPHP pour l'API (une image, trois services : API, worker, tâche horaire), Node pour le front (le serveur est un seul fichier, sans `node_modules`). Détail dans `deploiement.md`.

**Coût.** Une table de plus, et `NG_ALLOWED_HOSTS` / `SITE_URL` à ne pas oublier en production (le serveur refuse de démarrer sans `SITE_URL`).

## 034 — Les secteurs d'Euronat (29/09/2026)

**Contexte.** Les quartiers n'avaient été référencés qu'au CHM (plan officiel, 21 quartiers). Euronat était « pas encore référencé » dans le code, et l'oubli n'était écrit nulle part ailleurs : un propriétaire d'Euronat pouvait publier, mais sans dire où était son logement, et un vacancier ne pouvait pas chercher par secteur.

**Décision.**
- `EuronatDistricts` : **15 secteurs**, relevés le 29/09 sur le PDF du plan officiel (euronat.com, plan 2025) et la page chalets et villas d'Euronat. Les **8 villages** de chalets et villas, côté plage d'abord (Amérique du Nord, Amérique du Sud, Afrique, Afrique II), puis côté village (Europe, Asie, Océanie), puis Polynésie ; et les **7 parcs de la zone « Mobile Homes »** (Lauriers, Mélèzes, Oyats, Acacias, Mimosas, Châtaigniers, Albizzias), aux lots numérotés. Les propriétaires se situent déjà ainsi dans leurs annonces (« Chalet Europe 29 », « 23 Amérique du Sud »).
- Laissés de côté : Camping, Camping avec électricité, Ifs et Caravaning, des emplacements loués par le domaine (décision 026).
- Créés au déploiement par `app:districts:sync`, comme ceux du CHM. Ce que le plan et le site d'Euronat disent de chaque secteur (côté plage, plage Nord à accès direct, zone des mobil-homes…) devient ses points forts, jamais écrasés s'ils ont été retouchés à la main.
- **Facultatif à Euronat**, obligatoire au CHM : le plan ne dit pas quels lots appartiennent à des particuliers, et un propriétaire qui hésite doit pouvoir publier.
- Pas de zone (dunes, cœur, avenue) : ces zones sont celles du plan du CHM. Recherche : les secteurs d'Euronat forment leur propre groupe ; accueil : une ligne « À Euronat ».
- Slugs préfixés `euronat-` : « Polynésie » existe dans les deux domaines, et un slug est unique.
- **L'import d'annonce ne propose que les quartiers du CHM.** « Europe », « Asie », « Afrique » sont des mots courants qu'un modèle choisirait sur n'importe quel texte, « Europe » est à une lettre d'« Europa » (CHM). Un quartier du CHM trouvé dans un texte qui ne parle que d'Euronat est écarté au lieu de basculer le logement au CHM.

**Coût.** Le propriétaire d'Euronat choisit son secteur à la main après l'import. La liste est à revoir si Euronat change son plan ou si un propriétaire signale un secteur manquant.

## 035 — Délai de réponse porté à 72 h, trois rappels (28/12/2026)

**Contexte.** Les propriétaires sont des particuliers qui n'ouvrent pas leurs emails tous les jours. Avec 48 h et un seul rappel, une demande peut expirer sans que personne ne s'en rende compte.

**Décision.**
- Une demande expire au bout de **72 h**, toujours sans dépasser minuit la veille de l'arrivée.
- Rappels à **24 h** et à **48 h**, puis un **dernier rappel 6 h avant la fin** (`LastReminderOfBookingRequest`). L'éditeur est prévenu au même moment, sans le téléphone du propriétaire : le site promet qu'il n'est donné qu'au voyageur accepté. Arrivée proche : seuls les rappels assez espacés partent.
- Le site annonce « réponse sous 72 heures » partout, dans les 4 langues.
- Les demandes déjà en cours gardent leur échéance (`expires_at` est enregistré à la création).

**Mise à jour du 01/01/2027.** Un rappel de plus au propriétaire, **1 h avant la fin** (`FinalHourReminderOfBookingRequest`), sauf s'il reste trop peu de temps après celui des 6 h. L'éditeur n'est pas prévenu une seconde fois. Les demandes envoyées avant cette version ne l'ont pas : les rappels sont programmés à la création.

**Coût.** Le voyageur attend un jour de plus. À revoir avant l'été : en haute saison, 48 h serait préférable.

## 036 — Un tarif à venir pour publier, et un rappel (01/01/2027)

**Contexte.** Le 1er janvier, 6 annonces en ligne sur 19 n'avaient aucun tarif : le vacancier ne peut ni comparer, ni savoir ce que coûte son séjour.

**Décision.**
- Publier, ou remettre en ligne, demande **au moins un tarif en cours ou à venir**. Un seul suffit : beaucoup de propriétaires fixent l'été plus tard, et exiger toute la saison les ferait partir.
- Les annonces **déjà en ligne y restent** et se modifient comme avant. La règle est dans `Accommodation::publish()`, pas dans `missingForPublication()`, qui sert aussi à l'édition.
- Le dernier tarif à venir ne se supprime pas tant que l'annonce est en ligne (comme la dernière photo).
- Le formulaire enregistre puis mène à la page Tarifs, d'où l'annonce se publie. « Mon espace » et « Mes logements » signalent les annonces sans prix.
- **Rappel par email** dans celui du calendrier (`app:calendars:remind`) : un seul email par mois au plus pour les deux sujets, un seul lien d'arrêt, 3 jours au moins après la création de l'annonce. Pas de nouvelle colonne, pas de nouveau cron.

**Coût.** Un pas de plus avant la première publication. Une annonce dont la saison est finie reste en ligne sans prix : le rappel s'en charge.

## 037 — Un nom pour chaque logement (01/01/2027)

**Contexte.** « Mobil-home · Pins » désigne plusieurs annonces : ni le vacancier qui compare, ni le propriétaire de trois logements ne les distinguent.

**Décision.**
- Un nom **facultatif**, 3 à 40 caractères, choisi par le propriétaire. Sans nom, rien ne change : type et quartier en tiennent lieu.
- Il devient le titre de la fiche, des cartes, de l'espace propriétaire, du post Facebook et du titre Google. Les emails disent « Le petit nid (Mobil-home · Pins) » (`Accommodation::title()`) : le type et le quartier restent toujours lisibles.
- **Jamais traduit** : un nom propre, comme les quartiers.
- **Ni lien, ni téléphone, ni email** (`AccommodationName`) : lettres, chiffres et ponctuation simple seulement. Le nom circule dans les sujets d'emails, un lien y serait cliquable.
- **L'adresse de la page ne change pas** : les liens déjà partagés et ceux connus de Google restent valables.
- L'assistant d'import ne le remplit pas : il viendrait d'un texte écrit pour un autre site, parfois avec un numéro d'emplacement.

**Coût.** Un nom peu parlant (« Top location ») reste possible : l'éditeur le voit dans l'email de mise en ligne.

## 038 — Une seule adresse : www.capmonta.fr (01/01/2027)

**Contexte.** Le site vivait à `cap-monta.up.railway.app`, une adresse prêtée par l'hébergeur : difficile à retenir, et perdue le jour où l'on en change. Des liens circulent déjà (Facebook, emails, Google).

**Décision.**
- L'adresse officielle est **`www.capmonta.fr`**. Elle vient de `SITE_URL`. Avec « www » parce qu'OVH ne sait pas faire pointer `capmonta.fr` seul vers Railway ; passer la zone DNS chez Cloudflare le permettrait, au prix d'un fournisseur de plus. `capmonta.fr` est redirigé par OVH, sans HTTPS.
- Les autres noms connus (`NG_ALLOWED_HOSTS` : l'ancienne adresse) renvoient (301) vers la **même page**, paramètres compris. Un nom inconnu n'est pas renvoyé : le contrôle de santé de Railway a le sien.
- `/api` et `/media` **ne sont pas renvoyés** : les liens de confirmation déjà envoyés sont signés avec l'ancienne adresse, et les aperçus déjà partagés pointent vers ses photos. Le fichier de preuve de Google Search Console non plus.
- Le renvoi n'est pas gardé par les navigateurs (`no-store`) : revenir en arrière reste possible.
- L'adresse change dans les CGU sans nouvelle version : aucun droit ni engagement ne bouge.

**Coût.** Les propriétaires se reconnectent une fois. Les favoris et la liste « Mes demandes » gardés dans le navigateur ne suivent pas : les liens de suivi reçus par email marchent toujours.

## 039 — Une page par domaine, sans doublon (01/01/2027)

**Contexte.** L'accueil parle des deux domaines à la fois, et rien sur le site n'expliquait l'entrée à payer au domaine en plus de la location, les règles d'accès, les plages surveillées ou la venue en train. Google a laissé de côté une bonne partie des pages déjà lues : en ajouter qui se répètent ferait pire.

**Décision.**
- Deux pages, **`/location-chm-montalivet`** et **`/location-euronat`**, dans les quatre langues du site. Elles ne redisent pas ce que le site dit déjà : trois annonces, puis un bouton vers la recherche ; un lien vers « Comment ça marche ».
- Chaque fait vient du site officiel du domaine ou des annonces (sources et date en bas de page). Ce qui change chaque année porte son année.
- On écrit « frais d'entrée », les mots des propriétaires, pas « séjour chez » : ce terme du CHM ne dit rien à un vacancier, il est expliqué une fois. La grille par saison (2027 : 20, 10 et 6 €) n'est pas publiée par le CHM : elle vient des propriétaires, recoupée avec leurs annonces, et la page la dit indicative.
- Le nombre d'annonces, les types et les prix sont **calculés**, jamais écrits dans le texte.
- Depuis une annonce, le lien **s'ouvre à côté** : la demande commencée n'est pas perdue.
- Le bouton des pages quartier vers la recherche n'est plus un lien : il créait une adresse `/recherche?quartier=…` par quartier et par langue, pour la même page.
- Sitemap : `lastmod` pour les logements seulement, la seule date connue avec certitude. `llms.txt` résume le site pour les assistants.
- Sur téléphone, la page se lit en quelques écrans (02/01/2027) : quartiers en photos à faire glisser, règles et questions à déplier (`cm-fold`, un `<details>`). Les réponses repliées restent dans le HTML.
- Deux logements semblables et sans nom gardent le même titre : pas de numéro (retiré par la PR #25), c'est le nom donné par le propriétaire (décision 037) qui les distingue.

**À relire chaque année** : frais d'entrée, dates de surveillance des plages, piscine et thalasso d'Euronat, ligne de bus (`web/src/app/pages/resort/resort-content.ts`).

## 040 — Téléphones, messages et sauvegardes chiffrés (02/01/2027)

**Contexte.** Les échanges étaient déjà chiffrés (HTTPS) et les mots de passe hachés. Mais une copie de la base, ou une sauvegarde prise sur le PC, donnait à lire les téléphones et les messages.

**Décision.**
- **Chiffrés dans la base** : téléphone du propriétaire et du voyageur, message du voyageur, réponse du propriétaire, texte collé dans l'assistant d'import. Un type Doctrine (`encrypted_text`) s'en charge : le reste du code n'y voit rien.
- **Pas l'email ni le nom** : on cherche par email (connexion, limites, « Retrouver mes demandes »), et ils servent aux listes. Les chiffrer demanderait un index à part, pour un gain faible.
- **La clé (`DATA_ENCRYPTION_KEY`) n'est pas dans la base**, et n'est pas `APP_SECRET` : changer celui-ci après une fuite ne doit pas rendre les téléphones illisibles.
- **Sans clé, la nouvelle version ne se met pas en ligne** (`/api/health` répond 503, Railway garde l'ancienne) : jamais de retour silencieux à l'écriture en clair.
- Les valeurs déjà en clair restent lisibles et sont converties par `app:privacy:encrypt`, chaque heure avec la purge : ni coupure, ni manipulation.
- **Sauvegardes** : gpg avec un mot de passe demandé à chaque fois. Un fichier de clé sur le même PC n'aurait protégé de rien.
- Les contacts trouvés par l'assistant étaient enregistrés une seconde fois, et survivaient à l'effacement des 30 jours : ils sont recalculés depuis le texte, plus jamais enregistrés.

**Aussi dans ce lot.**
- **Annonce suspendue** : un statut à part. Son propriétaire la corrige, l'éditeur la débloque (`--lift`).
- **10 brouillons au plus** par propriétaire : personne n'en prépare autant, un robot en ferait des milliers.

**Coût.** Ces champs ne se cherchent plus en SQL. Clé perdue, champs perdus : elle vit aussi dans le gestionnaire de mots de passe.

---

## 041 — L'import d'annonce passe chez Cloudflare (02/01/2027)

**Contexte.** Mistral a arrêté son accès gratuit à l'API (erreur 402) : l'import ne marchait plus. Contrainte inchangée (ADR 025) : ne rien payer.

**Décision.**
- **Cloudflare Workers AI, modèle `@cf/google/gemma-4-26b-a4b-it`**, sans réflexion préalable. Compte gratuit sans carte bancaire, 10 000 « neurones » par jour, environ 300 lectures d'annonce.
- Comparé le 02/01/2027 sur **14 vraies annonces jamais vues** (43 tarifs), relues par le code du site :

  | Modèle | Où | Tarifs justes | Parfaites | Prix inventés | Corrections |
  |---|---|---|---|---|---|
  | **gemma-4-26b** | Cloudflare | **40 / 43** | 4 | 0 | 14 |
  | mistral-small-3.1 | Cloudflare | 37 / 43 (2 illisibles) | 6 | 0 | 26 |
  | Qwen3.5-397B | OVHcloud | 37 / 43 | 3 | 0 | 20 |
  | gemma-4-26b | OVHcloud | 35 / 43 | 3 | 0 | 31 |

  Trois passages de suite donnent le même résultat, en 4 secondes par annonce.
- **Pas OVHcloud**, pourtant européen : sans compte, la limite est partagée avec tous ceux qui ont la même adresse. Mesuré : 34 appels refusés sur 36.
- **Pont `symfony/ai-generic-platform`** : l'adresse de Cloudflare est compatible OpenAI. Changer de fournisseur ne demande plus de nouveau paquet.
- Le pont ne reconnaît pas les refus propres à Cloudflare (modèle retiré, réservé au plan payant, compte inconnu) : `ListingImporter` lit le code HTTP et le motif. Ces cas mettent l'assistant en pause et sont journalisés en erreur, au lieu de passer pour une panne.

**Coût.** Une société américaine reçoit le texte de l'annonce, téléphones et emails masqués : page de confidentialité et registre mis à jour. Cloudflare s'engage à ne pas le garder ni s'en servir pour l'entraînement. Il retire ses modèles de temps en temps : changer `DEFAULT_MODEL` après une évaluation (`app:listing-import:eval`).

### Complément (02/01/2027) : la relecture du code, du texte brut au formulaire

L'IA lit, le code relit (ADR 025). Un essai en production sur trois annonces volontairement difficiles a montré que **la plupart des pertes venaient de la relecture, pas du modèle** : périodes louées écartées sans rien dire (« du 17 au 31 juillet »), surface « 45 m² » et prix « pro Nacht » non reconnus.

- **Rien ne se perd en silence** (`LeftOut`) : le texte collé est comparé au résultat, sans IA. Chaque ligne dont un prix ou une date n'a pas été repris est montrée telle quelle au propriétaire ; les équipements écrits mais pas cochés sont listés sous les cases. Le code demande, il n'ajoute pas. Mesuré sur toutes les réponses enregistrées, tous modèles confondus : 38 oublis sur 38 signalés ; en retirant une information à la fois des bonnes réponses, toutes sont signalées.
- **Les quatre langues du site** sont reconnues pour les dates, les unités, la capacité, la surface et les équipements.
- **Le code complète ce que le modèle oublie**, seulement quand c'est écrit sans ambiguïté (télévision, four, cafetière, place de parking, nombre de chambres). Au moindre doute, la case reste vide : une information fausse coûte plus cher qu'une information à saisir.
- Un équipement **en option ou à louer** n'est pas coché. « De 350 à 600 € » n'est pas un tarif.
- Téléphones et emails sont retirés de la description avec la phrase qui les annonce.

Mesuré en rejouant les réponses enregistrées de gemma-4-26b : 40 → **43 tarifs sur 43**, 4 → **14 annonces sans aucune correction sur 14**, sans recul avec aucun des autres modèles essayés. **Ces 14 annonces ont servi au réglage** : elles ne disent pas ce que vaut l'import sur une annonce neuve. Sur 26 autres annonces, seuls les ajouts et les alertes du code ont été contrôlés (deux erreurs, corrigées) ; les tarifs restent à mesurer avec le modèle.

## 042 — L'accueil montre des logements libres, l'invitation survit à la visite (02/01/2027)

**Contexte.** L'accueil complétait ses trois places avec les premières annonces venues, parfois entièrement louées. Le code d'un lien d'invitation (`?parrain=…`) se perdait dès que l'invité visitait le site avant de s'inscrire, ou revenait plus tard : ni lui ni son parrain n'avaient la mise en avant promise.

**Décision.**
- Les logements mis en avant par un parrainage restent toujours affichés en premier, même complets : c'est leur récompense. Les places restantes vont à ceux qui ont au moins une semaine libre dans la frise de huit semaines, puis, s'il en manque (hors saison), aux autres.
- Le code est gardé 30 jours dans le navigateur de l'invité (`ReferralMemory`), à partir du clic sur le lien. Le dernier lien ouvert l'emporte ; il est effacé à l'inscription.

**Coût.** Rien ne suit l'invité d'un appareil à l'autre. La page de confidentialité et le registre le disent.

## 043 — Des titres et des données faits pour les résultats de Google (02/01/2027)

**Contexte.** Le titre de l'accueil et ceux des logements étaient trop longs : Google les coupait. La page 2 de la recherche se déclarait comme un double de la première. Le prix n'était écrit que dans le texte.

**Décision.**
- Le grand titre de l'accueil nomme les deux domaines, les mots que les voyageurs cherchent.
- Les logements n'ont plus « | Cap Monta » dans leur titre : Google affiche déjà le nom du site au-dessus.
- Chaque page de la liste complète a sa propre adresse canonique. Une recherche avec des critères reste rattachée à « /recherche » : ses combinaisons sont sans fin.
- Chaque logement donne son prix à la semaine et son chemin (« CHM Montalivet › Écureuils ») en données structurées. Sans tarif publié, aucun prix n'est donné.

**Coût.** Google reste libre d'afficher autre chose, et met plusieurs semaines à relire le site. L'affichage enrichi des locations de vacances demande en plus la position exacte de chaque logement, que le site ne demande pas aux propriétaires.

## 044 — Bing prévenu de chaque annonce (02/01/2027)

**Contexte.** Bing relit le sitemap quand il veut, parfois des semaines après une nouvelle annonce. Il sert aussi aux réponses de plusieurs assistants.

**Décision.**
- **IndexNow** (indexnow.org), gratuit et sans compte : un appel dit quelles pages relire. Bing le partage avec les autres moteurs participants. Google n'y participe pas, il garde le sitemap.
- Prévenu quand une annonce est mise en ligne, retirée (par son propriétaire, par l'éditeur ou avec son compte) ou modifiée en ligne. Jamais pour un brouillon, ni pour les tarifs et le calendrier, qui changent trop souvent.
- Envoyé par le worker : le propriétaire n'attend pas. Une panne est retentée trois fois, puis abandonnée : le sitemap suffit, rien ne reste dans la file « failed ».
- La clé n'est pas un secret : elle prouve que le site est à nous, parce que le même texte est servi à `/<clé>.txt` (`web/public`). Un test vérifie que les deux correspondent.

**Données.** Seules des adresses publiques partent (logement et quartier, en quatre langues) : aucune donnée personnelle.
