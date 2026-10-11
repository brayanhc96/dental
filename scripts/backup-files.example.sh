#!/usr/bin/env bash
# Ejemplo: copia diaria de adjuntos de pacientes (storage/app/private, tabla patient_files).
# Complementa scripts/backup-mysql.example.sh (la BD sola no basta: los archivos viven en disco).
# NUNCA commitear archivos ni credenciales.
#
# Salida: $BACKUP_DIR/files-private-<fecha>.tar.gz (fuera del webroot y fuera del repo).
# Retención: borra *.tar.gz con más de RETENTION_DAYS días (default 30).
#
# Variables de entorno (todas opcionales):
#   APP_DIR          raíz de la app (default: carpeta padre de este script)
#   STORAGE_DIR      carpeta a respaldar (default: $APP_DIR/storage/app/private)
#   BACKUP_DIR       destino (default: $HOME/backups/dentiflow/files)
#   RETENTION_DAYS   default 30
#
# Uso:  ./backup-files.example.sh
# Restore: tar -xzf files-private-<fecha>.tar.gz -C <APP_DIR>/storage/app   (recrea storage/app/private)

set -euo pipefail

DATE="$(date +%Y%m%d-%H%M%S)"
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP_DIR="${APP_DIR:-$(dirname "$SCRIPT_DIR")}"
STORAGE_DIR="${STORAGE_DIR:-$APP_DIR/storage/app/private}"
BACKUP_DIR="${BACKUP_DIR:-$HOME/backups/dentiflow/files}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"

if [ ! -d "$STORAGE_DIR" ]; then
  echo "ERROR: no existe $STORAGE_DIR" >&2
  exit 1
fi

mkdir -p "$BACKUP_DIR"
OUT="$BACKUP_DIR/files-private-${DATE}.tar.gz"
TMP="$OUT.partial"
trap 'rm -f "$TMP"' ERR

# -C: el archivo contiene la ruta relativa "private/..." para restaurar en storage/app.
tar -czf "$TMP" -C "$(dirname "$STORAGE_DIR")" "$(basename "$STORAGE_DIR")"
mv "$TMP" "$OUT"

find "$BACKUP_DIR" -name 'files-private-*.tar.gz' -mtime +"$RETENTION_DAYS" -delete

echo "OK: $OUT ($(du -h "$OUT" | cut -f1))"
