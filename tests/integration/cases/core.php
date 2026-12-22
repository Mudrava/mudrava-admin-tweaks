<?php
/**
 * Core component integration cases.
 *
 * @package Mudrava\AdminTweaks\Tests
 */

declare(strict_types=1);

use Mudrava\AdminTweaks\Core\AdminUI;
use Mudrava\AdminTweaks\Core\Icons;
use Mudrava\AdminTweaks\Core\ModuleManifest;
use Mudrava\AdminTweaks\Core\Sanitize;
use Mudrava\AdminTweaks\Modules\AdminTweaks\AdminTweaks;

mudrava_mt_test_same( 'hello', Sanitize::text( 'hello' ), 'text sanitization' );
mudrava_mt_test_same( '', Sanitize::text( [ 'bad' ] ), 'text rejects arrays without warnings' );
mudrava_mt_test_same( 0, Sanitize::int( [ 'bad' ] ), 'integer rejects arrays' );
mudrava_mt_test_same( false, Sanitize::bool( [ 'bad' ] ), 'boolean rejects arrays' );
mudrava_mt_test_same( [ 'one', 'two' ], Sanitize::stringArray( [ 'one', [ 'bad' ], 'two', new stdClass() ] ), 'string array skips invalid members' );

foreach ( [ 'settings', 'monitor', 'lock', 'bell-off', 'edit', 'search' ] as $icon ) {
	mudrava_mt_test_assert( str_contains( Icons::render( $icon ), '<svg' ), 'icon renders ' . $icon );
}
mudrava_mt_test_same( '', Icons::render( 'not-an-icon' ), 'unknown icon is empty' );
mudrava_mt_test_assert( str_contains( Icons::render( 'settings', -10 ), 'width="1"' ), 'negative icon size is clamped' );

$input = AdminUI::input(
	'title',
	'A&B',
	'text',
	'Title',
	'',
	[
		'id'      => 'custom-title',
		'class'   => 'extra',
		'type'    => 'email',
		'onclick' => 'alert(1)',
	]
);
mudrava_mt_test_same( 1, substr_count( $input, 'type=' ), 'input does not duplicate type' );
mudrava_mt_test_assert( ! str_contains( $input, 'onclick' ), 'input strips event handlers' );
mudrava_mt_test_assert( str_contains( $input, 'class="mdkit-input extra"' ), 'input preserves base and custom classes' );
mudrava_mt_test_assert( str_contains( $input, 'value="A&amp;B"' ), 'input escapes values' );

$button = AdminUI::button( 'Go', 'secondary', [ 'href' => 'javascript:alert(1)' ] );
mudrava_mt_test_assert( ! str_contains( $button, 'javascript:' ), 'button strips javascript URLs' );

$tabs = AdminUI::tabs( [ 'general' => 'General', 'branding' => 'Branding' ], 'general' );
mudrava_mt_test_assert( str_contains( $tabs, 'aria-controls="mdkit-panel-general"' ), 'tabs have panel relationships' );
mudrava_mt_test_assert( str_contains( $tabs, 'id="mdkit-tab-branding"' ), 'tabs have stable ids' );
mudrava_mt_test_assert( str_contains( $tabs, 'tabindex="-1"' ), 'inactive tabs leave the tab order' );

$modules = ModuleManifest::all();
mudrava_mt_test_assert( isset( $modules['admin-tweaks'] ), 'module discovery finds admin tweaks' );
mudrava_mt_test_same( [], ModuleManifest::errors(), 'valid module discovery has no errors' );

$normalize = new ReflectionMethod( ModuleManifest::class, 'normalizeManifest' );
$normalize->setAccessible( true );
$invalid = $normalize->invoke( null, [ 'id' => 'broken' ], AdminTweaks::class );
mudrava_mt_test_same( null, $invalid, 'malformed manifest is rejected' );
mudrava_mt_test_assert( ModuleManifest::errors() !== [], 'malformed manifest records an error' );

$module = new AdminTweaks();
$render = new ReflectionMethod( $module, 'renderView' );
$render->setAccessible( true );
mudrava_mt_test_same( '', $render->invoke( $module, '../outside' ), 'view traversal is rejected' );

$defaultsMethod = new ReflectionMethod( $module, 'getDefaults' );
$defaultsMethod->setAccessible( true );
$defaults = $defaultsMethod->invoke( $module );
$view = $render->invoke(
	$module,
	'settings',
	[
		'mudrava_admin_tweaks_options'    => $defaults,
		'mudrava_admin_tweaks_post_types' => [ 'post' => 'Posts' ],
	]
);
mudrava_mt_test_assert( str_contains( $view, 'role="tabpanel"' ), 'settings view has tabpanel roles' );
mudrava_mt_test_assert( str_contains( $view, 'aria-labelledby="mdkit-tab-general"' ), 'settings view labels tab panels' );

$moduleUrl = new ReflectionMethod( $module, 'moduleUrl' );
$moduleUrl->setAccessible( true );
mudrava_mt_test_assert( str_ends_with( $moduleUrl->invoke( $module ), '/src/Modules/AdminTweaks/' ), 'module URL is derived from the module file' );

$assetVersion = new ReflectionMethod( $module, 'moduleAssetVersion' );
$assetVersion->setAccessible( true );
mudrava_mt_test_assert( is_numeric( $assetVersion->invoke( $module, 'admin-tweaks.css' ) ), 'module asset version uses file modification time' );
mudrava_mt_test_same( MUDRAVA_MT_VERSION, $assetVersion->invoke( $module, '../AdminTweaks.php' ), 'module asset traversal falls back safely' );

$describedInput = AdminUI::input( 'email', '', 'email', 'Email', 'Help text' );
mudrava_mt_test_assert( str_contains( $describedInput, 'aria-describedby="mdkit-description-mdkit-input-email"' ), 'input references its description' );
mudrava_mt_test_assert( str_contains( $describedInput, 'id="mdkit-description-mdkit-input-email"' ), 'input description has a stable id' );
$describedSelect = AdminUI::select( 'mode', [ 'a' => 'A' ], '', 'Mode', 'Help text' );
mudrava_mt_test_assert( str_contains( $describedSelect, 'aria-describedby=' ), 'select references its description' );
$describedCheckbox = AdminUI::checkbox( 'feature', false, 'Feature', 'Help text' );
mudrava_mt_test_assert( str_contains( $describedCheckbox, 'aria-describedby=' ), 'checkbox references its description' );
$describedTextarea = AdminUI::textarea( 'notes', '', 'Notes', 'Help text' );
mudrava_mt_test_assert( str_contains( $describedTextarea, 'aria-describedby=' ), 'textarea references its description' );

$table = AdminUI::dataTable(
	'audit-table',
	[ 'id' => 'ID' ],
	[
		'ajaxAction'  => 'audit_action',
		'nonce'       => 'nonce',
		'perPage'     => 0,
		'sortable'    => [ 'id' ],
		'defaultSort' => 'id',
		'filters'     => [ 'invalid', 'status' => [ 'options' => [ 'a' => 'A' ] ] ],
	]
);
mudrava_mt_test_assert( str_contains( $table, 'data-per-page="1"' ), 'data table normalizes per page' );
mudrava_mt_test_assert( str_contains( $table, 'role="columnheader"' ), 'sortable headers retain columnheader semantics' );
mudrava_mt_test_assert( str_contains( $table, 'aria-sort="ascending"' ), 'sorted header exposes aria sort' );
$filteredTable = wp_kses( $table, AdminUI::allowedHtml() );
mudrava_mt_test_assert( str_contains( $filteredTable, 'data-mdkit-table="audit-table"' ), 'allowed HTML preserves table controller attributes' );
mudrava_mt_test_assert( str_contains( $filteredTable, 'data-filter="status"' ), 'allowed HTML preserves filter attributes' );
mudrava_mt_test_assert( str_contains( $filteredTable, 'data-sort-key="id"' ), 'allowed HTML preserves sort attributes' );
