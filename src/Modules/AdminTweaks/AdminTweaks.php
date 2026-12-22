<?php
/**
 * Admin Tweaks module.
 *
 * A comprehensive collection of small but impactful admin-area
 * tweaks: branding, column helpers, media controls, security
 * hardening, notification management and general cleanup.
 *
 * @package Mudrava\AdminTweaks\Modules\AdminTweaks
 */

declare( strict_types=1 );

namespace Mudrava\AdminTweaks\Modules\AdminTweaks;

use Mudrava\AdminTweaks\Core\AbstractModule;
use Mudrava\AdminTweaks\Core\AdminUI;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\SettingsHooks;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\AjaxHooks;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\GeneralHooks;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\BrandingHooks;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\ColumnsHooks;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\MediaHooks;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\SecurityHooks;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\NotificationsHooks;
use Mudrava\AdminTweaks\Modules\AdminTweaks\Hooks\CleanupHooks;

final class AdminTweaks extends AbstractModule {

	use SettingsHooks;
	use AjaxHooks;
	use GeneralHooks;
	use BrandingHooks;
	use ColumnsHooks;
	use MediaHooks;
	use SecurityHooks;
	use NotificationsHooks;
	use CleanupHooks;

	private const USER_BATCH_SIZE = 500;
	private const TRASH_BATCH_SIZE = 200;

	/** @var array{user_id: int, login: string, nicename: string}|null */
	private ?array $pendingUsername = null;

	private ?string $usernameError = null;

	/* ------------------------------------------------------------------
	 * Manifest
	 * ----------------------------------------------------------------*/

	public static function manifest(): array {
		return [
			'id'          => 'admin-tweaks',
			'name'        => __( 'Admin Tweaks', 'mudrava-admin-tweaks' ),
			'description' => __( 'A collection of handy admin-area tweaks: branding, columns, media, security, notifications and cleanup.', 'mudrava-admin-tweaks' ),
			'icon'        => 'settings',
			'menu_icon'   => 'dashicons-admin-settings',
			'category'    => 'tools',
			'tags' => [ 'admin', 'branding', 'security', 'cleanup' ],
			'features' => [
				__( 'Custom login/logout redirect URLs', 'mudrava-admin-tweaks' ),
				__( 'Custom footer text and admin bar logo', 'mudrava-admin-tweaks' ),
				__( 'Disable big image scaling and upload folders', 'mudrava-admin-tweaks' ),
				__( 'Hide WP version and disable file editing', 'mudrava-admin-tweaks' ),
				__( 'Disable update/health emails and notifications', 'mudrava-admin-tweaks' ),
				__( 'Limit revisions, empty trash, hide admin bar', 'mudrava-admin-tweaks' ),
			],
			'requires' => [],
		];
	}

	public function getSettingsUrl(): ?string {
		return admin_url( 'admin.php?page=mudrava-mt-admin-tweaks' );
	}

	/* ------------------------------------------------------------------
	 * Lifecycle
	 * ----------------------------------------------------------------*/

	public function boot(): void {
		$opts = $this->getSettings();

		/* ---- Admin menu & assets & AJAX ---- */
		add_action( 'admin_menu', [ $this, 'registerMenu' ] );
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueueAssets' ] );
		add_action( 'wp_ajax_mudrava_mt_admin_tweaks_save', [ $this, 'ajaxSave' ] );
		add_action( 'wp_ajax_mudrava_mt_admin_tweaks_force_logout', [ $this, 'ajaxForceLogout' ] );
		add_action( 'wp_ajax_mudrava_mt_admin_tweaks_send_test', [ $this, 'ajaxSendTestEmail' ] );

		/* ---- General ---- */
		if ( $opts['change_admin_email_without_confirm'] ) {
			$this->skipAdminEmailConfirm();
		}
		if ( $opts['change_user_email_without_confirm'] ) {
			$this->skipUserEmailConfirm();
		}
		if ( $opts['allow_username_change'] ) {
			$this->enableUsernameEdit();
		}
		if ( $opts['disable_fullscreen_editor'] ) {
			$this->disableFullscreenEditor();
		}
		if ( $opts['redirect_after_login'] !== '' ) {
			$this->setupLoginRedirect( $opts['redirect_after_login'] );
		}
		if ( $opts['redirect_after_logout'] !== '' ) {
			$this->setupLogoutRedirect( $opts['redirect_after_logout'] );
		}

		/* ---- Branding ---- */
		if ( $opts['footer_text'] !== '' || (int) $opts['footer_logo_id'] > 0 ) {
			$this->customFooterText( $opts );
		}
		if ( $opts['hide_wp_logo_admin_bar'] || (int) $opts['admin_bar_logo_id'] > 0 ) {
			$this->customizeAdminBarLogo( $opts );
		}
		if ( $opts['visit_site_new_tab'] ) {
			$this->visitSiteNewTab();
		}

		/* ---- Columns ---- */
		$needsAdminColumnStyles = false;
		if ( $opts['show_id_column'] ) {
			$this->addIdColumns();
			$needsAdminColumnStyles = true;
		}
		if ( ! empty( $opts['featured_image_post_types'] ) ) {
			$this->addFeaturedImageColumns( (array) $opts['featured_image_post_types'] );
			$needsAdminColumnStyles = true;
		}
		if ( $opts['show_modified_date_column'] ) {
			$this->addModifiedDateColumn();
			$needsAdminColumnStyles = true;
		}
		if ( $needsAdminColumnStyles ) {
			$this->enqueueAdminColumnStyles();
		}

		/* ---- Media ---- */
		if ( $opts['disable_big_image_scaling'] ) {
			add_filter( 'big_image_size_threshold', '__return_false' );
		}
		if ( $opts['disable_year_month_folders'] ) {
			add_filter( 'pre_option_uploads_use_yearmonth_folders', '__return_zero' );
		}
		if ( $opts['randomize_upload_filenames'] ) {
			$this->randomizeFilenames();
		} elseif ( $opts['rename_file_to_post_title'] ) {
			$this->renameToPostTitle();
		}
		if ( $opts['disable_avatars'] ) {
			$this->disableAvatars();
		}

		/* ---- Security ---- */
		if ( $opts['hide_wp_version'] ) {
			$this->hideWpVersion();
		}
		if ( $opts['disable_file_editing'] ) {
			$this->disableFileEditing();
		}
		if ( $opts['disable_rest_users_endpoint'] ) {
			$this->disableRestUsersEndpoint();
		}
		if ( $opts['remove_rest_api_link'] ) {
			remove_action( 'wp_head', 'rest_output_link_wp_head', 10 );
			remove_action( 'template_redirect', 'rest_output_link_header', 11 );
		}
		if ( $opts['remove_x_pingback_header'] ) {
			$this->removeXPingbackHeader();
		}
		if ( $opts['disable_search_frontend'] ) {
			$this->disableFrontendSearch();
		}

		/* ---- Notifications ---- */
		if ( $opts['disable_site_health_emails'] ) {
			$this->disableSiteHealthEmails();
		}
		if ( $opts['disable_update_emails'] ) {
			$this->disableUpdateEmails();
		}
		if ( $opts['disable_email_verification_screen'] ) {
			add_filter( 'admin_email_check_interval', '__return_zero' );
		}
		if ( $opts['disable_new_user_admin_email'] ) {
			$this->disableNewUserAdminEmail();
		}
		if ( $opts['disable_password_change_admin_email'] ) {
			add_filter( 'send_password_change_email', '__return_false' );
		}

		/* ---- Cleanup ---- */
		$revisions = (int) $opts['limit_post_revisions'];
		if ( $revisions >= 0 ) {
			add_filter( 'wp_revisions_to_keep', static fn () => $revisions, 10, 0 );
		}

		$trashDays = (int) $opts['trash_auto_delete_days'];
		if ( $trashDays !== 30 ) {
			$this->setupTrashDays( $trashDays );
		}

		$barMode = (string) $opts['hide_admin_bar_frontend'];
		if ( $barMode !== 'none' ) {
			$this->setupHideAdminBar( $barMode );
		}
		if ( $opts['disable_rss_feeds'] ) {
			$this->disableRssFeeds();
		}
		if ( $opts['remove_category_prefix'] || $opts['remove_tag_prefix'] || $opts['remove_author_prefix'] ) {
			$this->removeArchivePrefixes( $opts );
		}
	}

	public function activate(): void {
		if ( get_option( 'mudrava_mt_admin-tweaks_settings' ) === false ) {
			update_option( 'mudrava_mt_admin-tweaks_settings', $this->getDefaults(), true );
		}
	}

	public function uninstall(): void {
		delete_option( 'mudrava_mt_admin-tweaks_settings' );
	}

	/* ------------------------------------------------------------------
	 * Admin menu & page
	 * ----------------------------------------------------------------*/

	public function registerMenu(): void {
		$this->addSubmenuPage(
			__( 'Admin Tweaks', 'mudrava-admin-tweaks' ),
			'admin-tweaks',
			[ $this, 'renderPage' ],
		);
	}

	/**
	 * Enqueue base + module assets on the settings page only.
	 *
	 * Must run on `admin_enqueue_scripts` (before `admin_head`) so the
	 * tags actually reach the document, and must localize the AJAX
	 * config (ajax URL + nonce) consumed by admin.js / admin-tweaks.js.
	 */
	public function enqueueAssets( string $hookSuffix ): void {
		if ( ! str_contains( $hookSuffix, 'mudrava-mt-admin-tweaks' ) ) {
			return;
		}

		wp_enqueue_style(
			'mudrava-mt-admin',
			MUDRAVA_MT_URL . 'assets/css/admin.css',
			[],
			$this->assetVersion( 'assets/css/admin.css' ),
		);

		wp_enqueue_script(
			'mudrava-mt-admin',
			MUDRAVA_MT_URL . 'assets/js/admin.js',
			[],
			$this->assetVersion( 'assets/js/admin.js' ),
			true,
		);

		wp_localize_script(
			'mudrava-mt-admin',
			'mudravaAdminTweaksAdmin',
			[
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'mudrava_mt_admin' ),
				'i18n'    => [
					'saving'             => __( 'Saving…', 'mudrava-admin-tweaks' ),
					'sending'            => __( 'Sending…', 'mudrava-admin-tweaks' ),
					'processing'         => __( 'Processing…', 'mudrava-admin-tweaks' ),
					'error'              => __( 'Something went wrong. Please try again.', 'mudrava-admin-tweaks' ),
					'confirmForceLogout' => __( 'Force logout all other users? They will need to log in again.', 'mudrava-admin-tweaks' ),
					'networkError'       => __( 'Network error.', 'mudrava-admin-tweaks' ),
					'enterEmail'         => __( 'Please enter an email address.', 'mudrava-admin-tweaks' ),
				],
			]
		);

		wp_enqueue_media();

		$this->enqueueStyle( 'admin-tweaks', 'admin-tweaks.css', [ 'mudrava-mt-admin' ] );
		$this->enqueueScript( 'admin-tweaks', 'admin-tweaks.js', [ 'mudrava-mt-admin' ] );
	}

	public function renderPage(): void {
		$options = $this->getSettings();

		$tabs = [
			'general'       => __( 'General', 'mudrava-admin-tweaks' ),
			'branding'      => __( 'Branding', 'mudrava-admin-tweaks' ),
			'columns'       => __( 'Admin Columns', 'mudrava-admin-tweaks' ),
			'media'         => __( 'Media & Uploads', 'mudrava-admin-tweaks' ),
			'security'      => __( 'Security & Privacy', 'mudrava-admin-tweaks' ),
			'notifications' => __( 'Notifications', 'mudrava-admin-tweaks' ),
			'cleanup'       => __( 'Cleanup', 'mudrava-admin-tweaks' ),
		];

		echo wp_kses(
			AdminUI::pageHeader(
			__( 'Admin Tweaks', 'mudrava-admin-tweaks' ),
			__( 'A collection of handy tweaks for the WordPress admin area.', 'mudrava-admin-tweaks' ),
			$tabs,
			'general',
			'settings',
			),
			AdminUI::allowedHtml(),
		);

		/* Post types that support thumbnails (for columns tab) */
		$postTypes = [];
		foreach ( get_post_types( [ 'public' => true ], 'objects' ) as $pt ) {
			if ( post_type_supports( $pt->name, 'thumbnail' ) ) {
				$postTypes[ $pt->name ] = $pt->labels->name;
			}
		}

		$this->displayView( 'settings', [
			'mudrava_admin_tweaks_options'    => $options,
			'mudrava_admin_tweaks_post_types' => $postTypes,
		] );

		echo wp_kses( AdminUI::pageFooter(), AdminUI::allowedHtml() );
	}

}
