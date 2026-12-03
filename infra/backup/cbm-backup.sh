#!/usr/bin/env bash
# Backup Cap Bunga Matahari -> /var/backups/capbungamatahari
#   harian  : pg_dump database `cbm` (format custom), simpan 14 hari
#   mingguan: tar storage/app/public (gambar produk, banner, video), simpan 4 minggu
# Dipasang di /usr/local/bin/cbm-backup.sh, dijalankan root via /etc/cron.d/capbungamatahari-backup.
# Pulihkan DB: sudo -u postgres pg_restore -d cbm --clean --if-exists <file.dump>
set -euo pipefail
umask 077
DIR=/var/backups/capbungamatahari
APP=/var/www/capbungamatahari/backend
STAMP=$(date +%Y%m%d-%H%M)
mkdir -p "$DIR/db" "$DIR/storage"
chmod 700 "$DIR"

sudo -u postgres pg_dump -Fc cbm > "$DIR/db/cbm-$STAMP.dump.tmp"
mv "$DIR/db/cbm-$STAMP.dump.tmp" "$DIR/db/cbm-$STAMP.dump"
find "$DIR/db" -name 'cbm-*.dump' -mtime +14 -delete

if [ "$(date +%u)" = "7" ] || [ "${1:-}" = "--with-storage" ]; then
  tar -czf "$DIR/storage/storage-$STAMP.tar.gz.tmp" -C "$APP/storage/app" public
  mv "$DIR/storage/storage-$STAMP.tar.gz.tmp" "$DIR/storage/storage-$STAMP.tar.gz"
  ls -1t "$DIR"/storage/storage-*.tar.gz | tail -n +5 | xargs -r rm -f
fi
