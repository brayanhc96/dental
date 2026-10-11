#!/usr/bin/env bash
# Ejemplo: backup diario de la BD MySQL (Verpex/cPanel o equipo local con Git Bash).
# NUNCA commitear credenciales. Usar MYSQL_DEFAULTS_FILE (~/.my.cnf con [client] user/password)
# o exportar MYSQL_PWD en el entorno del cron.
#
# Salida: $BACKUP_DIR/<DB_NAME>-<fecha>.sql.gz (fuera del webroot y fuera del repo).
# Retención: borra *.sql.gz con más de RETENTION_DAYS días (default 30).
# Adjuntos (storage/app/private): ver scripts/backup-files.example.sh.
#
# Variables de entorno (todas opcionales):
#   BACKUP_DIR           destino (default: $HOME/backups/dentiflow/db)
#   DB_NAME              default clinica_dental
#   DB_HOST / DB_PORT    default 127.0.0.1 / 3306
#   DB_USER              default clinica_user
#   MYSQL_DEFAULTS_FILE  ruta a un .cnf con credenciales (recomendado)
#   MYSQLDUMP_BIN        binario mysqldump (Laragon: /c/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqldump.exe)
#   RETENTION_DAYS       default 30
#
# Uso:  ./backup-mysql.example.sh
# Cron diario (cPanel, 02:30):  30 2 * * * /home/USER/bin/backup-mysql.sh >> /home/USER/logs/backup-mysql.log 2>&1

set -euo pipefail

DATE="$(date +%Y%m%d-%H%M%S)"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups/dentiflow/db}"
DB_NAME="${DB_NAME:-clinica_dental}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_USER="${DB_USER:-clinica_user}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
MYSQLDUMP_BIN="${MYSQLDUMP_BIN:-mysqldump}"

mkdir -p "$BACKUP_DIR"
OUT="$BACKUP_DIR/${DB_NAME}-${DATE}.sql.gz"
TMP="$OUT.partial"

# Si el dump falla, no dejar un archivo parcial que parezca válido.
trap 'rm -f "$TMP"' ERR

DEFAULTS_ARGS=()
if [ -n "${MYSQL_DEFAULTS_FILE:-}" ]; then
  DEFAULTS_ARGS=(--defaults-extra-file="$MYSQL_DEFAULTS_FILE")
fi

# --single-transaction: dump consistente en InnoDB sin bloquear la app.
# --no-tablespaces: no exige el privilegio PROCESS (usuarios de cPanel).
"$MYSQLDUMP_BIN" "${DEFAULTS_ARGS[@]}" --host="$DB_HOST" --port="$DB_PORT" --user="$DB_USER" \
  --single-transaction --quick --routines --triggers --no-tablespaces \
  "$DB_NAME" | gzip -9 > "$TMP"
mv "$TMP" "$OUT"

# Retención: solo dumps de esta BD con más de RETENTION_DAYS días.
find "$BACKUP_DIR" -name "${DB_NAME}-*.sql.gz" -mtime +"$RETENTION_DAYS" -delete

echo "OK: $OUT ($(du -h "$OUT" | cut -f1))"
