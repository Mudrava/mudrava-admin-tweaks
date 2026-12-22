<?php
/**
 * WordPress hook integration cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-admin/includes/admin.php';
require_once ABSPATH . 'wp-includes/class-wp-admin-bar.php';

do_action( 'admin_init' );

add_filter( 'update_footer', static function () {
	return 'CUSTOM_FOOTER';
}, 20 );
mudrava_mt_test_same( false, has_filter( 'update_footer', 'core_update_footer' ), 'core version footer callback is removed' );
mudrava_mt_test_same( 'CUSTOM_FOOTER', apply_filters( 'update_footer', '' ), 'other footer callbacks are preserved' );

mudrava_mt_test_assert( ! has_action( 'wp_head', 'rest_output_link_wp_head' ), 'REST head link action is removed' );
mudrava_mt_test_assert( ! has_action( 'template_redirect', 'rest_output_link_header' ), 'REST header action is removed' );

wp_set_current_user( 0 );
$request = new WP_REST_Request( 'GET', '/wp/v2/users' );
$result = apply_filters( 'rest_pre_dispatch', null, new WP_REST_Server(), $request );
mudrava_mt_test_assert( $result instanceof WP_Error, 'logged out users endpoint is blocked' );
if ( $result instanceof WP_Error ) {
	mudrava_mt_test_same( 403, $result->get_error_data()['status'] ?? null, 'REST guard returns 403' );
}
wp_set_current_user( 1 );
$result = apply_filters( 'rest_pre_dispatch', null, new WP_REST_Server(), $request );
mudrava_mt_test_same( null, $result, 'logged in REST request passes the guard' );
wp_set_current_user( 0 );
$otherRequest = new WP_REST_Request( 'GET', '/wp/v2/users-extra' );
$result = apply_filters( 'rest_pre_dispatch', null, new WP_REST_Server(), $otherRequest );
mudrava_mt_test_same( null, $result, 'REST guard does not block unrelated routes' );

$headers = apply_filters( 'wp_headers', [ 'X-Pingback' => 'ping', 'X-Other' => 'keep' ] );
mudrava_mt_test_assert( ! isset( $headers['X-Pingback'] ), 'X-Pingback header is removed' );
mudrava_mt_test_same( 'keep', $headers['X-Other'] ?? null, 'unrelated headers are preserved' );
mudrava_mt_test_same( false, apply_filters( 'wp_send_new_user_notification_to_admin', true ), 'new user admin notification is disabled through core filter' );
$caps = apply_filters( 'user_has_cap', [ 'edit_themes' => true, 'edit_plugins' => true, 'edit_files' => true, 'manage_options' => true ], [ 'edit_themes' ], [], 1 );
mudrava_mt_test_assert( ! isset( $caps['edit_themes'], $caps['edit_plugins'], $caps['edit_files'] ), 'file editor primitive capabilities are removed' );
mudrava_mt_test_assert( ! empty( $caps['manage_options'] ), 'unrelated capabilities are preserved' );

$postColumns = apply_filters( 'manage_post_posts_columns', [ 'title' => 'Title' ] );
mudrava_mt_test_assert( isset( $postColumns['mdkit_id'], $postColumns['mdkit_modified'], $postColumns['mdkit_thumb'] ), 'post list has ID, modified and thumbnail columns' );
$uploadColumns = apply_filters( 'manage_upload_columns', [] );
mudrava_mt_test_assert( isset( $uploadColumns['mdkit_id'], $uploadColumns['mdkit_modified'] ), 'media list has ID and modified columns' );
$userColumns = apply_filters( 'manage_users_columns', [] );
mudrava_mt_test_assert( isset( $userColumns['mdkit_id'] ), 'users list has ID column' );
$termColumns = apply_filters( 'manage_edit-category_columns', [] );
mudrava_mt_test_assert( isset( $termColumns['mdkit_id'] ), 'taxonomy list has ID column' );
$sortable = apply_filters( 'manage_edit-post_sortable_columns', [] );
mudrava_mt_test_assert( isset( $sortable['mdkit_id'], $sortable['mdkit_modified'] ), 'post ID and modified columns are sortable' );

ob_start();
do_action( 'manage_post_posts_custom_column', 'mdkit_id', 123 );
$columnOutput = ob_get_clean();
mudrava_mt_test_same( '123', $columnOutput, 'custom ID column renders the post id' );

$bar = new WP_Admin_Bar();
$bar->add_node( [ 'id' => 'wp-logo', 'title' => 'WordPress' ] );
$bar->add_node(
	[
		'id'   => 'view-site',
		'title' => 'Site',
		'meta' => [ 'rel' => 'nofollow' ],
	]
);
do_action( 'admin_bar_menu', $bar );
mudrava_mt_test_same( null, $bar->get_node( 'wp-logo' ), 'WordPress logo node is removed' );
$siteNode = $bar->get_node( 'view-site' );
$siteMeta = $siteNode ? (array) $siteNode->meta : [];
mudrava_mt_test_same( '_blank', $siteMeta['target'] ?? null, 'Visit Site opens in a new tab' );
mudrava_mt_test_assert( str_contains( $siteMeta['rel'] ?? '', 'noopener' ), 'Visit Site includes noopener' );
mudrava_mt_test_assert( str_contains( $siteMeta['rel'] ?? '', 'noreferrer' ), 'Visit Site includes noreferrer' );
mudrava_mt_test_assert( str_contains( $siteMeta['rel'] ?? '', 'nofollow' ), 'existing admin bar rel values are preserved' );

mudrava_mt_test_same( 'https://example.com/after-login', apply_filters( 'login_redirect', '/wp-admin/' ), 'login redirect filter is registered' );
mudrava_mt_test_same( 'https://example.com/after-logout', apply_filters( 'logout_redirect', '/wp-login.php' ), 'logout redirect filter is registered' );
$hosts = apply_filters( 'allowed_redirect_hosts', [] );
mudrava_mt_test_assert( in_array( 'example.com', $hosts, true ), 'configured redirect host is allowed' );

$coreSource = 'https://example.com/wp-includes/js/jquery.js?ver=' . $GLOBALS['wp_version'] . '&foo=1';
$filteredSource = apply_filters( 'script_loader_src', $coreSource );
mudrava_mt_test_assert( ! str_contains( $filteredSource, 'ver=' . $GLOBALS['wp_version'] ), 'core version query argument is removed' );
mudrava_mt_test_assert( str_contains( $filteredSource, 'foo=1' ), 'unrelated query arguments are preserved' );
$pluginSource = MUDRAVA_MT_URL . 'assets/js/admin.js?ver=123';
mudrava_mt_test_same( $pluginSource, apply_filters( 'script_loader_src', $pluginSource ), 'plugin asset cache busting is preserved' );

$module = new Mudrava\AdminTweaks\Modules\AdminTweaks\AdminTweaks();
$allowHost = new ReflectionMethod( $module, 'allowRedirectHost' );
$allowHost->setAccessible( true );
$allowHost->invoke( $module, 'javascript://evil.test/redirect' );
$hosts = apply_filters( 'allowed_redirect_hosts', [] );
mudrava_mt_test_assert( ! in_array( 'evil.test', $hosts, true ), 'dangerous redirect schemes are not allowed' );
