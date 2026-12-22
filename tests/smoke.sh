#!/usr/bin/env bash
#
# Functional smoke for MUDRAVA Admin Tweaks against the WordPress that is
# actually installed in the stand. Checks are differential: the baseline is
# taken with the tweak off, then the tweak is switched on and the observable
# result is checked again.
#
#   bash tests/bootstrap-stand.sh
#   bash tests/smoke.sh
#
# Exit code 0 only when every check passed and the debug log stayed clean.
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE=(docker compose -f tests/docker-compose.stand.yml)
SITE="${MT_SITE:-http://127.0.0.1:8493}"
ADMIN_USER=admin
ADMIN_PASS=mt-stand-local
OPTION="mudrava_mt_admin-tweaks_settings"
SETTINGS_URL="$SITE/wp-admin/admin.php?page=mudrava-mt-admin-tweaks"
JAR="$(mktemp)"
trap 'rm -f "$JAR"' EXIT
pass=0
fail=0

wp() { "${COMPOSE[@]}" exec -T wpcli wp "$@" --allow-root; }
php_eval() { "${COMPOSE[@]}" exec -T wpcli wp eval "$1" --allow-root | tail -1; }

ok() { pass=$((pass + 1)); echo "PASS $1"; }
bad() { fail=$((fail + 1)); echo "FAIL $1"; }

# has / hasnt: $1 = name, $2 = haystack, $3 = fixed needle.
has() {
	if grep -qF -- "$3" <<< "$2"; then ok "$1"; else bad "$1"; fi
}
hasnt() {
	if grep -qF -- "$3" <<< "$2"; then bad "$1"; else ok "$1"; fi
}

# eq: $1 = name, $2 = expected, $3 = actual
eq() {
	if [ "$2" = "$3" ]; then ok "$1"; else bad "$1 (expected [$2], got [$3])"; fi
}

ne() {
	if [ "$2" != "$3" ]; then ok "$1"; else bad "$1 (value did not change: $3)"; fi
}

login() {
	curl -s -c "$JAR" -b "$JAR" \
		-d "log=$ADMIN_USER&pwd=$ADMIN_PASS&wp-submit=Log+In&redirect_to=$SITE/wp-admin/&testcookie=1" \
		"$SITE/wp-login.php" >/dev/null
}

as_admin() { curl -s -b "$JAR" -L "$1"; }
public_page() { curl -s -L "$1"; }
as_admin_status() { curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -L "$1"; }
as_admin_status_direct() { curl -s -o /dev/null -w '%{http_code}' -b "$JAR" "$1"; }
public_status() { curl -s -o /dev/null -w '%{http_code}' -L "$1"; }

# set_tweaks '<php array literal>'
set_tweaks() {
	"${COMPOSE[@]}" exec -T wpcli wp eval "
\$stored = get_option('$OPTION');
\$stored = is_array(\$stored) ? \$stored : array();
update_option('$OPTION', array_merge(\$stored, $1), true);
echo 'ok';
" --allow-root >/dev/null
}

reset_tweaks() {
	if ! wp plugin deactivate mudrava-admin-tweaks 2>&1 | tail -1; then
		bad "plugin deactivation during reset"
	fi
	"${COMPOSE[@]}" exec -T wpcli wp eval "delete_option('$OPTION'); echo 'ok';" --allow-root >/dev/null
	if ! wp plugin activate mudrava-admin-tweaks 2>&1 | tail -1; then
		bad "plugin activation during reset"
	fi
}

reset_tweaks
login
post_id="$(wp post list --post_type=post --number=1 --field=ID | sed -n '1,1p')"
if [ -z "$post_id" ]; then
	post_id="$(wp post create --post_title="Smoke probe post" --post_content="probe" --post_status=publish --porcelain)"
fi
post_url="$(php_eval "echo get_permalink($post_id);")"
if [ -z "$post_url" ]; then
	echo "failed to get permalink for post $post_id" >&2
	exit 1
fi

echo "== stand version"
wp_version="$(wp core version)"
tested_up_to="$(grep -m1 'Tested up to:' readme.txt | sed 's/.*Tested up to: *//')"
echo "   WordPress on stand: $wp_version, readme Tested up to: $tested_up_to"
expected_wp_version="${MT_EXPECT_WP_VERSION:-$tested_up_to}"
eq "readme Tested up to matches stand" "$expected_wp_version" "$wp_version"
if wp plugin is-active mudrava-admin-tweaks >/dev/null 2>&1; then ok "plugin is active"; else bad "plugin is active"; fi
option_keys="$(php_eval "\$o = get_option('$OPTION'); echo is_array(\$o) ? count(\$o) : 0;")"
if [ "${option_keys:-0}" -ge 20 ]; then ok "settings option created, keys: $option_keys"; else bad "settings option created, keys: ${option_keys:-0}"; fi

echo "== settings page"
settings_html="$(as_admin "$SETTINGS_URL")"
for _ in 1 2 3; do
	if grep -qF -- "Admin Tweaks" <<< "$settings_html"; then
		break
	fi
	sleep 2
	settings_html="$(as_admin "$SETTINGS_URL")"
done
eq "settings returned 200" "200" "$(as_admin_status "$SETTINGS_URL")"
has "settings contain module name" "$settings_html" "Admin Tweaks"
has "Cleanup tab is present" "$settings_html" "Cleanup"
has "AJAX config is localized" "$settings_html" "mudravaAdminTweaksAdmin"

admin_screens=(
	"index.php"
	"edit.php"
	"upload.php"
	"users.php"
	"edit-tags.php?taxonomy=category"
	"profile.php"
	"plugins.php"
	"themes.php"
	"options-general.php"
	"tools.php"
)
for screen in "${admin_screens[@]}"; do
	eq "admin screen $screen returns 200" "200" "$(as_admin_status_direct "$SITE/wp-admin/$screen")"
done

admin_assets=(
	"assets/css/admin.css"
	"assets/js/admin.js"
	"src/Modules/AdminTweaks/assets/admin-tweaks.css"
	"src/Modules/AdminTweaks/assets/admin-tweaks.js"
	"src/Modules/AdminTweaks/assets/admin-tweaks-columns.css"
	"src/Modules/AdminTweaks/assets/username-edit.js"
)
for asset in "${admin_assets[@]}"; do
	eq "asset $asset returns 200" "200" "$(curl -s -o /dev/null -w '%{http_code}' "$SITE/wp-content/plugins/mudrava-admin-tweaks/$asset")"
done

echo "== baseline WordPress behavior, tweaks disabled"
front_html="$(public_page "$SITE/")"
singular_html="$(public_page "$post_url")"
has "generator meta is visible" "$front_html" 'name="generator" content="WordPress'
eq "baseline REST users endpoint returns 200" "200" "$(public_status "$SITE/wp-json/wp/v2/users")"
has "baseline RSS feed works" "$(public_page "$SITE/feed/")" "<rss"
has "baseline search works" "$(public_page "$SITE/?s=stand")" "search-results"
has "baseline admin bar is visible to admin on site" "$(as_admin "$SITE/")" 'id="wpadminbar"'
has "baseline X-Pingback is in post headers" "$(curl -s -D - -o /dev/null "$post_url")" "X-Pingback:"
has "baseline REST link is in head" "$front_html" 'rel="https://api.w.org/"'
has "baseline REST link is in HTTP header" "$(curl -s -D - -o /dev/null "$SITE/")" 'rel="https://api.w.org/"'
eq "baseline WordPress trash cron is present" "1" "$(php_eval "echo has_action('wp_scheduled_delete', 'wp_scheduled_delete') ? 1 : 0;")"

echo "== security group"
set_tweaks "array('hide_wp_version' => true, 'remove_x_pingback_header' => true, 'disable_rest_users_endpoint' => true, 'disable_rss_feeds' => true, 'disable_search_frontend' => true, 'remove_rest_api_link' => true)"
front_html="$(public_page "$SITE/")"
hasnt "generator meta is hidden" "$front_html" 'name="generator" content="WordPress'
hasnt "X-Pingback header is removed" "$(curl -s -D - -o /dev/null "$post_url")" "X-Pingback:"
hasnt "REST link in head is removed" "$front_html" 'rel="https://api.w.org/"'
hasnt "REST link in HTTP header is removed" "$(curl -s -D - -o /dev/null "$SITE/")" 'rel="https://api.w.org/"'
eq "REST users endpoint is closed" "403" "$(curl -s -o /dev/null -w '%{http_code}' "$SITE/wp-json/wp/v2/users")"
eq "RSS redirect is reversible 302" "302 $SITE/" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$SITE/feed/")"
eq "search redirect is reversible 302" "302 $SITE/" "$(curl -s -o /dev/null -w '%{http_code} %{redirect_url}' "$SITE/?s=stand")"

echo "== admin bar on frontend"
set_tweaks "array('hide_admin_bar_frontend' => 'all')"
hasnt "admin bar is hidden for everyone" "$(as_admin "$SITE/")" 'id="wpadminbar"'
set_tweaks "array('hide_admin_bar_frontend' => 'non_admins')"
has "admin bar is visible to admin for non_admins" "$(as_admin "$SITE/")" 'id="wpadminbar"'
set_tweaks "array('hide_admin_bar_frontend' => 'none')"

echo "== branding group"
set_tweaks "array('footer_text' => 'MUDRAVA STAND FOOTER', 'visit_site_new_tab' => true)"
admin_index="$(as_admin "$SITE/wp-admin/index.php")"
has "custom admin footer" "$admin_index" "MUDRAVA STAND FOOTER"
has "Visit Site opens in a new tab" "$admin_index" 'target="_blank"'
set_tweaks "array('footer_text' => '', 'visit_site_new_tab' => false)"

echo "== columns group"
edit_html_off="$(as_admin "$SITE/wp-admin/edit.php")"
hasnt "ID column is absent without tweak" "$edit_html_off" 'column-mdkit_id'
set_tweaks "array('show_id_column' => true, 'show_modified_date_column' => true)"
edit_html="$(as_admin "$SITE/wp-admin/edit.php")"
has "ID column is in post list" "$edit_html" 'column-mdkit_id'
has "Modified column is in post list" "$edit_html" 'column-mdkit_modified'
set_tweaks "array('show_id_column' => false, 'show_modified_date_column' => false)"

echo "== cleanup group"
set_tweaks "array('limit_post_revisions' => 2, 'trash_auto_delete_days' => 7)"
rev_post="$(wp post create --post_title="Smoke revisions post" --post_content="v1" --post_status=publish --porcelain)"
wp post update "$rev_post" --post_content="v2" >/dev/null
wp post update "$rev_post" --post_content="v3" >/dev/null
wp post update "$rev_post" --post_content="v4" >/dev/null
revisions="$(wp post list --post_type=revision --post_parent="$rev_post" --format=count)"
if [ "${revisions:-99}" -le 2 ]; then ok "revision limit works, revisions: $revisions"; else bad "revision limit works, revisions: $revisions"; fi
eq "WordPress trash cron has been replaced" "0" "$(php_eval "echo has_action('wp_scheduled_delete', 'wp_scheduled_delete') ? 1 : 0;")"
old_trash="$(wp post create --post_title="Old trashed post" --post_content="x" --post_status=publish --porcelain)"
wp post delete "$old_trash" >/dev/null
wp post meta update "$old_trash" _wp_trash_meta_time "$(( $(date +%s) - 86400 * 20 ))" >/dev/null
wp cron event run wp_scheduled_delete >/dev/null
eq "post older than 7 days in trash was deleted by plugin" "false" "$(php_eval "var_export(get_post_status($old_trash));")"

echo "== notifications group"
set_tweaks "array('disable_email_verification_screen' => true, 'disable_password_change_admin_email' => true)"
eq "address check interval has been reset" "0" "$(php_eval "echo (int) apply_filters('admin_email_check_interval', 604800);")"
eq "password change email is disabled" "false" "$(php_eval "var_export(apply_filters('send_password_change_email', true));")"

echo "== media group"
set_tweaks "array('disable_year_month_folders' => true, 'disable_big_image_scaling' => true)"
eq "big image threshold is disabled" "false" "$(php_eval "var_export(apply_filters('big_image_size_threshold', 2560));")"
wp eval "if (function_exists('imagecreatetruecolor')) { imagepng(imagecreatetruecolor(24, 24), '/tmp/blob.png'); echo 'png'; } else { echo 'no gd'; }" --allow-root >/dev/null
wp media import /tmp/blob.png --title="Smoke blob" --porcelain >/dev/null
flat_path="$("${COMPOSE[@]}" exec -T wp bash -c "find /var/www/html/wp-content/uploads -name 'blob*.png' | head -1")"
if [ -n "$flat_path" ] && ! grep -qE '/uploads/[0-9]{4}/[0-9]{2}/' <<< "$flat_path"; then
	ok "upload was saved without year and month folders: $flat_path"
else
	bad "upload was saved without year and month folders: $flat_path"
fi

echo "== prefixes and capabilities"
if [ "$(wp term list category --slug=stand-category --format=count)" != "1" ]; then
	wp term create category "Stand category" --slug=stand-category >/dev/null
fi
set_tweaks "array('remove_category_prefix' => true, 'disable_file_editing' => true)"
category_url="$(php_eval "echo get_term_link(get_term_by('slug', 'stand-category', 'category'));")"
category_html="$(public_page "$category_url")"
hasnt "category prefix removed from archive title" "$category_html" "Category:"
has "category title preserved" "$category_html" "Stand category"
caps="$(php_eval "\$caps = apply_filters('user_has_cap', array('edit_themes' => true, 'edit_plugins' => true, 'edit_files' => true, 'manage_options' => true), array('edit_themes'), array(), 1); echo isset(\$caps['edit_themes']) ? 'kept' : 'dropped';")"
eq "primitive edit capabilities have been removed" "dropped" "$caps"

echo "== reset to defaults and verify restore"
reset_tweaks
echo "   hide_wp_version after reset: $(php_eval "\$o = get_option('$OPTION'); var_export((bool)(\$o['hide_wp_version'] ?? null));")"
echo "   has_action wp_head wp_generator: $(php_eval "echo has_action('wp_head', 'wp_generator') ? 1 : 0;")"
has "category prefix restored after reset" "$(public_page "$category_url")" "Category:"
front_html="$(public_page "$SITE/")"
has "generator meta has returned after reset" "$front_html" 'name="generator" content="WordPress'
eq "REST users endpoint returns 200 again after reset" "200" "$(public_status "$SITE/wp-json/wp/v2/users")"

echo "== debug log cleanliness"
noises="$("${COMPOSE[@]}" logs --since 30m wp 2>&1 | grep -E 'PHP Notice|PHP Warning|PHP Fatal|Deprecated:' | sed -n '1,20p' || true)"
if [ -z "$noises" ]; then
	ok "no notice, warning, fatal or deprecated entries in log"
else
	bad "problems found in log"
	printf '%s\n' "$noises" | sed 's/^/    /'
fi

echo
echo "result: PASS=$pass FAIL=$fail"
[ "$fail" -eq 0 ]
