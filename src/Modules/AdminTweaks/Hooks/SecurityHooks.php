<?php
/**
 * Security and privacy hooks.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

trait SecurityHooks {

	/**
	 * Disable primitive capabilities used by the built in file editors.
	 */
	private function disableFileEditing(): void {
		add_filter( 'user_has_cap', static function ( array $allcaps ): array {
			unset( $allcaps['edit_plugins'], $allcaps['edit_themes'], $allcaps['edit_files'] );
			return $allcaps;
		}, 999 );
	}

	/**
	 * Remove WordPress version from head, RSS, scripts & styles.
	 */
	private function hideWpVersion(): void {
		remove_action( 'wp_head', 'wp_generator' );
		add_filter( 'the_generator', '__return_empty_string' );

		$pluginUrl = MUDRAVA_MT_URL;

		$stripVer = static function ( string $src ) use ( $pluginUrl ): string {
			if ( ! str_contains( $src, 'ver=' ) ) {
				return $src;
			}

			if ( str_contains( $src, $pluginUrl ) ) {
				return $src;
			}

			$query = [];
			wp_parse_str( (string) wp_parse_url( $src, PHP_URL_QUERY ), $query );

			if ( ! isset( $query['ver'] ) ) {
				return $src;
			}

			$wpVersion = $GLOBALS['wp_version'] ?? '';

			if ( $query['ver'] === '' || $query['ver'] === $wpVersion ) {
				return remove_query_arg( 'ver', $src );
			}

			return $src;
		};

		add_filter( 'style_loader_src', $stripVer, 999 );
		add_filter( 'script_loader_src', $stripVer, 999 );

		$removeCoreFooter = static function (): void {
			remove_filter( 'update_footer', 'core_update_footer', 10 );
		};

		$this->afterAdminInit( $removeCoreFooter );
	}

	/**
	 * Block unauthenticated access to /wp-json/wp/v2/users*.
	 *
	 * Core already gates the user *collection* behind list_users; this
	 * makes the guard explicit while keeping /users/me and author lookups
	 * working for logged-in editors/authors/contributors.
	 */
	private function disableRestUsersEndpoint(): void {
		add_filter( 'rest_pre_dispatch', static function ( $result, \WP_REST_Server $server, \WP_REST_Request $request ) {
			$route = $request->get_route();
			if ( preg_match( '#^/wp/v2/users(?:/|$)#', $route ) && ! is_user_logged_in() ) {
				return new \WP_Error(
					'rest_forbidden',
					__( 'Access denied.', 'mudrava-admin-tweaks' ),
					[ 'status' => 403 ],
				);
			}
			return $result;
		}, 10, 3 );
	}

	/**
	 * Remove the X-Pingback HTTP header.
	 */
	private function removeXPingbackHeader(): void {
		add_filter( 'wp_headers', static function ( array $headers ): array {
			unset( $headers['X-Pingback'] );
			return $headers;
		} );
	}

	/**
	 * Disable /?s= search on the frontend.
	 *
	 * Uses 302 (not 301) so the redirect is not cached permanently by
	 * browsers/search engines - the tweak must stay reversible.
	 */
	private function disableFrontendSearch(): void {
		add_action( 'parse_query', static function ( \WP_Query $query ): void {
			if ( ! is_admin() && $query->is_search() && $query->is_main_query() ) {
				wp_safe_redirect( home_url(), 302 );
				exit;
			}
		} );
	}
}
