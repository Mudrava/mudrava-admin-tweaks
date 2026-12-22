<?php
/**
 * Settings normalization and request helpers.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks
 */

declare(strict_types=1);

namespace Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks;

use Mudrava\AdminTweaks\Core\Sanitize;

trait SettingsHooks {

	/**
	 * Return settings normalized for the current WordPress installation.
	 *
	 * Unknown keys are preserved for forward compatibility.
	 */
	private function getSettings(): array {
		$defaults = $this->getDefaults();
		$options  = array_merge( $defaults, $this->getOptions() );

		foreach ( $defaults as $key => $default ) {
			if ( is_bool( $default ) ) {
				$options[ $key ] = Sanitize::bool( $options[ $key ] );
			}
		}

		foreach ( [ 'footer_text', 'redirect_after_login', 'redirect_after_logout', 'admin_bar_logo_url', 'hide_admin_bar_frontend' ] as $key ) {
			$options[ $key ] = $this->stringOption( $options[ $key ], $defaults[ $key ] );
		}

		foreach ( [ 'footer_logo_id', 'admin_bar_logo_id' ] as $key ) {
			$options[ $key ] = Sanitize::int( $options[ $key ] );
		}

		$postTypes = Sanitize::stringArray( $options['featured_image_post_types'] );
		$postTypes = array_values( array_unique( array_map( 'sanitize_key', $postTypes ) ) );
		$options['featured_image_post_types'] = array_values(
			array_filter( $postTypes, 'post_type_exists' )
		);

		$revisions = $options['limit_post_revisions'];
		$options['limit_post_revisions'] = is_numeric( $revisions ) ? max( -1, (int) $revisions ) : $defaults['limit_post_revisions'];

		$trashDays = $options['trash_auto_delete_days'];
		$options['trash_auto_delete_days'] = is_numeric( $trashDays ) ? max( 0, min( 365, (int) $trashDays ) ) : $defaults['trash_auto_delete_days'];

		if ( ! in_array( $options['hide_admin_bar_frontend'], [ 'none', 'all', 'non_admins' ], true ) ) {
			$options['hide_admin_bar_frontend'] = 'none';
		}

		return $options;
	}

	/**
	 * Read a scalar option without emitting array conversion warnings.
	 */
	private function stringOption( mixed $value, string $default ): string {
		if ( is_string( $value ) ) {
			return $value;
		}

		if ( is_scalar( $value ) || $value instanceof \Stringable ) {
			return (string) $value;
		}

		return $default;
	}

	/**
	 * Run a callback after core admin filters have been registered.
	 */
	private function afterAdminInit( callable $callback ): void {
		if ( did_action( 'admin_init' ) ) {
			$callback();
		} else {
			add_action( 'admin_init', $callback, 0 );
		}
	}

	/**
	 * Read a scalar POST value and reject malformed structures.
	 *
	 * @throws \InvalidArgumentException When the value is not scalar.
	 */
	private function postString( string $key ): string {
		$value = $_POST[ $key ] ?? ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified by the calling endpoint.

		if ( ! is_scalar( $value ) && ! $value instanceof \Stringable ) {
			throw new \InvalidArgumentException( 'Invalid scalar request value.' );
		}

		return (string) wp_unslash( (string) $value );
	}

	/**
	 * Read a boolean POST value using an explicit allow list.
	 */
	private function postBool( string $key ): bool {
		return in_array( strtolower( $this->postString( $key ) ), [ '1', 'true', 'on', 'yes' ], true );
	}

	/**
	 * Read an integer POST value within an allowed range.
	 *
	 * @throws \InvalidArgumentException When the value is malformed or out of range.
	 */
	private function postInteger( string $key, int $default, int $minimum, ?int $maximum = null ): int {
		$value = $this->postString( $key );

		if ( $value === '' ) {
			return $default;
		}

		if ( ! preg_match( '/^-?\d+$/', $value ) ) {
			throw new \InvalidArgumentException( 'Invalid integer request value.' );
		}

		$number = (int) $value;

		if ( $number < $minimum || ( $maximum !== null && $number > $maximum ) ) {
			throw new \InvalidArgumentException( 'Request value is out of range.' );
		}

		return $number;
	}

	private function getDefaults(): array {
		return [
			/* General */
			'change_admin_email_without_confirm' => false,
			'change_user_email_without_confirm'  => false,
			'allow_username_change'              => false,
			'disable_fullscreen_editor'          => false,
			'redirect_after_login'               => '',
			'redirect_after_logout'              => '',

			/* Branding */
			'footer_text'            => '',
			'footer_logo_id'        => 0,
			'admin_bar_logo_id'     => 0,
			'admin_bar_logo_url'    => '',
			'hide_wp_logo_admin_bar' => false,
			'visit_site_new_tab'    => false,

			/* Columns */
			'show_id_column'            => false,
			'featured_image_post_types' => [],
			'show_modified_date_column' => false,

			/* Media */
			'disable_big_image_scaling'  => false,
			'disable_year_month_folders' => false,
			'randomize_upload_filenames' => false,
			'rename_file_to_post_title'  => false,
			'disable_avatars'            => false,

			/* Security */
			'hide_wp_version'             => false,
			'disable_file_editing'        => false,
			'disable_rest_users_endpoint' => false,
			'remove_rest_api_link'        => false,
			'remove_x_pingback_header'    => false,
			'disable_search_frontend'     => false,

			/* Notifications */
			'disable_site_health_emails'          => false,
			'disable_update_emails'               => false,
			'disable_email_verification_screen'   => false,
			'disable_new_user_admin_email'        => false,
			'disable_password_change_admin_email' => false,

			/* Cleanup */
			'limit_post_revisions'    => -1,
			'trash_auto_delete_days'  => 30,
			'hide_admin_bar_frontend' => 'none',
			'disable_rss_feeds'       => false,
			'remove_category_prefix'  => false,
			'remove_tag_prefix'       => false,
			'remove_author_prefix'    => false,
		];
	}
}
