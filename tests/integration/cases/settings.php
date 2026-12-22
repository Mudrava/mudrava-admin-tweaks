<?php
/**
 * Settings normalization and request validation cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

use Mudrava\AdminTweaks\Modules\AdminTweaks\AdminTweaks;

register_post_type( 'audit_private', [ 'public' => false ] );

$module = new AdminTweaks();
$method = new ReflectionMethod( $module, 'getSettings' );
$method->setAccessible( true );
$settings = $method->invoke( $module );

mudrava_mt_test_same( [ 'post', 'audit_private' ], $settings['featured_image_post_types'], 'registered post types are preserved while invalid slugs are removed' );
mudrava_mt_test_same( '', $settings['footer_text'], 'array footer value falls back to default' );
mudrava_mt_test_same( -1, $settings['limit_post_revisions'], 'invalid revision value falls back to default' );
mudrava_mt_test_same( 365, $settings['trash_auto_delete_days'], 'trash interval is clamped' );
mudrava_mt_test_same( 'none', $settings['hide_admin_bar_frontend'], 'invalid admin bar mode falls back' );
mudrava_mt_test_same( 'keep', $settings['future_key'], 'unknown option keys are preserved' );

$_POST = [ 'show_id_column' => '0', 'show_modified_date_column' => '0' ];
$columnsMethod = new ReflectionMethod( $module, 'sanitizeColumnsTab' );
$columnsMethod->setAccessible( true );
$columns = $columnsMethod->invoke( $module );
mudrava_mt_test_same( [ 'audit_private' ], $columns['featured_image_post_types'], 'columns save preserves registered private post types' );
unset( $_POST );

$stored = get_option( 'mudrava_mt_admin-tweaks_settings' );
$stored['disable_avatars'] = 'false';
update_option( 'mudrava_mt_admin-tweaks_settings', $stored );
$secondModule = new AdminTweaks();
$secondMethod = new ReflectionMethod( $secondModule, 'getSettings' );
$secondMethod->setAccessible( true );
$secondSettings = $secondMethod->invoke( $secondModule );
mudrava_mt_test_same( false, $secondSettings['disable_avatars'], 'legacy string false is normalized' );

$postString = new ReflectionMethod( $module, 'postString' );
$postString->setAccessible( true );
$_POST['tab'] = [ 'bad' ];
$thrown = false;
try {
	$postString->invoke( $module, 'tab' );
} catch ( InvalidArgumentException $error ) {
	$thrown = true;
}
mudrava_mt_test_assert( $thrown, 'array POST values are rejected' );
unset( $_POST['tab'] );

$postInteger = new ReflectionMethod( $module, 'postInteger' );
$postInteger->setAccessible( true );
$_POST['days'] = 'not-a-number';
$thrown = false;
try {
	$postInteger->invoke( $module, 'days', 30, 0, 365 );
} catch ( InvalidArgumentException $error ) {
	$thrown = true;
}
mudrava_mt_test_assert( $thrown, 'nonnumeric integer input is rejected' );
$_POST['days'] = '7';
mudrava_mt_test_same( 7, $postInteger->invoke( $module, 'days', 30, 0, 365 ), 'valid integer input is accepted' );
unset( $_POST['days'] );

$optionName = 'mudrava_mt_admin-tweaks_settings';
$oldOptions = [ 'hide_wp_version' => false ];
update_option( $optionName, $oldOptions );
$saveModule = new AdminTweaks();
$blockUpdate = static function () use ( $oldOptions ) {
	return $oldOptions;
};
add_filter( 'pre_update_option_' . $optionName, $blockUpdate );
$save = new ReflectionMethod( $saveModule, 'saveOptions' );
$save->setAccessible( true );
$save->invoke( $saveModule, [ 'hide_wp_version' => true ] );
$getOptions = new ReflectionMethod( $saveModule, 'getOptions' );
$getOptions->setAccessible( true );
mudrava_mt_test_same( $oldOptions, $getOptions->invoke( $saveModule ), 'failed option write does not poison cache' );
remove_filter( 'pre_update_option_' . $optionName, $blockUpdate );
