#!/usr/bin/env bash
#
# HTTP integration tests for the plugin AJAX endpoints.
#
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE=(docker compose -f tests/docker-compose.stand.yml)
SITE="${MT_SITE:-http://127.0.0.1:8493}"
AJAX_URL="$SITE/wp-admin/admin-ajax.php"
SETTINGS_URL="$SITE/wp-admin/admin.php?page=mudrava-mt-admin-tweaks"
OPTION="mudrava_mt_admin-tweaks_settings"
JAR="$(mktemp)"
SUB_JAR="$(mktemp)"
pass=0
fail=0
MU_TARGET="/var/www/html/wp-content/mu-plugins/mudrava-mt-test.php"

cleanup() {
	rm -f "$JAR" "$SUB_JAR"
	"${COMPOSE[@]}" exec -T wpcli wp eval "delete_option('$OPTION'); delete_option('mudrava_mt_test_mail_mode'); delete_option('mudrava_mt_test_fail_save');" --allow-root >/dev/null 2>&1 || true
	"${COMPOSE[@]}" exec -T wpcli wp user delete ajax_subscriber --yes --allow-root >/dev/null 2>&1 || true
	"${COMPOSE[@]}" exec -T wpcli wp user delete ajax_logout_user --yes --allow-root >/dev/null 2>&1 || true
	"${COMPOSE[@]}" exec -T wp sh -c "rm -f '$MU_TARGET' /tmp/mudrava-mt-test-mail.log" >/dev/null 2>&1 || true
}
trap cleanup EXIT

"${COMPOSE[@]}" exec -T wp sh -c "mkdir -p /var/www/html/wp-content/mu-plugins && cp /var/www/html/wp-content/plugins/mudrava-admin-tweaks/tests/fixtures/mu-plugin.php '$MU_TARGET' && rm -f /tmp/mudrava-mt-test-mail.log"

wp() {
	"${COMPOSE[@]}" exec -T wpcli wp "$@" --allow-root
}

ok() {
	pass=$((pass + 1))
	echo "PASS $1"
}

bad() {
	fail=$((fail + 1))
	echo "FAIL $1"
}

login() {
	local jar="${1:-$JAR}"
	local user="${2:-admin}"
	local password="${3:-mt-stand-local}"
	curl -sS -c "$jar" -b "$jar" "$SITE/wp-login.php" >/dev/null
	curl -sS -c "$jar" -b "$jar" \
		-d "log=$user&pwd=$password&wp-submit=Log+In&redirect_to=$SITE/wp-admin/&testcookie=1" \
		"$SITE/wp-login.php" >/dev/null
}

check_ajax() {
	local name="$1"
	local expected_status="$2"
	local expected_success="$3"
	shift 3

	local response status body actual_success
	local jar="${TEST_JAR:-$JAR}"
	response="$(curl -sS --max-time 30 -w $'\n%{http_code}' -b "$jar" "$@" "$AJAX_URL")"
	status="${response##*$'\n'}"
	body="${response%$'\n'*}"
	actual_success="$(printf '%s' "$body" | jq -r 'if has("success") then .success else empty end' 2>/dev/null || true)"

	if [ "$status" = "$expected_status" ] && [ "$actual_success" = "$expected_success" ]; then
		ok "$name"
	else
		bad "$name (status=$status success=$actual_success body=$body)"
	fi
}

check_option() {
	local key="$1"
	local expected="$2"
	local options actual
	options="$(wp option get "$OPTION" --format=json)"
	actual="$(printf '%s' "$options" | jq -c ".$key")"
	if [ "$actual" = "$expected" ]; then
		ok "option $key is $expected"
	else
		bad "option $key expected $expected got $actual"
	fi
}

login
settings="$(curl -sS -b "$JAR" "$SETTINGS_URL")"
config="$(printf '%s' "$settings" | grep -o 'var mudravaAdminTweaksAdmin = {[^;]*' | head -1 || true)"
nonce="$(printf '%s' "$config" | sed -n 's/.*"nonce":"\([^"]*\)".*/\1/p')"
if [ -z "$nonce" ]; then
	echo "Could not obtain AJAX nonce" >&2
	exit 1
fi

check_ajax 'general save' 200 true \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=general' \
	-d 'change_admin_email_without_confirm=0' -d 'change_user_email_without_confirm=0' \
	-d 'allow_username_change=0' -d 'disable_fullscreen_editor=0' \
	-d 'redirect_after_login=' -d 'redirect_after_logout='
check_option 'change_admin_email_without_confirm' 'false'

check_ajax 'branding save' 200 true \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=branding' \
	-d 'footer_text=Stand footer' -d 'footer_logo_id=0' -d 'admin_bar_logo_id=0' \
	-d 'admin_bar_logo_url=' -d 'hide_wp_logo_admin_bar=1' -d 'visit_site_new_tab=1'
check_option 'footer_text' '"Stand footer"'
check_option 'visit_site_new_tab' 'true'

check_ajax 'columns save' 200 true \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=columns' \
	-d 'show_id_column=1' -d 'feat_post=1' -d 'show_modified_date_column=1'
check_option 'featured_image_post_types' '["post"]'

check_ajax 'media save' 200 true \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=media' \
	-d 'disable_big_image_scaling=1' -d 'disable_year_month_folders=1' \
	-d 'randomize_upload_filenames=1' -d 'rename_file_to_post_title=1' -d 'disable_avatars=1'
check_option 'randomize_upload_filenames' 'true'

check_ajax 'security save' 200 true \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=security' \
	-d 'hide_wp_version=1' -d 'disable_file_editing=1' -d 'disable_rest_users_endpoint=1' \
	-d 'remove_rest_api_link=1' -d 'remove_x_pingback_header=1' -d 'disable_search_frontend=1'
check_option 'disable_file_editing' 'true'

check_ajax 'notifications save' 200 true \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=notifications' \
	-d 'disable_site_health_emails=1' -d 'disable_update_emails=1' \
	-d 'disable_email_verification_screen=1' -d 'disable_new_user_admin_email=1' \
	-d 'disable_password_change_admin_email=1'
check_option 'disable_new_user_admin_email' 'true'

check_ajax 'cleanup save' 200 true \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=cleanup' \
	-d 'limit_post_revisions=2' -d 'trash_auto_delete_days=7' -d 'hide_admin_bar_frontend=all' \
	-d 'disable_rss_feeds=1' -d 'remove_category_prefix=1' -d 'remove_tag_prefix=1' -d 'remove_author_prefix=1'
check_option 'limit_post_revisions' '2'
check_option 'trash_auto_delete_days' '7'

check_ajax 'invalid tab' 400 false \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=unknown'
check_ajax 'array tab' 400 false \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab[]=general'
check_ajax 'array boolean' 400 false \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=general' \
	-d 'change_admin_email_without_confirm[]=1'
check_ajax 'invalid integer' 400 false \
	-d "action=mudrava_mt_admin_tweaks_save" -d "nonce=$nonce" -d 'tab=cleanup' \
	-d 'limit_post_revisions=abc' -d 'trash_auto_delete_days=30' -d 'hide_admin_bar_frontend=none'
check_ajax 'invalid nonce' 403 '' \
	-d "action=mudrava_mt_admin_tweaks_save" -d 'nonce=invalid' -d 'tab=general'
check_ajax 'invalid test email' 400 false \
	-d "action=mudrava_mt_admin_tweaks_send_test" -d "nonce=$nonce" -d 'test_email=not-an-email'
check_ajax 'test email delivery failure' 200 false \
	-d "action=mudrava_mt_admin_tweaks_send_test" -d "nonce=$nonce" -d 'test_email=admin@example.test'

wp user delete ajax_subscriber --yes --allow-root >/dev/null 2>&1 || true
wp user create ajax_subscriber ajax-subscriber@example.test --role=subscriber --user_pass=audit-pass-123 --porcelain >/dev/null
login "$SUB_JAR" ajax_subscriber audit-pass-123
sub_response="$(curl -sS --max-time 30 -b "$SUB_JAR" -d 'action=mudrava_mt_test_nonce' "$AJAX_URL")"
sub_nonce="$(printf '%s' "$sub_response" | jq -r '.data.nonce // empty' 2>/dev/null || true)"
if [ -n "$sub_nonce" ]; then
	ok 'subscriber received a valid test nonce'
else
	bad 'subscriber received a valid test nonce'
fi
TEST_JAR="$SUB_JAR"
check_ajax 'subscriber capability enforcement' 403 false \
	-d 'action=mudrava_mt_admin_tweaks_save' -d "nonce=$sub_nonce" -d 'tab=general'
unset TEST_JAR

wp option update mudrava_mt_test_mail_mode success >/dev/null
check_ajax 'test email success with mail spy' 200 true \
	-d 'action=mudrava_mt_admin_tweaks_send_test' -d "nonce=$nonce" -d 'test_email=admin@example.test'
wp option delete mudrava_mt_test_mail_mode >/dev/null
mail_log="$("${COMPOSE[@]}" exec -T wp cat /tmp/mudrava-mt-test-mail.log 2>/dev/null || true)"
if grep -q 'admin@example.test' <<< "$mail_log"; then
	ok 'mail spy captured the test recipient'
else
	bad 'mail spy captured the test recipient'
fi

wp option update mudrava_mt_test_mail_mode fail >/dev/null
check_ajax 'test email mocked failure' 200 false \
	-d 'action=mudrava_mt_admin_tweaks_send_test' -d "nonce=$nonce" -d 'test_email=admin@example.test'
wp option delete mudrava_mt_test_mail_mode >/dev/null

wp option update mudrava_mt_test_fail_save 1 >/dev/null
check_ajax 'failed settings persistence returns error' 500 false \
	-d 'action=mudrava_mt_admin_tweaks_save' -d "nonce=$nonce" -d 'tab=general' \
	-d 'change_admin_email_without_confirm=1' -d 'redirect_after_login=https://example.com/new'
wp option delete mudrava_mt_test_fail_save >/dev/null

wp user delete ajax_logout_user --yes --allow-root >/dev/null 2>&1 || true
wp user create ajax_logout_user ajax-logout@example.test --role=subscriber --user_pass=audit-pass-123 --porcelain >/dev/null
wp eval '$u = get_user_by("login", "ajax_logout_user"); WP_Session_Tokens::get_instance($u->ID)->create(time() + HOUR_IN_SECONDS);' --allow-root >/dev/null
check_ajax 'force logout endpoint success' 200 true \
	-d 'action=mudrava_mt_admin_tweaks_force_logout' -d "nonce=$nonce"
logout_sessions="$(wp eval '$u = get_user_by("login", "ajax_logout_user"); $s = get_user_meta($u->ID, "session_tokens", true); echo is_array($s) ? count($s) : 0;' --allow-root)"
if [ "$logout_sessions" = "0" ]; then
	ok 'force logout destroyed the other user session'
else
	bad "force logout destroyed the other user session (remaining=$logout_sessions)"
fi
wp user delete ajax_logout_user --yes --allow-root >/dev/null

echo "RESULT passes=$pass failures=$fail"
[ "$fail" -eq 0 ]
