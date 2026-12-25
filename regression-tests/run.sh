#!/usr/bin/env bash
set -euo pipefail

suite="$(cd -- "$(dirname -- "$0")" && pwd -P)"
repo="$(dirname -- "$suite")"
vendor="$repo/vendor"
[[ -z "$(printenv YAA_TEST_VENDOR)" ]] || vendor="$YAA_TEST_VENDOR"
php_bin=php
[[ -z "$(printenv PHP_BIN)" ]] || php_bin="$PHP_BIN"

if [[ ! -f "$vendor/autoload.php" || ! -f "$vendor/bin/phpunit" ]]; then
    echo "Set YAA_TEST_VENDOR to the vendor directory of a Laravel 12 install with laravel/ui, intervention/image and PHPUnit." >&2
    exit 1
fi
vendor="$(cd -- "$vendor" && pwd -P)"
"$php_bin" -r 'foreach (["pdo_mysql", "gd", "mbstring"] as $ext) { if (!extension_loaded($ext)) { fwrite(STDERR, "Missing PHP extension: $ext\n"); exit(1); } }'

scratch="$(mktemp -d /tmp/yaa-regression.XXXXXXXX)"
container=""
cleanup() {
    if [[ -n "$container" ]]; then
        docker rm -f "$container" >/dev/null 2>&1 || echo "Check cleanup of test container $container" >&2
    fi
    if [[ "$scratch" =~ ^/tmp/yaa-regression\.[a-zA-Z0-9]{8}$ && -d "$scratch" && ! -L "$scratch" ]]; then
        rm -r -- "$scratch"
    fi
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

mkdir -p "$scratch/bootstrap/cache" "$scratch/storage/framework/views" "$scratch/profile-photos"
ln -s "$repo/resources" "$scratch/resources"
export YAA_TEST_ROOT="$scratch" YAA_TEST_VENDOR="$vendor"
export YAA_TEST_PASSWORD
YAA_TEST_PASSWORD="$("$php_bin" -r 'echo bin2hex(random_bytes(24));')"
export MARIADB_PASSWORD="$YAA_TEST_PASSWORD" MARIADB_ROOT_PASSWORD
MARIADB_ROOT_PASSWORD="$("$php_bin" -r 'echo bin2hex(random_bytes(24));')"

container="$(docker run --detach --rm --publish 127.0.0.1::3306 \
    --env MARIADB_DATABASE=tinderdome --env MARIADB_USER=yaa_regression \
    --env MARIADB_PASSWORD --env MARIADB_ROOT_PASSWORD \
    --tmpfs /var/lib/mysql mariadb:11.4)"
for ((i=0; i<45; i++)); do
    if docker exec "$container" healthcheck.sh --connect --innodb_initialized >/dev/null 2>&1; then
        break
    fi
    if (( i == 44 )); then
        echo "Disposable MariaDB failed to start." >&2
        exit 1
    fi
    sleep 1
done

for table in users event attending choose comments event_profiles; do
    docker exec -i "$container" sh -c \
        'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -u root tinderdome' \
        < "$repo/sql/create_$table.sql"
done

export YAA_TEST_PORT
YAA_TEST_PORT="$(docker port "$container" 3306/tcp | awk -F: 'NR == 1 {print $NF}')"
docker exec -i "$container" sh -c \
    'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -u root tinderdome' <<SQL
CREATE TABLE regression_guard (token VARCHAR(48) NOT NULL);
INSERT INTO regression_guard VALUES ('$YAA_TEST_PASSWORD');
SQL
unset MARIADB_PASSWORD MARIADB_ROOT_PASSWORD

first_arg=""
if (( $# > 0 )); then first_arg="$1"; fi
if [[ "$first_arg" == --known-bugs ]]; then
    shift
    "$php_bin" "$vendor/bin/phpunit" --configuration "$suite/phpunit.xml" --group known-bug "$@"
else
    "$php_bin" "$vendor/bin/phpunit" --configuration "$suite/phpunit.xml" --exclude-group known-bug "$@"
fi
