# Déploiement sur Railway

État au 25/09/2026 : tout est prêt dans le dépôt (Dockerfiles, fichiers `railway*.json`, variables listées ci-dessous). Le site n'est pas encore en ligne. Compte 5 à 10 $/mois (offre Hobby).

## Architecture

```
                 Internet (HTTPS, domaine public)
                              │
                     ┌────────▼────────┐
                     │   web (Node)    │  Angular SSR, 4 langues
                     │  server.mjs     │  relaie /api et /media ─┐
                     └─────────────────┘                         │ réseau privé
                                                                 │
   ┌──────────────────────┐   ┌─────────────────┐   ┌────────────▼───────────┐
   │ cron (toutes les h)  │   │ worker          │   │ api (FrankenPHP)       │
   │ expire, purge RGPD,  │   │ messenger:      │   │ Symfony, photos sur    │
   │ nettoyage limiteurs  │   │ consume async   │   │ volume /app/public/media│
   └──────────┬───────────┘   └────────┬────────┘   └───────────┬────────────┘
              └────────────────────────┼────────────────────────┘
                              ┌────────▼───────┐   ┌──────────┐
                              │  PostgreSQL 18 │   │  Redis   │
                              └────────────────┘   └──────────┘
```

Un seul domaine public (décision 009) : seul le service **web** a un domaine. L'API n'est joignable que par le réseau privé, via le relais de `server.ts`.

## Services à créer

Tous depuis le même dépôt GitHub, région **EU West (Amsterdam)**. Railway a abandonné « Config as Code » : depuis le 28/08/2026 un nouveau service ne peut plus lire `railway*.json`. Ces fichiers restent dans le dépôt comme référence, mais les réglages se saisissent à la main dans *Settings*.

| Service | Root Directory | Réglages (Settings) | Domaine public |
|---|---|---|---|
| `web` | `/web` | Healthcheck `/robots.txt`, restart On Failure ×5, variable `PORT=4000` | `www.capmonta.fr` et `cap-monta.up.railway.app`, port 4000 |
| `api` | `/api` | Pre-deploy `sh -c 'php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration && php bin/console app:districts:sync'`, healthcheck `/api/health`, restart On Failure ×5, variable `PORT=8080` | **non** |
| `worker` | `/api` | Start `php bin/console messenger:consume async --time-limit=3600 --memory-limit=200M` (sans `-vv` : Railway classait chaque message traité en erreur), restart Always, pas de healthcheck | non |
| `cron` | `/api` | Start `sh -c 'php bin/console app:booking-requests:expire && php bin/console app:stay-alerts:notify && php bin/console app:calendars:remind && php bin/console app:privacy:purge && php bin/console cache:pool:prune && php bin/console app:stats:weekly'`, Cron Schedule `17 * * * *`, restart Never | non |
| `Postgres` | modèle PostgreSQL de Railway | — | non |
| `Redis` | modèle Redis de Railway | — | non |

Le Builder passe seul sur « Dockerfile » grâce au Dockerfile du Root Directory.

`api` : **volume** monté sur `/app/public/media` (les photos). Sans volume, toutes les photos disparaissent au déploiement suivant.

Les migrations passent avant chaque déploiement de `api` (pre-deploy), suivies de `app:districts:sync` qui crée les quartiers du CHM manquants (sans eux, aucune annonce CHM ne peut être créée ; les fixtures ne tournent jamais en prod). Si une étape échoue, l'ancienne version reste en ligne.

## Variables

Les valeurs `${{…}}` sont des références Railway : elles se mettent à jour seules.

### api, worker et cron (les mêmes pour les trois : *Shared Variables*)

| Variable | Valeur |
|---|---|
| `APP_ENV` | `prod` |
| `APP_DEBUG` | `0` |
| `APP_SECRET` | 32 caractères aléatoires, `openssl rand -hex 16`. **Jamais celui de dev** : il signe les liens de mot de passe et de vérification. |
| `DATA_ENCRYPTION_KEY` | 40 caractères aléatoires créés **dans le gestionnaire de mots de passe**, où ils restent. Chiffre les téléphones et les messages. La perdre, c'est perdre ces champs ; ne jamais la changer. **À poser avant de déployer** : sans elle, `/api/health` répond 503 et Railway garde la version précédente. |
| `DATABASE_URL` | `${{Postgres.DATABASE_URL}}?serverVersion=17&charset=utf8` |
| `REDIS_URL` | `${{Redis.REDIS_URL}}` |
| `LOCK_DSN` | `${{Redis.REDIS_URL}}?timeout=1&read_timeout=1` |
| `MESSENGER_TRANSPORT_DSN` | `doctrine://default?auto_setup=0` |
| `TRUSTED_PROXIES` | `PRIVATE_SUBNETS,100.64.0.0/10` |
| `CORS_ALLOW_ORIGIN` | `^https://www\.capmonta\.fr$` (avec `^` et `$` : sans eux, `www.capmonta.fr.pirate.com` passerait) |
| `DEFAULT_URI` | `https://www.capmonta.fr` |
| `APP_FRONT_URL` | `https://www.capmonta.fr` |
| `MAILER_DSN` | `smtp://bb76d4001%40smtp-brevo.com:CLE_SMTP@smtp-relay.brevo.com:587` (clé `cap-monta` de Brevo, jamais dans le dépôt) |
| `MAILER_FROM` | `noreply@damienchauveau-dev.fr` (domaine authentifié chez Brevo). Le nom « Cap Monta » est ajouté par le code |
| `APP_MODERATION_EMAIL` | ton adresse |
| `HEALTH_TOKEN` | aléatoire, pour voir le détail de `/api/health` |
| `PHOTOS_DIR` | `public/media/photos` |
| `PHOTOS_BASE_URL` | `https://www.capmonta.fr/media/photos` |
| `CLOUDFLARE_ACCOUNT_ID` | le numéro du compte Cloudflare (dans l'adresse du tableau de bord), pour l'import d'annonce |
| `CLOUDFLARE_API_TOKEN` | un jeton Cloudflare avec le seul droit « Workers AI » (lecture et écriture) |
| `SUPPORT_URL` | `https://ko-fi.com/capmonta` |

### web

| Variable | Valeur |
|---|---|
| `SITE_URL` | `https://www.capmonta.fr` (obligatoire : le serveur refuse de démarrer sans) |
| `API_URL` | `http://${{api.RAILWAY_PRIVATE_DOMAIN}}:8080` |
| `NG_ALLOWED_HOSTS` | `www.capmonta.fr,cap-monta.up.railway.app` (les noms exacts seulement ; tous renvoient vers `SITE_URL`, **jamais** `*.up.railway.app` : n'importe qui peut créer un sous-domaine Railway) |

### Domaine

`capmonta.fr`, acheté chez **OVH** le 01/01/2027 (2 ans), avec une adresse email Zimbra. Le site est à **`www.capmonta.fr`**, branché comme le portfolio : Railway ne donne qu'un nom à viser, pas d'adresse IP, et OVH ne sait faire pointer vers un nom qu'une adresse avec « www ».

1. **Railway** : service `web` → *Settings* → *Networking* → *Custom Domain*, `www.capmonta.fr`, port 4000. Railway donne un `CNAME` et, s'il le demande, un `TXT` de vérification.
2. **OVH** : *Noms de domaine* → `capmonta.fr` → *Zone DNS*. Supprimer les lignes `A` et `TXT` (`3|welcome`) de **`www`**, puis ajouter le `CNAME` (et le `TXT`) de Railway. **Ne pas toucher** aux `MX` ni au `TXT` `v=spf1…` : ce sont les emails.
3. **OVH** : garder la redirection de `capmonta.fr` vers `www.capmonta.fr`. Elle ne gère pas le HTTPS : toujours partager l'adresse avec « www ».
4. Quand Railway affiche le domaine en vert : changer **en une fois** les variables ci-dessus (`APP_FRONT_URL`, `DEFAULT_URI`, `CORS_ALLOW_ORIGIN`, `PHOTOS_BASE_URL`, `SITE_URL`, `NG_ALLOWED_HOSTS`), puis déployer.

`cap-monta.up.railway.app` **reste branché** : il renvoie vers la même page de `www.capmonta.fr`, pour les liens déjà partagés. Revenir en arrière : remettre les anciennes variables.

## Avant la première mise en ligne

1. Chez Cloudflare (dash.cloudflare.com) : compte gratuit, **sans carte bancaire**. Le quota du jour épuisé, l'assistant s'arrête jusqu'au lendemain, rien n'est facturé.
2. Créer le jeton avec le seul droit « Workers AI ».
3. Tester les deux images en local :
   ```bash
   docker build -t cap-monta-api api && docker build -t cap-monta-web web
   ```
4. Pages légales : remplies le 28/09 (Railway, région EU West, contact@damienchauveau-dev.fr redirigé chez OVH).
5. Base de données : l'utilisateur fourni par Railway est superutilisateur. Créer un rôle pour l'application, sans ce droit :
   ```sql
   CREATE ROLE capmonta_app LOGIN PASSWORD '…';
   GRANT CONNECT ON DATABASE railway TO capmonta_app;
   GRANT USAGE ON SCHEMA public TO capmonta_app;
   GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA public TO capmonta_app;
   GRANT USAGE, SELECT ON ALL SEQUENCES IN SCHEMA public TO capmonta_app;
   ALTER DEFAULT PRIVILEGES IN SCHEMA public GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO capmonta_app;
   ```
   L'application (`api`, `worker`, `cron`) se connecte avec ce rôle ; les migrations (`preDeployCommand`) gardent le rôle propriétaire. Optionnel au lancement, conseillé ensuite.
6. Photos du site (accueil, quartiers) : elles ne sont pas dans le dépôt. Soit les générer (`npm run photos`) et les versionner une fois les droits vérifiés, soit laisser l'aplat océan actuel.

## Après chaque mise en ligne : les vérifications

```bash
SITE=https://www.capmonta.fr

# 1. Les pages répondent, dans les 4 langues, et le relais vers l'API marche
for p in / /en/ /nl/recherche /de/comment-ca-marche /api/districts; do
  curl -s -o /dev/null -w "$p %{http_code}\n" $SITE$p
done

# 2. Aucune trace d'erreur exposée (APP_DEBUG=0) : pas de "trace" dans la réponse
curl -s $SITE/api/accommodations/nexiste-pas | grep -c trace        # doit afficher 0

# 3. En-têtes de sécurité
curl -sI $SITE | grep -iE "content-security|x-frame|strict-transport|referrer"

# 4. Le limiteur voit la vraie IP : 6 demandes d'affilée → la 6e en 429,
#    même en changeant X-Forwarded-For à chaque fois
for i in 1 2 3 4 5 6; do
  curl -s -o /dev/null -w "%{http_code} " -H "X-Forwarded-For: 10.0.0.$i" \
    -H 'Content-Type: application/json' -d '{"email":"x@example.com"}' \
    $SITE/api/booking-requests/recover
done; echo

# 5. Santé détaillée
curl -s -H "X-Health-Token: $HEALTH_TOKEN" $SITE/api/health

# 6. Sitemap et robots
curl -s $SITE/robots.txt; curl -s $SITE/sitemap.xml | grep -c "<url>"
```

Si le test 4 renvoie six 200 : `TRUSTED_PROXIES` est trop large. Si tous les visiteurs se bloquent entre eux : il est trop étroit. Regarder alors l'IP vue par l'API dans les journaux Railway.

## Exploitation

- **Sauvegardes** : l'offre Hobby de Railway n'en fait pas (réservé à Pro). Elles se font depuis le PC, **une fois par semaine** et avant toute migration délicate. `pg_dump` tourne dans le conteneur Postgres (`railway ssh`), la sauvegarde revient par la liaison SSH : la base n'a **pas** d'accès public (ne pas activer *Public Access*) et aucun mot de passe n'est manipulé.
  ```bash
  # Une seule fois
  npm install -g @railway/cli   # ou : bash <(curl -fsSL cli.new) si npm refuse (EACCES)
  railway login
  railway link                  # à la racine du dépôt : aware-heart, production, api
  ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519_railway -C "railway cap-monta"   # si ta clé habituelle sert déjà à un autre compte Railway
  railway ssh --service Postgres -- true                                     # enregistre la clé (répondre oui)

  make backup-prod        # base (backups/cap-monta-AAAA-MM-JJ.dump.gpg, 12 gardées) et photos (backups/photos-AAAA-MM-JJ.tar.gpg, 3 gardées)
  make restore-check      # restaure dans un Postgres 18 jetable et compte comptes / logements / demandes
  ```
  Les sauvegardes sont **chiffrées** (gpg, AES-256). Le mot de passe est choisi à la première, puis demandé à chaque fois ; il n'est écrit nulle part : le garder dans le gestionnaire de mots de passe. Les anciennes sauvegardes en clair sont chiffrées au passage.

  La prod est en **PostgreSQL 18** (image `postgres-ssl:18`) : le contrôle local utilise `postgres:18-alpine`. `railway connect --tunnel-only` ne marche pas (Railway refuse la redirection de port sans commande). Restaurer en prod, seulement en cas de perte :
  ```bash
  gpg -d backups/cap-monta-AAAA-MM-JJ.dump.gpg > /tmp/base.dump && gpg -d backups/photos-AAAA-MM-JJ.tar.gpg > /tmp/photos.tar
  railway ssh --service Postgres -- pg_restore -h /var/run/postgresql -U postgres -d railway --clean --if-exists --no-owner --no-acl < /tmp/base.dump
  railway ssh --service api -- tar -xf - -C /app/public/media < /tmp/photos.tar
  rm /tmp/base.dump /tmp/photos.tar
  ```
  Les téléphones et les messages restent chiffrés dans la sauvegarde : la restaurer ailleurs demande aussi `DATA_ENCRYPTION_KEY`.

  `backups/` est ignoré par Git : données personnelles, elles ne quittent pas le PC. Les photos viennent du volume de `api`. Si leur copie échoue, la base du jour est gardée quand même et la commande le dit.
- **Surveillance** : UptimeRobot (gratuit) sur `https://www.capmonta.fr/api/health`, alerte si le code n'est pas 200 ou si la réponse contient `degraded`.
- **Worker** : s'il s'arrête, les emails et les expirations attendent. `/api/health` le signale (`worker`). La tâche horaire rattrape les expirations.
- **Emails en échec** : `php bin/console messenger:failed:show` (shell Railway sur `worker`). Purgés après 30 jours.
- **Retour arrière** : Railway → service → *Deployments* → le déploiement précédent → *Redeploy*. Une migration déjà passée ne se défait pas toute seule : `php bin/console doctrine:migrations:migrate prev` (toutes les migrations savent redescendre, testé le 25/09). **Ne pas revenir avant le 02/01/2027** : ces versions ne savent pas lire les téléphones et messages chiffrés.
- **Si Redis tombe** : le site continue (calendrier relu en base, réservations protégées par la contrainte d'exclusion). Testé le 25/09.
- **Retirer une annonce** : `php bin/console app:accommodation:suspend <slug> --reason="…"` (shell Railway sur `api`). Son propriétaire peut la corriger, pas la republier. Une fois corrigée : même commande avec `--lift`, et il la remet en ligne lui-même.
- **Tâche horaire** (`cron`) : expiration des demandes, alertes « Prévenez-moi », rappel mensuel des calendriers, purge RGPD, chiffrement de ce qui serait resté en clair (`app:privacy:encrypt`), nettoyage des compteurs des limiteurs, bilan du lundi. Changement des CGU : `app:terms:notify`, à lancer une fois à la main après avoir changé `TermsOfUse::VERSION`. **La commande vient de Railway** (service `cron` → *Settings* → *Custom Start Command*), pas de `railway.cron.json` : une étape ajoutée au fichier doit l'être là-bas aussi.
