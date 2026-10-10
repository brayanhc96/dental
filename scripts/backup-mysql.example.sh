#!/usr/bin/env bash
# Ejemplo: backup MySQL para Verpex/cPanel (ajustar rutas y credenciales).
# NO commitear credenciales. Copiar a servidor fuera del webroot y cron diario.
#
# Uso: ./backup-mysql.example.sh
# Retención: borrar dumps > 30 días (ajustar find).

set -euo pipefail

DATE="$(date +%Y%m%d-%H%M)"
BACKUP_DIR="${BACKUP_DIR:-/home/USER/backups/dentiflow}"
DB_NAME="${DB_NAME:-clinica_dental}"
DB_USER="${DB_USER:-clinica_user}"
# DB_PASS: exportar en entorno o usar ~/.my.cnf

mkdir -p "$BACKUP_DIR"
OUT="$BACKUP_DIR/${DB_NAME}-${DATE}.sql.gz"

mysqldump --single-transaction --quick "$DB_NAME" | gzip -9 > "$OUT"

find "$BACKUP_DIR" -name '*.sql.gz' -mtime +30 -delete

echo "OK: $OUT"
