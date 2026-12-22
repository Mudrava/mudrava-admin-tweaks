<?php
/**
 * Single site uninstall integration case.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

update_option( 'mudrava_mt_standalone_menus', [ 'admin-tweaks' ] );
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	define( 'WP_UNINSTALL_PLUGIN', 'mudrava-admin-tweaks/mudrava-admin-tweaks.php' );
}

require dirname( __DIR__, 3 ) . '/uninstall.php';

mudrava_mt_test_same( false, get_option( 'mudrava_mt_admin-tweaks_settings', false ), 'uninstall removes module settings' );
mudrava_mt_test_same( false, get_option( 'mudrava_mt_standalone_menus', false ), 'uninstall removes standalone menu settings' );
