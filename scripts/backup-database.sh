#!/usr/bin/env bash
set -euo pipefail

# Backup harian MySQL SENJU Omakase.
# Variabel dapat diisi lewat environment atau file .env.backup di root proyek.
APP_DIR="${APP_DIR:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"

if [ -f "$APP_DIR/.env.backup" ]; then
  set -a
  # shellcheck disable=SC1091
  . "$APP_DIR/.env.backup"
  set +a
fi

BACKUP_DIR="${BACKUP_DIR:-$APP_DIR/storage/backups}"
RETENTION_DAYS="${RETENTION_DAYS:-14}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_DATABASE="${DB_DATABASE:?DB_DATABASE wajib diisi}"
DB_USERNAME="${DB_USERNAME:?DB_USERNAME wajib diisi}"
DB_PASSWORD="${DB_PASSWORD:-}"

umask 077
mkdir -p "$BACKUP_DIR"

timestamp="$(date +%Y%m%d-%H%M%S)"
file="$BACKUP_DIR/senju-$timestamp.sql.gz"
cnf="$(mktemp)"
trap 'rm -f "$cnf"' EXIT

cat > "$cnf" <<EOF
[client]
host=$DB_HOST
port=$DB_PORT
user=$DB_USERNAME
password=$DB_PASSWORD
EOF

mysqldump --defaults-extra-file="$cnf" \
  --single-transaction \
  --quick \
  --routines \
  --triggers \
  --events \
  --set-gtid-purged=OFF \
  "$DB_DATABASE" | gzip -9 > "$file"

if [ ! -s "$file" ]; then
  echo "Backup gagal: $file kosong" >&2
  exit 1
fi

find "$BACKUP_DIR" -type f -name 'senju-*.sql.gz' -mtime +"$RETENTION_DAYS" -delete

echo "Backup selesai: $file"
