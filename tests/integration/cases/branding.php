<?php
/**
 * Branding fallback integration cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

require_once ABSPATH . 'wp-includes/class-wp-admin-bar.php';

mudrava_mt_test_same( 'Original footer', apply_filters( 'admin_footer_text', 'Original footer' ), 'invalid footer logo preserves original footer' );

$bar = new WP_Admin_Bar();
$bar->add_node( [ 'id' => 'wp-logo', 'title' => 'WordPress' ] );
do_action( 'admin_bar_menu', $bar );
mudrava_mt_test_same( null, $bar->get_node( 'wp-logo' ), 'invalid custom logo still honors hide request' );
