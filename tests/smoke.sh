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
pass=0
fail=0

wp() { "${COMPOSE[@]}" exec -T wpcli wp "$@" --allow-root; }
php_eval() { "${COMPOSE[@]}" exec -T wpcli wp eval "$1" --allow-root 2>/dev/null | tail -1; }

ok() { pass=$((pass + 1)); echo "PASS $1"; }
bad() { fail=$((fail + 1)); echo "FAIL $1"; }

# has / hasnt: $1 = name, $2 = haystack, $3 = fixed needle.
# Herestring вместо pipe: grep -q выходит раньше, чем printf допишет поток,
# а pipefail превращает SIGPIPE в неверный FAIL.
has() {
	if grep -qF -- "$3" <<< "$2"; then ok "$1"; else bad "$1"; fi
}
hasnt() {
	if grep -qF -- "$3" <<< "$2"; then bad "$1"; else ok "$1"; fi
}

# eq: $1 = name, $2 = expected, $3 = actual
eq() {
	if [ "$2" = "$3" ]; then ok "$1"; else bad "$1 (ожидалось [$2], получено [$3])"; fi
}

# ne: $1 = name, $2 = прежнее значение, $3 = текущее
ne() {
	if [ "$2" != "$3" ]; then ok "$1"; else bad "$1 (значение не изменилось: $3)"; fi
}

login() {
	curl -s -c "$JAR" -b "$JAR" \
		-d "log=$ADMIN_USER&pwd=$ADMIN_PASS&wp-submit=Log+In&redirect_to=$SITE/wp-admin/&testcookie=1" \
		"$SITE/wp-login.php" >/dev/null
}

# as_admin / public_page: HTML с cookie админа или без него
as_admin() { curl -s -b "$JAR" -L "$1"; }
public_page() { curl -s -L "$1"; }
as_admin_status() { curl -s -o /dev/null -w '%{http_code}' -b "$JAR" -L "$1"; }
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

# Сброс к дефолтам плагина: опция пересоздаётся при активации.
reset_tweaks() {
	if ! wp plugin deactivate mudrava-admin-tweaks 2>&1 | tail -1; then
		bad "деактивация плагина при сбросе"
	fi
	"${COMPOSE[@]}" exec -T wpcli wp eval "delete_option('$OPTION'); echo 'ok';" --allow-root >/dev/null
	if ! wp plugin activate mudrava-admin-tweaks 2>&1 | tail -1; then
		bad "активация плагина при сбросе"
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
	echo "не удалось получить permalink записи $post_id" >&2
	exit 1
fi

echo "== версия стенда"
wp_version="$(wp core version)"
tested_up_to="$(grep -m1 'Tested up to:' readme.txt | sed 's/.*Tested up to: *//')"
echo "   WordPress на стенде: $wp_version, readme Tested up to: $tested_up_to"
eq "readme Tested up to совпадает со стендом" "$tested_up_to" "$wp_version"
if wp plugin is-active mudrava-admin-tweaks >/dev/null 2>&1; then ok "плагин активен"; else bad "плагин активен"; fi
option_keys="$(php_eval "\$o = get_option('$OPTION'); echo is_array(\$o) ? count(\$o) : 0;")"
if [ "${option_keys:-0}" -ge 20 ]; then ok "опция настроек создана, ключей: $option_keys"; else bad "опция настроек создана, ключей: ${option_keys:-0}"; fi

echo "== страница настроек"
# Свежеактивированный плагин иногда отдаёт страницу без тела на первом запросе,
# поэтому страницу перечитываем, пока в ней не появится заголовок модуля.
settings_html="$(as_admin "$SETTINGS_URL")"
for _ in 1 2 3; do
	if grep -qF -- "Admin Tweaks" <<< "$settings_html"; then
		break
	fi
	sleep 2
	settings_html="$(as_admin "$SETTINGS_URL")"
done
eq "настройки отдали 200" "200" "$(as_admin_status "$SETTINGS_URL")"
has "настройки содержат имя модуля" "$settings_html" "Admin Tweaks"
has "вкладка Cleanup на месте" "$settings_html" "Cleanup"
has "AJAX конфиг локализован" "$settings_html" "mudravaAdminTweaksAdmin"

echo "== базовое поведение WordPress, твики выключены"
front_html="$(public_page "$SITE/")"
singular_html="$(public_page "$post_url")"
has "generator мета видна" "$front_html" 'name="generator" content="WordPress'
eq "REST users endpoint базово 200" "200" "$(public_status "$SITE/wp-json/wp/v2/users")"
has "RSS лента базово работает" "$(public_page "$SITE/feed/")" "<rss"
has "поиск базово работает" "$(public_page "$SITE/?s=stand")" "search-results"
has "админ бар базово виден админу на сайте" "$(as_admin "$SITE/")" 'id="wpadminbar"'
has "X-Pingback базово в заголовках записи" "$(curl -s -D - -o /dev/null "$post_url")" "X-Pingback:"
has "REST link базово в head" "$front_html" 'rel="https://api.w.org/"'
eq "базово cron WordPress для корзины на месте" "1" "$(php_eval "echo has_action('wp_scheduled_delete', 'wp_scheduled_delete') ? 1 : 0;")"

echo "== security группа"
set_tweaks "array('hide_wp_version' => true, 'remove_x_pingback_header' => true, 'disable_rest_users_endpoint' => true, 'disable_rss_feeds' => true, 'disable_search_frontend' => true, 'remove_rest_api_link' => true)"
front_html="$(public_page "$SITE/")"
hasnt "generator мета скрыта" "$front_html" 'name="generator" content="WordPress'
hasnt "X-Pingback заголовок убран" "$(curl -s -D - -o /dev/null "$post_url")" "X-Pingback:"
hasnt "REST link в head убран" "$front_html" 'rel="https://api.w.org/"'
ne "REST users endpoint закрыт" "200" "$(public_status "$SITE/wp-json/wp/v2/users")"
hasnt "RSS лента отключена" "$(public_page "$SITE/feed/")" "<rss"
hasnt "фронтальный поиск отключён" "$(public_page "$SITE/?s=stand")" "search-results"

echo "== admin bar на фронте"
set_tweaks "array('hide_admin_bar_frontend' => 'all')"
hasnt "админ бар скрыт для всех" "$(as_admin "$SITE/")" 'id="wpadminbar"'
set_tweaks "array('hide_admin_bar_frontend' => 'non_admins')"
has "админ бар виден админу при non_admins" "$(as_admin "$SITE/")" 'id="wpadminbar"'
set_tweaks "array('hide_admin_bar_frontend' => 'none')"

echo "== branding группа"
set_tweaks "array('footer_text' => 'MUDRAVA STAND FOOTER', 'visit_site_new_tab' => true)"
admin_index="$(as_admin "$SITE/wp-admin/index.php")"
has "кастомный футер админки" "$admin_index" "MUDRAVA STAND FOOTER"
has "Visit Site открывается в новой вкладке" "$admin_index" 'target="_blank"'
set_tweaks "array('footer_text' => '', 'visit_site_new_tab' => false)"

echo "== columns группа"
edit_html_off="$(as_admin "$SITE/wp-admin/edit.php")"
hasnt "без твика колонки ID нет" "$edit_html_off" 'column-mdkit_id'
set_tweaks "array('show_id_column' => true, 'show_modified_date_column' => true)"
edit_html="$(as_admin "$SITE/wp-admin/edit.php")"
has "колонка ID в списке записей" "$edit_html" 'column-mdkit_id'
has "колонка Modified в списке записей" "$edit_html" 'column-mdkit_modified'
set_tweaks "array('show_id_column' => false, 'show_modified_date_column' => false)"

echo "== cleanup группа"
set_tweaks "array('limit_post_revisions' => 2, 'trash_auto_delete_days' => 7)"
rev_post="$(wp post create --post_title="Smoke revisions post" --post_content="v1" --post_status=publish --porcelain)"
wp post update "$rev_post" --post_content="v2" >/dev/null
wp post update "$rev_post" --post_content="v3" >/dev/null
wp post update "$rev_post" --post_content="v4" >/dev/null
revisions="$(wp post list --post_type=revision --post_parent="$rev_post" --format=count)"
if [ "${revisions:-99}" -le 2 ]; then ok "лимит ревизий работает, ревизий: $revisions"; else bad "лимит ревизий работает, ревизий: $revisions"; fi
eq "cron WordPress для корзины заменён" "0" "$(php_eval "echo has_action('wp_scheduled_delete', 'wp_scheduled_delete') ? 1 : 0;")"
old_trash="$(wp post create --post_title="Old trashed post" --post_content="x" --post_status=publish --porcelain)"
wp post delete "$old_trash" >/dev/null
wp post meta update "$old_trash" _wp_trash_meta_time "$(( $(date +%s) - 86400 * 20 ))" >/dev/null
wp cron event run wp_scheduled_delete >/dev/null
eq "запись из корзины старше 7 дней удалена плагином" "false" "$(php_eval "var_export(get_post_status($old_trash));")"

echo "== notifications группа"
set_tweaks "array('disable_email_verification_screen' => true, 'disable_password_change_admin_email' => true)"
eq "интервал проверки адреса обнулён" "0" "$(php_eval "echo (int) apply_filters('admin_email_check_interval', 604800);")"
eq "письмо о смене пароля отключено" "false" "$(php_eval "var_export(apply_filters('send_password_change_email', true));")"

echo "== media группа"
set_tweaks "array('disable_year_month_folders' => true, 'disable_big_image_scaling' => true)"
eq "big image threshold отключён" "false" "$(php_eval "var_export(apply_filters('big_image_size_threshold', 2560));")"
wp eval "if (function_exists('imagecreatetruecolor')) { imagepng(imagecreatetruecolor(24, 24), '/tmp/blob.png'); echo 'png'; } else { echo 'no gd'; }" --allow-root >/dev/null
wp media import /tmp/blob.png --title="Smoke blob" --porcelain >/dev/null
flat_path="$("${COMPOSE[@]}" exec -T wp bash -c "find /var/www/html/wp-content/uploads -name 'blob*.png' | head -1")"
if [ -n "$flat_path" ] && ! grep -qE '/uploads/[0-9]{4}/[0-9]{2}/' <<< "$flat_path"; then
	ok "загрузка легла без папок год и месяц: $flat_path"
else
	bad "загрузка легла без папок год и месяц: $flat_path"
fi

echo "== prefixes и capabilities"
set_tweaks "array('remove_category_prefix' => true, 'disable_file_editing' => true)"
eq "category_base пустой" "" "$(wp option get category_base)"
caps="$(php_eval "\$caps = apply_filters('user_has_cap', array('edit_themes' => true, 'edit_plugins' => true, 'edit_files' => true, 'manage_options' => true), array('edit_themes'), array(), 1); echo isset(\$caps['edit_themes']) ? 'kept' : 'dropped';")"
eq "примитивные caps на редактирование сняты" "dropped" "$caps"

echo "== сброс к дефолтам и проверка возврата"
reset_tweaks
echo "   hide_wp_version после сброса: $(php_eval "\$o = get_option('$OPTION'); var_export((bool)(\$o['hide_wp_version'] ?? null));")"
echo "   has_action wp_head wp_generator: $(php_eval "echo has_action('wp_head', 'wp_generator') ? 1 : 0;")"
echo "   категория base: $(wp option get category_base)"
front_html="$(public_page "$SITE/")"
has "после сброса generator мета вернулась" "$front_html" 'name="generator" content="WordPress'
eq "после сброса REST users endpoint снова 200" "200" "$(public_status "$SITE/wp-json/wp/v2/users")"

echo "== чистота debug лога"
noises="$("${COMPOSE[@]}" logs --since 30m wp 2>&1 | grep -E 'PHP Notice|PHP Warning|PHP Fatal|Deprecated:' | sed -n '1,20p' || true)"
if [ -z "$noises" ]; then
	ok "в логе нет notice, warning, fatal и deprecated"
else
	bad "в логе найдены проблемы"
	printf '%s\n' "$noises" | sed 's/^/    /'
fi

echo
echo "итог: PASS=$pass FAIL=$fail"
[ "$fail" -eq 0 ]
