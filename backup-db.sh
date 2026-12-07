#!/bin/sh
# Разовый дамп базы в backups/.
set -e
cd "$(dirname "$0")"
mkdir -p backups

PASS=$(docker exec vestnik_ojs_backup printenv DB_PASSWORD 2>/dev/null | tr -d '\r\n')
USER=$(docker exec vestnik_ojs_backup printenv DB_USER 2>/dev/null | tr -d '\r\n')
NAME=$(docker exec vestnik_ojs_backup printenv DB_NAME 2>/dev/null | tr -d '\r\n')

if [ -z "$PASS" ]; then
    echo "Контейнер резервного копирования не запущен - пароль взять неоткуда."
    echo "Запустите стенд и повторите."
    exit 1
fi

OUT="manual-$(date +%Y%m%d-%H%M).sql.gz"
docker exec vestnik_ojs_backup sh -c "mariadb-dump -h db -u '$USER' -p'$PASS' --single-transaction --quick --default-character-set=utf8mb4 '$NAME' | gzip -9 > /backups/$OUT"
echo "Готово: backups/$OUT ($(du -h "backups/$OUT" | cut -f1))"
