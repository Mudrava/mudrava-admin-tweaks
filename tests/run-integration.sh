#!/usr/bin/env bash
#
# Run isolated integration cases against the Docker stand.
#
set -euo pipefail
cd "$(dirname "$0")/.."

COMPOSE=(docker compose -f tests/docker-compose.stand.yml)
OPTION="mudrava_mt_admin-tweaks_settings"
RUNNER="/var/www/html/wp-content/plugins/mudrava-admin-tweaks/tests/integration/run.php"
total_failures=0

cleanup() {
	"${COMPOSE[@]}" exec -T wpcli wp eval "delete_option('$OPTION');" --allow-root >/dev/null 2>&1 || true
}
trap cleanup EXIT

run_case() {
	local case_name="$1"
	local options='{}'
	if [ "$#" -ge 2 ]; then
		options="$2"
	fi

	if ! "${COMPOSE[@]}" exec -T -e MT_OPTIONS="$options" wpcli wp eval '
		$options = json_decode(getenv("MT_OPTIONS") ?: "{}", true);
		update_option("mudrava_mt_admin-tweaks_settings", is_array($options) ? $options : array());
	' --allow-root >/dev/null; then
		total_failures=$((total_failures + 1))
		echo "FAIL could not prepare $case_name"
		return
	fi

	echo "CASE $case_name"
	if ! "${COMPOSE[@]}" exec -T -e MT_CASE="$case_name" wpcli wp eval "require '$RUNNER';" --allow-root; then
		total_failures=$((total_failures + 1))
	fi
}

run_case core
run_case settings '{"featured_image_post_types":["post","invalid","post","audit_private"],"footer_text":["bad"],"limit_post_revisions":"bad","trash_auto_delete_days":999,"hide_admin_bar_frontend":"invalid","future_key":"keep"}'
run_case filenames '{"randomize_upload_filenames":true}'
run_case filename_post '{"rename_file_to_post_title":true}'
run_case hooks '{"hide_wp_version":true,"disable_file_editing":true,"remove_rest_api_link":true,"remove_x_pingback_header":true,"disable_rest_users_endpoint":true,"disable_new_user_admin_email":true,"show_id_column":true,"show_modified_date_column":true,"featured_image_post_types":["post"],"visit_site_new_tab":true,"hide_wp_logo_admin_bar":true,"redirect_after_login":"https://example.com/after-login","redirect_after_logout":"https://example.com/after-logout"}'
run_case branding '{"footer_logo_id":999999,"admin_bar_logo_id":999999,"hide_wp_logo_admin_bar":true}'
run_case trash '{"trash_auto_delete_days":7}'
run_case sessions
run_case username '{"allow_username_change":true}'
run_case email_admin '{"change_admin_email_without_confirm":true}'
run_case email_user_on '{"change_user_email_without_confirm":true}'
run_case email_user_off
run_case uninstall '{"hide_wp_version":true}'

echo "RESULT cases_failed=$total_failures"
[ "$total_failures" -eq 0 ]
