<?php
/**
 * Uninstall handler. Removes data stored by the plugin and its modules.
 *
 * @package Mudrava\AdminTweaks
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$pluginDir = plugin_dir_path( __FILE__ );

spl_autoload_register( static function ( string $class ) use ( $pluginDir ): void {
	$prefix = 'Mudrava\\AdminTweaks\\';

	if ( ! str_starts_with( $class, $prefix ) ) {
		return;
	}

	$relative = str_replace( '\\', '/', substr( $class, strlen( $prefix ) ) );
	$file     = $pluginDir . 'src/' . $relative . '.php';

	if ( is_readable( $file ) ) {
		require_once $file;
	}
} );

$modules = [];

try {
	if ( class_exists( Mudrava\AdminTweaks\Core\ModuleManifest::class ) ) {
		$modules = Mudrava\AdminTweaks\Core\ModuleManifest::all();
	}
} catch ( Throwable $error ) {
	$modules = [];
}

$cleanup = static function () use ( $modules ): void {
	foreach ( $modules as $moduleData ) {
		if ( ! is_array( $moduleData ) || empty( $moduleData['class'] ) || ! is_string( $moduleData['class'] ) ) {
			continue;
		}

		$className = $moduleData['class'];

		try {
			if ( is_subclass_of( $className, Mudrava\AdminTweaks\Core\ModuleInterface::class ) ) {
				$module = new $className();
				$module->uninstall();
			}
		} catch ( Throwable $error ) {
			// The fixed cleanup below still removes known options.
			continue;
		}
	}

	delete_option( 'mudrava_mt_admin-tweaks_settings' );
	delete_option( 'mudrava_mt_standalone_menus' );
};

if ( is_multisite() ) {
	foreach ( get_sites( [ 'number' => 0 ] ) as $site ) {
		switch_to_blog( (int) $site->blog_id );

		try {
			$cleanup();
		} finally {
			restore_current_blog();
		}
	}
} else {
	$cleanup();
}

delete_site_option( 'mudrava_mt_admin-tweaks_settings' );
