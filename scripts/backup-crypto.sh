# Chiffrement des sauvegardes, partagé par backup-prod.sh et restore-check.sh (à sourcer).
# gpg en AES-256 avec un mot de passe : rien d'autre à conserver, et une sauvegarde abîmée ou
# modifiée est refusée à l'ouverture. Le mot de passe n'est écrit nulle part.

# Jamais en argument d'une commande (visible de tout l'ordinateur) : toujours par un tuyau.
encrypt() { # encrypt SOURCE DESTINATION
  gpg --batch --yes --quiet --pinentry-mode loopback --passphrase-fd 3 --cipher-algo AES256 \
    --no-symkey-cache --symmetric --output "$2" "$1" 3<<<"$BACKUP_PASSWORD"
}
decrypt() { # decrypt SOURCE > clair
  gpg --batch --quiet --pinentry-mode loopback --passphrase-fd 3 --no-symkey-cache \
    --decrypt "$1" 3<<<"$BACKUP_PASSWORD" 2>/dev/null
}

need_gpg() {
  command -v gpg >/dev/null || { echo "gpg est absent : sudo apt install gnupg"; exit 1; }
}

# Le même mot de passe pour toutes les sauvegardes : il doit ouvrir la dernière. La première
# fois, il est demandé deux fois, une faute de frappe rendrait la sauvegarde illisible.
# BACKUP_PASSWORD peut aussi venir de l'environnement (tests).
ask_backup_password() {
  local last again=""
  last=$(ls -1t backups/cap-monta-*.dump.gpg 2>/dev/null | head -1 || true)

  if [ -z "${BACKUP_PASSWORD:-}" ]; then
    if [ -z "$last" ]; then
      echo "Choisis le mot de passe de tes sauvegardes (12 caractères au moins) et note-le dans"
      echo "ton gestionnaire de mots de passe : sans lui, elles sont illisibles."
    fi
    read -rsp "Mot de passe des sauvegardes : " BACKUP_PASSWORD; echo
    if [ -z "$last" ]; then
      read -rsp "Encore une fois : " again; echo
      [ "$BACKUP_PASSWORD" = "$again" ] || { echo "Les deux ne sont pas pareils : recommence."; exit 1; }
    fi
  fi

  [ "${#BACKUP_PASSWORD}" -ge 12 ] || { echo "Mot de passe trop court : 12 caractères au moins."; exit 1; }
  if [ -n "$last" ] && ! decrypt "$last" >/dev/null; then
    echo "Ce mot de passe n'ouvre pas $last : rien n'a été fait."; exit 1
  fi
}
