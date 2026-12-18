#!/bin/bash
set -eu
umask 077
cd /archives
verify() (
    set -eu
    name="$1"
    sha256sum -c "$name.sha256"
    dir=$(mktemp -d /tmp/check.XXXXXXXX)
    trap 'mongod --dbpath "$dir" --shutdown >/dev/null 2>&1 || true; if [[ "$dir" == /tmp/check.???????? ]]; then rm -rf -- "$dir"; fi' EXIT
    mongod --dbpath "$dir" --port 27019 --bind_ip 127.0.0.1 --fork --logpath "$dir/log" --wiredTigerCacheSizeGB 0.25
    mongorestore --host 127.0.0.1 --port 27019 --gzip --archive="$name" --stopOnError --quiet
    mongosh --quiet --port 27019 QuanLyTrungTam --eval '
        const names=db.getCollectionNames();
        if (!names.includes("TaiKhoan") || !names.includes("HocVien")) quit(2);
        for(const n of names) if(!db.getCollection(n).validate().valid) quit(3);
    '
    date -u +%FT%TZ > "$name.ok"
)
create() (
    set -eu
    name="$(date -u +%Y%m%dT%H%M%SZ).archive.gz"
    mongodump --host mongo --db QuanLyTrungTam --gzip --archive="$name.part" --quiet
    mv "$name.part" "$name"
    sha256sum "$name" > "$name.sha256"
    verify "$name"
    # Keep the newest 14 successfully restored archives.
    for old in $(ls -1 *.archive.gz.ok | sort -r | tail -n +15); do
        [[ "$old" =~ ^[0-9]{8}T[0-9]{6}Z\.archive\.gz\.ok$ ]] || continue
        base="${old%.ok}"
        rm -f -- "$old" "$base" "$base.sha256"
    done
)
while true; do
    for job in /jobs/*.job; do
        [ -f "$job" ] || continue
        cmd=$(basename "$job" .job)
        mv "$job" /jobs/current
        set +e
        if [ "$cmd" = create ]; then
            create
        elif [[ "$cmd" =~ ^[0-9]{8}T[0-9]{6}Z\.archive\.gz$ ]]; then
            rm -f -- "$cmd.ok"
            verify "$cmd"
        else
            false
        fi
        code=$?
        set -e
        echo "$cmd $code $(date -u +%FT%TZ)" > /jobs/result
        rm -f /jobs/current
    done
    sleep 5
done