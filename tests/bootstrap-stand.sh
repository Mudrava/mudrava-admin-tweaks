#!/usr/bin/env bash
#
# Bring up the local stand for MUDRAVA Admin Tweaks and install WordPress
# with the plugin active. Idempotent: safe to re-run.
#
#   docker compose -f tests/docker-compose.stand.yml up -d
#   bash tests/bootstrap-stand.sh
#   bash tests/smoke.sh
#
# Site: http://127.0.0.1:8493  admin / mt-stand-local
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE=(docker compose -f tests/docker-compose.stand.yml)

if [ "${MT_CLEAN:-0}" = "1" ]; then
	"${COMPOSE[@]}" down -v
fi

SITE="${MT_SITE:-http://127.0.0.1:8493}"
ADMIN_USER=admin
ADMIN_PASS=mt-stand-local
ADMIN_EMAIL=admin@example.test

wp() { "${COMPOSE[@]}" exec -T wpcli wp "$@" --allow-root; }

echo "==> containers"
"${COMPOSE[@]}" up -d

echo "==> waiting for HTTP"
ready=0
for _ in $(seq 1 60); do
	if curl -fsS -o /dev/null "$SITE/wp-login.php"; then
		ready=1
		break
	fi
	sleep 2
done
if [ "$ready" -ne 1 ]; then
	echo "timeout waiting for $SITE" >&2
	exit 1
fi

echo "==> WordPress core"
if ! wp core is-installed >/dev/null 2>&1; then
	wp core install \
		--url="$SITE" --title="Mudrava Stand" \
		--admin_user="$ADMIN_USER" --admin_password="$ADMIN_PASS" \
		--admin_email="$ADMIN_EMAIL" --skip-email
fi

echo "==> permalinks plus .htaccess"
wp rewrite structure '/%postname%/'
wp rewrite flush
"${COMPOSE[@]}" exec -T wp sh -c 'cat > /var/www/html/.htaccess' <<'HT'
# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
HT
"${COMPOSE[@]}" exec -T wp chown www-data:www-data /var/www/html/.htaccess

echo "==> plugin"
wp plugin activate mudrava-admin-tweaks
wp plugin list --fields=name,status,version

echo "==> demo content"
if [ "$(wp post list --post_type=post --format=count)" -lt 3 ]; then
	wp post create --post_title="Stand post one" --post_content="first version" --post_status=publish --porcelain >/dev/null
	wp post create --post_title="Stand post two" --post_content="first version" --post_status=publish --porcelain >/dev/null
	wp post create --post_title="Stand post three" --post_content="first version" --post_status=publish --porcelain >/dev/null
	wp term create category "Stand category" >/dev/null || true
fi

echo "==> smoke"
echo "site $(curl -s -o /dev/null -w '%{http_code}' "$SITE/")"
echo "rest $(curl -s -o /dev/null -w '%{http_code}' "$SITE/wp-json/")"
echo "feed $(curl -s -o /dev/null -w '%{http_code}' "$SITE/feed/")"
echo "users endpoint $(curl -s -o /dev/null -w '%{http_code}' "$SITE/wp-json/wp/v2/users")"
echo "Admin: $SITE/wp-admin  $ADMIN_USER / $ADMIN_PASS"
