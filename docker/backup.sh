#!/bin/sh
# Резервное копирование журнала: база и загруженные файлы.
set -eu

DIR=/backups
RETENTION_DAYS="${RETENTION_DAYS:-14}"
LOG="$DIR/backup.log"

log() { echo "$(date '+%Y-%m-%d %H:%M:%S')  $1" >> "$LOG"; }

mkdir -p "$DIR"

while true; do
    STAMP=$(date +%Y%m%d)
    SQL="$DIR/db-$STAMP.sql.gz"
    FILES="$DIR/files-$STAMP.tar.gz"

    if [ ! -f "$SQL" ] || [ ! -f "$FILES" ]; then
        log "начинаю копию за $STAMP"

        # --single-transaction не блокирует работу журнала во время дампа.
        if mariadb-dump -h db -u "$DB_USER" -p"$DB_PASSWORD" --single-transaction --quick --default-character-set=utf8mb4 "$DB_NAME" 2>>"$LOG" | gzip -9 > "$SQL.tmp"; then
            mv "$SQL.tmp" "$SQL"
            log "база: $(du -h "$SQL" | cut -f1)"
        else
            rm -f "$SQL.tmp"
            log "ОШИБКА: дамп базы не удался"
        fi

        # IPGeoDB.mmdb - публичная база геолокации на 120 МБ, OJS скачивает её
        # заново раз в месяц. В резервной копии ей делать нечего.
        if tar czf "$FILES.tmp" --exclude=files/usageStats/IPGeoDB.mmdb -C /data files public 2>>"$LOG"; then
            mv "$FILES.tmp" "$FILES"
            log "файлы: $(du -h "$FILES" | cut -f1)"
        else
            rm -f "$FILES.tmp"
            log "ОШИБКА: архив файлов не создан"
        fi

        find "$DIR" -maxdepth 1 -name 'db-*.sql.gz' -mtime "+$RETENTION_DAYS" -delete
        find "$DIR" -maxdepth 1 -name 'files-*.tar.gz' -mtime "+$RETENTION_DAYS" -delete
        log "копия за $STAMP готова, храним $RETENTION_DAYS суток"
    fi

    sleep 3600
done
