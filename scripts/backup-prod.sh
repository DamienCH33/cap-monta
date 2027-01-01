#!/usr/bin/env bash
# Sauvegarde la base et les photos de prod sans rien exposer sur Internet : pg_dump tourne DANS
# le conteneur Postgres de Railway (railway ssh), tar dans celui de l'API (volume des photos), et
# les deux reviennent en base64 par la liaison SSH.
# Même version de pg_dump que le serveur, aucun mot de passe manipulé ni affiché.
# Prérequis une seule fois : CLI Railway, `railway login`, `railway link`, clé SSH enregistrée.
#
# Pourquoi pas `railway connect --tunnel-only` : Railway refuse la redirection de port
# des sessions SSH sans commande (« port forwarding rides your dev.new session… not -N »).
set -euo pipefail

IMAGE=postgres:18-alpine       # pour contrôler la sauvegarde en local (même version que la prod)
KEEP=12
KEEP_PHOTOS=3                  # chaque archive contient toutes les photos : trois suffisent
out="backups/cap-monta-$(date +%F).dump"
photos="backups/photos-$(date +%F).tar"

command -v railway >/dev/null || { echo "CLI Railway absente : voir docs/deploiement.md"; exit 1; }

raw=$(mktemp)
trap 'rm -f "$raw" "$out.part" "$photos.part"' EXIT

# receive SERVICE FICHIER < script : lance le script dans le conteneur du service et décode ce
# qu'il écrit entre @@DEBUT@@ et @@FIN@@. Il arrive par l'entrée standard : pas de souci de
# guillemets, pas de terminal alloué (sortie propre).
receive() {
  railway ssh --service "$1" -- sh >"$raw" 2>&1 || true

  if ! grep -q '^@@FIN@@' "$raw"; then
    echo "La sauvegarde n'a pas abouti ($1). Réponse de Railway :"
    sed -E '/^[A-Za-z0-9+\/=]{60,}\r?$/d; s/(PASSWORD[=:] *|postgresql:\/\/[^:]*:)[^@ ]*/\1***/Ig; s/^/  | /' "$raw"
    return 1
  fi

  sed -n '/^@@DEBUT@@/,/^@@FIN@@/p' "$raw" | sed '1d;$d' | tr -d '\r' | base64 -d > "$2"
}

mkdir -p backups

# La base. Connexion par le socket local, sans mot de passe.
receive Postgres "$out.part" <<'REMOTE'
f=/tmp/cap-monta-backup.dump
if pg_dump -h /var/run/postgresql -U "${PGUSER:-postgres}" -d "${PGDATABASE:-railway}" \
     --format=custom --no-owner --no-acl >"$f" 2>"$f.err"; then
  echo @@DEBUT@@; base64 "$f"; echo @@FIN@@
else
  echo "pg_dump a échoué :"; cat "$f.err"
fi
rm -f "$f" "$f.err"
REMOTE

# Une sauvegarde illisible ne doit pas remplacer les bonnes.
docker run --rm -i "$IMAGE" pg_restore --list < "$out.part" >/dev/null \
  || { echo "Sauvegarde reçue mais illisible par pg_restore : rien n'est gardé."; exit 1; }
mv "$out.part" "$out"
echo "Base : $out ($(du -h "$out" | cut -f1))"
ls -1t backups/cap-monta-*.dump | tail -n +$((KEEP + 1)) | xargs -r rm --

# Les photos. Si cette étape échoue, la base du jour est déjà gardée.
receive api "$photos.part" <<'REMOTE' || { echo "La base est sauvegardée, PAS les photos."; exit 1; }
d=/app/public/media
f=/tmp/cap-monta-photos.tar
if [ -d "$d/photos" ] && tar -cf "$f" -C "$d" photos 2>"$f.err"; then
  echo @@DEBUT@@; base64 "$f"; echo @@FIN@@
else
  echo "tar a échoué :"; cat "$f.err" 2>/dev/null || echo "dossier $d/photos absent"
fi
rm -f "$f" "$f.err"
REMOTE

count=$(tar -tf "$photos.part" 2>/dev/null | grep -vc '/$' || true)
[ "${count:-0}" -gt 0 ] \
  || { echo "Archive des photos vide ou illisible : elle n'est pas gardée. La base, si."; exit 1; }
mv "$photos.part" "$photos"
echo "Photos : $photos ($count fichiers, $(du -h "$photos" | cut -f1))"
ls -1t backups/photos-*.tar | tail -n +$((KEEP_PHOTOS + 1)) | xargs -r rm --

echo "Gardées : les $KEEP dernières bases, les $KEEP_PHOTOS dernières archives de photos."
echo "Vérifier que la base se restaure : make restore-check"
