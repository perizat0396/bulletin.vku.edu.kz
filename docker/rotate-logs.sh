#!/bin/sh
# Ротация журналов в томе файлов OJS: планировщик (scheduler.log), очередь
# заданий (jobs.log), ORCID (orcid.log).
set -u

MAX_BYTES="${LOG_MAX_BYTES:-1048576}"
KEEP="${LOG_KEEP:-4}"

for log in /var/www/files/scheduler.log /var/www/files/jobs.log /var/www/files/orcid.log; do
    [ -f "$log" ] || continue
    size=$(wc -c < "$log")
    [ "$size" -gt "$MAX_BYTES" ] || continue

    rm -f "$log.$KEEP.gz"
    i=$KEEP
    while [ "$i" -gt 1 ]; do
        prev=$((i - 1))
        [ -f "$log.$prev.gz" ] && mv "$log.$prev.gz" "$log.$i.gz"
        i=$prev
    done
    # Строки, записанные между сжатием и обнулением (доли секунды), теряются.
    gzip -c "$log" > "$log.1.gz.tmp" && mv "$log.1.gz.tmp" "$log.1.gz" && : > "$log"
done
