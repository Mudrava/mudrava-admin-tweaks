<?php
/**
 * Module auto-discovery.
 *
 * Discovers available modules by scanning the Modules directory at runtime.
 * Each module subdirectory must follow the convention:
 *
 *   src/Modules/{DirName}/{DirName}.php
 *
 * where the main class implements ModuleInterface. Discovery reads static
 * manifest() metadata without instantiation. Hooks are registered only by
 * boot() on enabled modules.
 *
 * @package Mudrava\AdminTweaks\Core
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Core;

final class ModuleManifest {

	private const NAMESPACE_PREFIX = 'Mudrava\\AdminTweaks\\Modules\\';

	/** @var array<string, array<string, mixed>>|null */
	private static ?array $cache = null;

	/** @var list<array{class: string, message: string}> */
	private static array $errors = [];

	/**
	 * Return metadata for all available modules.
	 *
	 * @return array<string, array{class: class-string<ModuleInterface>, name: string, description: string, icon: string, category: string, requires: list<string>}>
	 */
	public static function all(): array {
		if ( self::$cache !== null ) {
			return self::$cache;
		}

		self::$cache = [];
		self::$errors = [];

		$modulesDir = self::getModulesDir();

		if ( ! is_dir( $modulesDir ) ) {
			return self::$cache;
		}

		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Graceful if unreadable.
		$entries = @scandir( $modulesDir );

		if ( $entries === false ) {
			self::$errors[] = [
				'class'   => '',
				'message' => 'The modules directory could not be read.',
			];
			return self::$cache;
		}

		foreach ( $entries as $entry ) {
			if ( $entry === '.' || $entry === '..' ) {
				continue;
			}

			$dirPath = $modulesDir . '/' . $entry;

			if ( ! is_dir( $dirPath ) ) {
				continue;
			}

			$classFile = $dirPath . '/' . $entry . '.php';

			if ( ! is_readable( $classFile ) ) {
				continue;
			}

			$className = self::NAMESPACE_PREFIX . $entry . '\\' . $entry;

			try {
				if ( ! class_exists( $className ) || ! is_subclass_of( $className, ModuleInterface::class ) ) {
					continue;
				}

				/** @var class-string<ModuleInterface> $className */
				$meta = $className::manifest();
				$meta = self::normalizeManifest( $meta, $className );

				if ( $meta === null ) {
					continue;
				}

				self::$cache[ $meta['id'] ] = [ 'class' => $className ] + $meta;
			} catch ( \Throwable $error ) {
				self::$errors[] = [
					'class'   => $className,
					'message' => $error->getMessage(),
				];
			}
		}

		return self::$cache;
	}

	/**
	 * Return discovery errors without throwing during a request.
	 *
	 * @return list<array{class: string, message: string}>
	 */
	public static function errors(): array {
		return self::$errors;
	}

	/**
	 * Reset the discovery cache and error list.
	 */
	public static function reset(): void {
		self::$cache = null;
		self::$errors = [];
	}

	/**
	 * Validate and normalize a module manifest.
	 *
	 * @param mixed $meta Manifest value.
	 * @return array{id: string, name: string, description: string, icon: string, menu_icon: string, category: string, requires: list<string>}|null
	 */
	private static function normalizeManifest( mixed $meta, string $className ): ?array {
		if ( ! is_array( $meta ) ) {
			self::$errors[] = [
				'class'   => $className,
				'message' => 'Manifest must return an array.',
			];
			return null;
		}

		foreach ( [ 'id', 'name', 'description', 'icon', 'category' ] as $key ) {
			if ( ! isset( $meta[ $key ] ) || ! is_string( $meta[ $key ] ) || $meta[ $key ] === '' ) {
				self::$errors[] = [
					'class'   => $className,
					'message' => 'Manifest field ' . $key . ' must be a nonempty string.',
				];
				return null;
			}
		}

		if ( ! preg_match( '/\A[a-z0-9_-]+\z/', $meta['id'] ) ) {
			self::$errors[] = [
				'class'   => $className,
				'message' => 'Manifest id contains unsupported characters.',
			];
			return null;
		}

		$requires = $meta['requires'] ?? [];

		if ( ! is_array( $requires ) ) {
			self::$errors[] = [
				'class'   => $className,
				'message' => 'Manifest requires field must be an array.',
			];
			return null;
		}

		$normalizedRequires = [];
		foreach ( $requires as $dependency ) {
			if ( ! is_string( $dependency ) || $dependency === '' ) {
				self::$errors[] = [
					'class'   => $className,
					'message' => 'Manifest dependencies must be nonempty strings.',
				];
				return null;
			}
			$normalizedRequires[] = $dependency;
		}

		$menuIcon = $meta['menu_icon'] ?? 'dashicons-admin-generic';

		if ( ! is_string( $menuIcon ) || $menuIcon === '' ) {
			$menuIcon = 'dashicons-admin-generic';
		}

		return [
			'id'          => $meta['id'],
			'name'        => $meta['name'],
			'description' => $meta['description'],
			'icon'        => $meta['icon'],
			'menu_icon'   => $menuIcon,
			'category'    => $meta['category'],
			'requires'    => $normalizedRequires,
		];
	}

	/**
	 * Absolute path to the Modules directory.
	 */
	private static function getModulesDir(): string {
		return dirname( __DIR__ ) . '/Modules';
	}
}
