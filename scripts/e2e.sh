#!/bin/bash
# The plugin in real Matomo, each release beside the others: installed by its own installer, visits tracked through its
# own endpoint, and what a user sees read through its own API, first by the API and then from MMDB files.
#   bash scripts/e2e.sh [<matomo image>...]
# With KEEP=1 everything stays up and the addresses are printed, to look at the reports.
set -euo pipefail

node="${NODE_IMAGE:-node:24-slim}"
images=("$@")
[ "${#images[@]}" -gt 0 ] || images=(matomo:6.0.1-apache matomo:5.14.3-apache)

here="$(cd "$(dirname "$0")/.." && pwd)"
network="internetdata-matomo-$$"
work="$(mktemp -d)"
[ "${KEEP:-}" = 1 ] ||
    trap 'docker ps -aq --filter "network=$network" | xargs -r docker rm -fv > /dev/null; docker network rm "$network" > /dev/null; rm -rf "$work"' EXIT
docker network create "$network" > /dev/null
mkdir "$work/InternetData"
tar -C "$here" --exclude=./.git --exclude=./.github --exclude=./scripts --exclude=./testdata -cf - . |
    tar -C "$work/InternetData" -xf -
docker run --rm --detach --network "$network" --network-alias stand-in -v "$here/scripts/stand-in.mjs:/stand-in.mjs:ro" \
    "$node" node /stand-in.mjs > /dev/null
docker run --rm --detach --name "$network-db" --network "$network" --network-alias db -e MARIADB_ROOT_PASSWORD=root \
    --tmpfs /var/lib/mysql mariadb:11.4.14 --max-allowed-packet=64M > /dev/null
for _ in $(seq 60) ; do
    docker exec "$network-db" mariadb -uroot -proot -e 'select 1' > /dev/null 2>&1 && break
    sleep 1
done

run() {
    local image="$1" host="$2" name="$network-$2"
    docker run --rm --detach --name "$name" --network "$network" --network-alias "$host" \
        -v "$here/testdata:/databases:ro" "$image" > /dev/null
    docker run --rm --network "$network" -v "$here/scripts:/scripts:ro" "$node" node /scripts/install.mjs "http://$host" db || return 1
    console() {
        docker exec -u www-data "$name" php /var/www/html/console "$@" 2>&1
    }
    # Put in place as a user would, once Matomo's files are there.
    docker cp -q "$work/InternetData" "$name:/var/www/html/plugins/InternetData"
    docker exec "$name" chown -R www-data:www-data /var/www/html/plugins/InternetData
    console plugin:activate InternetData | grep -v '^$' || return 1
    # What Matomo asks for next, in its pages too: the visits table gets the plugin's column.
    console core:update --yes | grep 'ALTER TABLE' || return 1
    # The stand-in for the API, which no setting of a user's changes, and a host that isn't in Matomo's trusted ones.
    console config:set "InternetData.apiUrl=\"http://stand-in:9001/$host\"" 'General.enable_trusted_host_check=0' > /dev/null
    docker run --rm --network "$network" -v "$here/scripts:/scripts:ro" "$node" node /scripts/visit.mjs "http://$host" api || return 1
    # Past visits keep the country they have when a lookup fails.
    console usercountry:attribute "$(date -u +%F),$(date -u -d tomorrow +%F)" > "$work/$host.attributed" &&
        { echo 'a failed lookup was written over a visit'; return 1; }
    grep 'The lookup failed: slow down' "$work/$host.attributed" || { cat "$work/$host.attributed"; return 1; }
    # Answers go once they expire.
    sql() {
        docker exec "$network-db" mariadb -uroot -proot -N "matomo_$host" -e "$1"
    }
    [ "$(sql 'select count(*) from internetdata_answer')" -ge 10 ] || return 1
    sql 'update internetdata_answer set expires = 1 order by idanswer limit 5'
    console core:run-scheduled-tasks 'Piwik\Plugins\InternetData\Tasks.purgeAnswers' > /dev/null || return 1
    [ "$(sql 'select count(*) from internetdata_answer where expires = 1')" = 0 ] || return 1
    docker run --rm --network "$network" -v "$here/scripts:/scripts:ro" "$node" node /scripts/visit.mjs "http://$host" databases || return 1
    # Taken out, the plugin leaves no table behind.
    [ "${KEEP:-}" != 1 ] || return 0
    console plugin:deactivate InternetData > /dev/null && console plugin:uninstall InternetData > /dev/null || return 1
    [ -z "$(sql "show tables like 'internetdata%'")" ] || return 1
}

runs=()
for image in "${images[@]}" ; do
    host="m$(sed 's#.*:##; s#[^0-9]##g' <<< "$image")"
    run "$image" "$host" > "$work/$host.log" 2>&1 &
    runs+=("$host:$!")
    [ "${KEEP:-}" != 1 ] || echo "up: http://$host on docker network $network"
done
failed=0
for i in "${!images[@]}" ; do
    host="${runs[$i]%%:*}"
    if wait "${runs[$i]#*:}"; then
        echo "ok: ${images[$i]} locates visitors and tells how they came, by the API and from MMDB files"
        continue
    fi
    failed=1
    { echo "${images[$i]}:"; cat "$work/$host.log"; docker logs "$network-$host" 2>&1 | grep -v ' 200 \| 302 ' | tail -10
        docker exec "$network-db" mariadb -uroot -proot "matomo_$host" \
            -e "select setting_name, setting_value from plugin_setting where plugin_name = 'InternetData'"
        docker exec "$network-$host" sh -c 'ls -lt /databases tmp/cache/tracker 2>&1; date'; } >&2
done
exit "$failed"
