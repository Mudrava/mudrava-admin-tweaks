<?php
/**
 * General account, editor and redirect hooks.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

trait GeneralHooks {

	/**
	 * Skip the email confirmation step when changing site admin email.
	 */
	private function skipAdminEmailConfirm(): void {
		$apply = static function ( $oldValue, $value ): void {
			if ( ! current_user_can( 'manage_options' ) || ! is_string( $value ) || ! is_email( $value ) ) {
				return;
			}

			update_option( 'admin_email', $value );
			delete_option( 'new_admin_email' );
			delete_option( 'adminhash' );
		};

		$register = static function () use ( $apply ): void {
			remove_action( 'add_option_new_admin_email', 'update_option_new_admin_email', 10 );
			remove_action( 'update_option_new_admin_email', 'update_option_new_admin_email', 10 );
			add_action( 'add_option_new_admin_email', $apply, 10, 2 );
			add_action( 'update_option_new_admin_email', $apply, 10, 2 );
		};

		$this->afterAdminInit( $register );
	}

	/**
	 * Skip the email confirmation step when a user changes their own email.
	 */
	private function skipUserEmailConfirm(): void {
		$remove = static function (): void {
			remove_action( 'personal_options_update', 'send_confirmation_on_profile_email' );
		};

		$this->afterAdminInit( $remove );
	}

	/**
	 * Allow editing the username field on profile pages.
	 */
	private function enableUsernameEdit(): void {
		$this->enqueueUsernameEditScript();
		add_action( 'personal_options_update', [ $this, 'handleUsernameChange' ] );
		add_action( 'edit_user_profile_update', [ $this, 'handleUsernameChange' ] );
		add_action( 'user_profile_update_errors', [ $this, 'validateUsernameChange' ], 20, 3 );
		add_filter( 'wp_pre_insert_user_data', [ $this, 'filterUsernameUpdateData' ], 10, 3 );
	}

	/**
	 * Enqueue the profile-page script that unlocks the username field.
	 *
	 * Only for administrators - the server-side handler rejects the
	 * change for anyone else, so unlocking the field for them would
	 * just be confusing UX.
	 */
	private function enqueueUsernameEditScript(): void {
		add_action(
			'admin_enqueue_scripts',
			function ( string $hookSuffix ): void {
				if ( ! in_array( $hookSuffix, [ 'profile.php', 'user-edit.php' ], true ) ) {
					return;
				}

				if ( ! current_user_can( 'manage_options' ) ) {
					return;
				}

				$this->enqueueScript( 'admin-tweaks-username-edit', 'username-edit.js' );
			},
		);
	}

	/**
	 * Process a username change on profile save.
	 */
	public function handleUsernameChange( int $userId ): void {
		$this->pendingUsername = null;
		$this->usernameError   = null;

		if ( ! isset( $_POST['user_login'] ) ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_user', $userId ) || ! $this->verifyNonce( 'update-user_' . $userId ) ) {
			$this->usernameError = __( 'You are not allowed to change this username.', 'mudrava-admin-tweaks' );
			return;
		}

		try {
			$newLogin = $this->postString( 'user_login' );
		} catch ( \InvalidArgumentException $error ) {
			$this->usernameError = __( 'Invalid username.', 'mudrava-admin-tweaks' );
			return;
		}

		$user = get_userdata( $userId );

		if ( ! $user ) {
			$this->usernameError = __( 'Invalid user.', 'mudrava-admin-tweaks' );
			return;
		}

		if ( $newLogin === $user->user_login ) {
			return;
		}

		$illegalLogins = array_filter( (array) apply_filters( 'illegal_user_logins', [] ), 'is_string' );

		if ( ! validate_username( $newLogin ) || mb_strlen( $newLogin ) > 60 || in_array( strtolower( $newLogin ), array_map( 'strtolower', $illegalLogins ), true ) ) {
			$this->usernameError = __( 'Invalid username.', 'mudrava-admin-tweaks' );
			return;
		}

		$existing = username_exists( $newLogin );
		if ( $existing && (int) $existing !== $userId ) {
			$this->usernameError = __( 'Username already exists.', 'mudrava-admin-tweaks' );
			return;
		}

		$this->pendingUsername = [
			'user_id'  => $userId,
			'login'    => $newLogin,
			'nicename' => $this->uniqueUserNicename( $newLogin, $userId, $user->user_nicename ),
		];
	}

	/**
	 * Add username validation errors to the core profile update.
	 */
	public function validateUsernameChange( \WP_Error $errors, bool $update, \stdClass $user ): void {
		if ( ! $update || $this->usernameError === null ) {
			return;
		}

		$errors->add( 'mudrava_mt_username', $this->usernameError, [ 'form-field' => 'user_login' ] );
		$this->usernameError   = null;
		$this->pendingUsername = null;
	}

	/**
	 * Apply a pending username to the single core user update.
	 *
	 * @param array<string, mixed> $data User data being inserted or updated.
	 */
	public function filterUsernameUpdateData( array $data, bool $update, ?int $userId ): array {
		if ( ! $update || $this->pendingUsername === null || (int) $userId !== $this->pendingUsername['user_id'] ) {
			return $data;
		}

		$data['user_login']    = $this->pendingUsername['login'];
		$data['user_nicename'] = $this->pendingUsername['nicename'];
		$this->pendingUsername = null;

		return $data;
	}

	/**
	 * Build a unique nicename using the same suffix strategy as core.
	 */
	private function uniqueUserNicename( string $login, int $userId, string $currentNicename ): string {
		$base = sanitize_title( mb_substr( $login, 0, 50 ) );

		if ( $base === '' ) {
			$base = $currentNicename;
		}
		if ( $base === '' ) {
			$base = 'user-' . $userId;
		}

		$candidate = $base;
		$suffix    = 2;

		while ( $suffix <= 10000 ) {
			$existing = get_user_by( 'slug', $candidate );
			if ( ! $existing || (int) $existing->ID === $userId ) {
				return $candidate;
			}

			$suffixLength = strlen( (string) $suffix ) + 1;
			$candidate    = mb_substr( $base, 0, max( 1, 50 - $suffixLength ) ) . '-' . $suffix;
			++$suffix;
		}

		return $currentNicename;
	}

	/**
	 * Disable block editor full-screen mode by default.
	 */
	private function disableFullscreenEditor(): void {
		add_action( 'enqueue_block_editor_assets', static function (): void {
			$js = "window.addEventListener('load',function(){"
				. "if(wp.data&&wp.data.select('core/edit-post')&&wp.data.select('core/edit-post').isFeatureActive('fullscreenMode')){"
				. "wp.data.dispatch('core/edit-post').toggleFeature('fullscreenMode');"
				. '}});';
			wp_add_inline_script( 'wp-edit-post', $js );
		} );
	}

	/**
	 * Redirect users to a custom URL after login.
	 *
	 * wp-login validates the target with wp_safe_redirect(), which
	 * rewrites any off-site URL back to home - register the configured
	 * host in allowed_redirect_hosts so "any URL" actually works.
	 */
	private function setupLoginRedirect( string $url ): void {
		$this->allowRedirectHost( $url );
		add_filter( 'login_redirect', static fn () => $url, 999, 0 );
	}

	/**
	 * Redirect users to a custom URL after logout.
	 *
	 * Implemented via `logout_redirect` (core then safe-redirects with
	 * proper filter chaining) instead of exiting inside `wp_logout`,
	 * which bypassed the redirect pipeline and other plugins.
	 */
	private function setupLogoutRedirect( string $url ): void {
		$this->allowRedirectHost( $url );
		add_filter( 'logout_redirect', static fn () => $url, 999, 0 );
	}

	/**
	 * Permit an off-site redirect target configured by the admin.
	 */
	private function allowRedirectHost( string $url ): void {
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( is_string( $scheme ) && ! in_array( strtolower( $scheme ), [ 'http', 'https' ], true ) ) {
			return;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( ! is_string( $host ) || '' === $host ) {
			return;
		}
		add_filter(
			'allowed_redirect_hosts',
			static function ( array $hosts ) use ( $host ): array {
				$hosts[] = $host;
				return array_values( array_unique( $hosts ) );
			},
		);
	}
}
