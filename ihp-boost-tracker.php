<?php
/**
 * Plugin Name:       IHP Boost Tracker
 * Plugin URI:        https://boost.ihp.bd/
 * Description:       Zero-GTM server-side tracking for WooCommerce (Meta CAPI, TikTok Events API & GA4) with Smart Anti-Fake-Order Purchase verification.
 * Version:           1.4.1
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Iftekhar Hossen Pappu (BDiTZone)
 * Author URI:        https://ihp.bd/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ihp-boost-tracker
 *
 * @package IHP_Boost_Tracker
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'IHP_BOOST_TRACKER_VERSION', '1.4.1' );
define( 'IHP_BOOST_TRACKER_DEFAULT_ENDPOINT', 'https://boost.ihp.bd' );
define( 'IHP_BOOST_TRACKER_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) compatibility.
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Main plugin class.
 */
class IHP_Boost_Tracker {

	/**
	 * Option name in wp_options.
	 *
	 * @var string
	 */
	private static $opt_key = 'ihp_boost_tracker_opts';

	/**
	 * Register hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_oauth_callback' ) );
		add_action( 'admin_init', array( __CLASS__, 'handle_actions' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_frontend_tracker' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), array( __CLASS__, 'add_action_links' ) );

		// WooCommerce automatic server-side hooks.
		add_action( 'woocommerce_after_single_product', array( __CLASS__, 'track_view_content' ) );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'track_add_to_cart' ), 10, 6 );
		add_action( 'woocommerce_before_checkout_form', array( __CLASS__, 'track_initiate_checkout' ) );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'track_thankyou_order' ), 10, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'track_confirmed_order' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'track_confirmed_order' ), 10, 1 );
	}

	/**
	 * Add Settings link on Plugins page.
	 *
	 * @param array $links Existing plugin action links.
	 * @return array
	 */
	public static function add_action_links( $links ) {
		$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=ihp-boost-tracker' ) ) . '">' . esc_html__( 'Settings', 'ihp-boost-tracker' ) . '</a>';
		array_unshift( $links, $settings_link );
		return $links;
	}

	/**
	 * Sanitize and validate the tracking endpoint base URL.
	 *
	 * Enforces HTTPS only and restricts custom domains to users with
	 * `unfiltered_html` (Super Admins on Multisite) to prevent arbitrary
	 * frontend script injection or plaintext HTTP data exposure.
	 *
	 * @param string $raw_url      Candidate URL.
	 * @param bool   $check_cap    Whether to enforce unfiltered_html for custom hosts.
	 * @return string Safe HTTPS origin (scheme + host).
	 */
	private static function sanitize_endpoint_base( $raw_url, $check_cap = false ) {
		$default = IHP_BOOST_TRACKER_DEFAULT_ENDPOINT;
		$url     = trim( (string) $raw_url );
		if ( '' === $url ) {
			return $default;
		}

		$parts  = wp_parse_url( $url );
		$scheme = isset( $parts['scheme'] ) ? strtolower( (string) $parts['scheme'] ) : '';
		$host   = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';

		// Strictly require HTTPS and a valid hostname (no credentials, paths, or query strings).
		if ( 'https' !== $scheme || '' === $host || ! preg_match( '/^[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?)+$/', $host ) ) {
			return $default;
		}

		$is_official = ( 'boost.ihp.bd' === $host || '.ihp.bd' === substr( $host, -7 ) );
		if ( $check_cap && ! $is_official && ! current_user_can( 'unfiltered_html' ) ) {
			return $default;
		}

		return 'https://' . $host;
	}

	/**
	 * Return validated HTTPS endpoint base from options.
	 *
	 * @param array $opts Plugin options.
	 * @return string
	 */
	private static function get_endpoint_base( $opts ) {
		return self::sanitize_endpoint_base( isset( $opts['endpoint_base'] ) ? $opts['endpoint_base'] : '', false );
	}

	/**
	 * Retrieve plugin options with defaults.
	 *
	 * @return array
	 */
	public static function get_opts() {
		$defaults = array(
			'tracker_key'    => '',
			'api_secret'     => '',
			'endpoint_base'  => IHP_BOOST_TRACKER_DEFAULT_ENDPOINT,
			'smart_purchase' => 1,
		);
		$saved    = get_option( self::$opt_key, array() );
		$opts     = wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
		$opts['endpoint_base'] = self::sanitize_endpoint_base( $opts['endpoint_base'], false );
		return $opts;
	}

	/**
	 * Register WP Admin menu page.
	 */
	public static function add_menu() {
		add_menu_page(
			__( 'IHP Boost Tracker', 'ihp-boost-tracker' ),
			__( 'IHP Boost', 'ihp-boost-tracker' ),
			'manage_options',
			'ihp-boost-tracker',
			array( __CLASS__, 'render_page' ),
			'dashicons-chart-area',
			56
		);
	}

	/**
	 * Enqueue admin CSS and JS only on plugin settings page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 */
	public static function enqueue_admin_assets( $hook_suffix ) {
		if ( 'toplevel_page_ihp-boost-tracker' !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'ihp-boost-tracker-admin',
			IHP_BOOST_TRACKER_URL . 'assets/admin.css',
			array(),
			IHP_BOOST_TRACKER_VERSION
		);
		wp_enqueue_script(
			'ihp-boost-tracker-admin',
			IHP_BOOST_TRACKER_URL . 'assets/admin.js',
			array(),
			IHP_BOOST_TRACKER_VERSION,
			true
		);
	}

	/**
	 * Enqueue frontend server-side tracker script using wp_enqueue_script.
	 */
	public static function enqueue_frontend_tracker() {
		$opts = self::get_opts();
		if ( empty( $opts['tracker_key'] ) ) {
			return;
		}
		$base = self::get_endpoint_base( $opts );
		$src  = esc_url_raw( $base . '/t.js?k=' . rawurlencode( $opts['tracker_key'] ) );

		wp_enqueue_script(
			'ihp-boost-tracker-js',
			$src,
			array(),
			IHP_BOOST_TRACKER_VERSION,
			array(
				'strategy'  => 'async',
				'in_footer' => false,
			)
		);
	}

	/**
	 * Handle admin POST form actions with capability & nonce verification.
	 */
	public static function handle_actions() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( empty( $_POST['ihpb_action'] ) ) {
			return;
		}
		if ( empty( $_POST['_ihpb_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_ihpb_nonce'] ) ), 'ihpb_admin_act' ) ) {
			return;
		}

		$act  = sanitize_text_field( wp_unslash( $_POST['ihpb_action'] ) );
		$opts = self::get_opts();
		$base = self::get_endpoint_base( $opts );

		if ( 'wp_login' === $act ) {
			$raw_pass = '';
			if ( isset( $_POST['ihpb_pass'] ) ) {
				// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Password must not be modified by sanitize_text_field.
				$raw_pass = (string) wp_unslash( $_POST['ihpb_pass'] );
			}

			$payload = array(
				'action'      => 'login',
				'website_url' => home_url( '/' ),
				'phone'       => isset( $_POST['ihpb_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['ihpb_phone'] ) ) : '',
				'password'    => $raw_pass,
			);

			$res = wp_remote_post(
				$base . '/api/wp_connect.php',
				array(
					'timeout' => 12,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( $payload ),
				)
			);

			if ( is_wp_error( $res ) ) {
				set_transient( 'ihpb_flash_err', __( 'Connection error: ', 'ihp-boost-tracker' ) . $res->get_error_message(), 30 );
			} else {
				$body = json_decode( wp_remote_retrieve_body( $res ), true );
				if ( ! empty( $body['ok'] ) && ! empty( $body['tracker_key'] ) ) {
					$opts['tracker_key'] = sanitize_text_field( $body['tracker_key'] );
					if ( ! empty( $body['api_secret'] ) ) {
						$opts['api_secret'] = sanitize_text_field( $body['api_secret'] );
					}
					update_option( self::$opt_key, $opts );
					delete_transient( 'ihpb_live_stats' );
					$ok_msg = ! empty( $body['message'] ) ? sanitize_text_field( $body['message'] ) : __( 'Connected to IHP Boost securely!', 'ihp-boost-tracker' );
					set_transient( 'ihpb_flash_msg', $ok_msg, 30 );
				} else {
					$err_msg = ! empty( $body['error'] ) ? sanitize_text_field( $body['error'] ) : __( 'Could not connect. Please check your credentials.', 'ihp-boost-tracker' );
					set_transient( 'ihpb_flash_err', $err_msg, 30 );
				}
			}
		} elseif ( 'save_settings' === $act ) {
			$opts['tracker_key'] = isset( $_POST['tracker_key'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['tracker_key'] ) ) ) : '';
			if ( isset( $_POST['api_secret'] ) ) {
				$opts['api_secret'] = trim( sanitize_text_field( wp_unslash( $_POST['api_secret'] ) ) );
			}
			if ( isset( $_POST['endpoint_base'] ) && current_user_can( 'unfiltered_html' ) ) {
				$raw_base = trim( esc_url_raw( wp_unslash( $_POST['endpoint_base'] ) ) );
				$sanitized_base = self::sanitize_endpoint_base( $raw_base, true );
				if ( '' !== $raw_base && $sanitized_base === IHP_BOOST_TRACKER_DEFAULT_ENDPOINT && 'https://boost.ihp.bd' !== rtrim( strtolower( $raw_base ), '/' ) ) {
					set_transient( 'ihpb_flash_err', __( 'Tracking Domain must be a valid HTTPS URL (e.g. https://boost.ihp.bd). Reverted to default.', 'ihp-boost-tracker' ), 30 );
				}
				$opts['endpoint_base'] = $sanitized_base;
			} else {
				$opts['endpoint_base'] = self::get_endpoint_base( $opts );
			}
			$opts['smart_purchase'] = ! empty( $_POST['smart_purchase'] ) ? 1 : 0;
			update_option( self::$opt_key, $opts );
			delete_transient( 'ihpb_live_stats' );
			set_transient( 'ihpb_flash_msg', __( 'Settings saved successfully!', 'ihp-boost-tracker' ), 30 );
		} elseif ( 'disconnect' === $act ) {
			$opts['tracker_key'] = '';
			$opts['api_secret']  = '';
			update_option( self::$opt_key, $opts );
			delete_transient( 'ihpb_live_stats' );
			set_transient( 'ihpb_flash_msg', __( 'Account disconnected.', 'ihp-boost-tracker' ), 30 );
		} elseif ( 'refresh_stats' === $act ) {
			delete_transient( 'ihpb_live_stats' );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=ihp-boost-tracker' ) );
		exit;
	}

	/**
	 * Handle OAuth authorization callback from boost.ihp.bd.
	 */
	public static function handle_oauth_callback() {
		if ( ! is_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'ihp-boost-tracker' !== $page ) {
			return;
		}

		if ( ! empty( $_GET['ihpb_cancelled'] ) ) {
			set_transient( 'ihpb_flash_err', __( 'Connection cancelled on boost.ihp.bd.', 'ihp-boost-tracker' ), 30 );
			wp_safe_redirect( admin_url( 'admin.php?page=ihp-boost-tracker' ) );
			exit;
		}

		if ( empty( $_GET['ihpb_code'] ) || empty( $_GET['state'] ) ) {
			return;
		}

		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		$code  = sanitize_text_field( wp_unslash( $_GET['ihpb_code'] ) );

		if ( ! wp_verify_nonce( $state, 'ihpb_oauth_state' ) ) {
			set_transient( 'ihpb_flash_err', __( 'Security state check failed. Please try connecting again.', 'ihp-boost-tracker' ), 30 );
			wp_safe_redirect( admin_url( 'admin.php?page=ihp-boost-tracker' ) );
			exit;
		}

		$opts = self::get_opts();
		$base = self::get_endpoint_base( $opts );
		$res  = wp_remote_post(
			$base . '/api/wp_exchange.php',
			array(
				'timeout' => 12,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( array( 'code' => $code ) ),
			)
		);

		if ( is_wp_error( $res ) ) {
			set_transient( 'ihpb_flash_err', __( 'OAuth exchange failed: ', 'ihp-boost-tracker' ) . $res->get_error_message(), 30 );
		} else {
			$body = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( ! empty( $body['ok'] ) && ! empty( $body['tracker_key'] ) && ! empty( $body['api_secret'] ) ) {
				$opts['tracker_key'] = sanitize_text_field( $body['tracker_key'] );
				$opts['api_secret']  = sanitize_text_field( $body['api_secret'] );
				update_option( self::$opt_key, $opts );
				delete_transient( 'ihpb_live_stats' );
				set_transient( 'ihpb_flash_msg', __( 'Connected securely to boost.ihp.bd via OAuth!', 'ihp-boost-tracker' ), 30 );
			} else {
				$err_msg = ! empty( $body['error'] ) ? sanitize_text_field( $body['error'] ) : __( 'Authorization code expired. Please try again.', 'ihp-boost-tracker' );
				set_transient( 'ihpb_flash_err', $err_msg, 30 );
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=ihp-boost-tracker' ) );
		exit;
	}

	/**
	 * Fetch live read-only stats using scoped API secret.
	 *
	 * @param array $opts Plugin options.
	 * @return array|null
	 */
	private static function fetch_stats( $opts ) {
		if ( empty( $opts['tracker_key'] ) || empty( $opts['api_secret'] ) ) {
			return null;
		}
		$cached = get_transient( 'ihpb_live_stats' );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$base = self::get_endpoint_base( $opts );
		$res  = wp_remote_get(
			$base . '/api/wp_stats.php?k=' . rawurlencode( $opts['tracker_key'] ),
			array(
				'timeout' => 8,
				'headers' => array(
					'X-IHP-Secret' => $opts['api_secret'],
				),
			)
		);
		if ( is_wp_error( $res ) ) {
			return null;
		}
		$json = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( ! is_array( $json ) || empty( $json['ok'] ) ) {
			return null;
		}
		set_transient( 'ihpb_live_stats', $json, 60 );
		return $json;
	}

	/**
	 * Render admin dashboard & settings page.
	 */
	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$opts        = self::get_opts();
		$base        = self::get_endpoint_base( $opts );
		$key         = trim( (string) $opts['tracker_key'] );
		$stats       = ( '' !== $key ) ? self::fetch_stats( $opts ) : null;
		$f_msg       = get_transient( 'ihpb_flash_msg' );
		$f_err       = get_transient( 'ihpb_flash_err' );
		delete_transient( 'ihpb_flash_msg' );
		delete_transient( 'ihpb_flash_err' );

		$nonce       = wp_create_nonce( 'ihpb_admin_act' );
		$oauth_state = wp_create_nonce( 'ihpb_oauth_state' );
		$oauth_url   = add_query_arg(
			array(
				'return_url' => admin_url( 'admin.php?page=ihp-boost-tracker' ),
				'state'      => $oauth_state,
				'site'       => get_bloginfo( 'name' ),
			),
			$base . '/wp_authorize.php'
		);
		$dash_base   = $base . '/dashboard.php';
		?>
		<div class="ihpb-wrap">
			<div class="ihpb-hero">
				<div>
					<h1><?php esc_html_e( 'IHP Boost Tracker — Server-Side Meta CAPI, TikTok & GA4', 'ihp-boost-tracker' ); ?></h1>
					<div class="ihpb-sub"><?php esc_html_e( 'Zero-GTM E-Commerce Server-Side Tracking powered by boost.ihp.bd', 'ihp-boost-tracker' ); ?></div>
				</div>
				<div>
					<?php if ( '' !== $key && is_array( $stats ) ) : ?>
						<span class="ihpb-badge ihpb-b-green"><?php echo esc_html( __( 'Connected', 'ihp-boost-tracker' ) . ' • ' . strtoupper( (string) $stats['plan'] ) ); ?></span>
					<?php elseif ( '' !== $key ) : ?>
						<span class="ihpb-badge ihpb-b-blue"><?php esc_html_e( 'Tracking Active', 'ihp-boost-tracker' ); ?></span>
					<?php else : ?>
						<span class="ihpb-badge ihpb-b-warn"><?php esc_html_e( 'Not Connected', 'ihp-boost-tracker' ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( ! empty( $f_msg ) ) : ?>
				<div class="ihpb-alert ihpb-alert-ok"><?php echo esc_html( $f_msg ); ?></div>
			<?php endif; ?>
			<?php if ( ! empty( $f_err ) ) : ?>
				<div class="ihpb-alert ihpb-alert-err"><?php echo esc_html( $f_err ); ?></div>
			<?php endif; ?>

			<?php if ( '' === $key ) : ?>
				<div class="ihpb-card ihpb-card-accent">
					<h2>
						<span><?php esc_html_e( '1-Click Secure Connect (Recommended)', 'ihp-boost-tracker' ); ?></span>
						<span class="ihpb-badge ihpb-b-green"><?php esc_html_e( 'OAuth Style', 'ihp-boost-tracker' ); ?></span>
					</h2>
					<p class="ihpb-desc"><?php esc_html_e( 'Login directly on boost.ihp.bd and approve this store — your password never touches WordPress, and you can revoke access anytime.', 'ihp-boost-tracker' ); ?></p>
					<div class="ihpb-btn-row">
						<a href="<?php echo esc_url( $oauth_url ); ?>" class="ihpb-btn ihpb-btn-green"><?php esc_html_e( 'Connect with boost.ihp.bd', 'ihp-boost-tracker' ); ?></a>
						<a href="<?php echo esc_url( $base . '/auth.php?mode=register' ); ?>" target="_blank" rel="noopener noreferrer" class="ihpb-btn ihpb-btn-outline"><?php esc_html_e( 'Create Free Account on boost.ihp.bd', 'ihp-boost-tracker' ); ?></a>
					</div>
				</div>

				<div class="ihpb-grid-2">
					<div class="ihpb-card">
						<h2>
							<span><?php esc_html_e( 'Connect with API Key', 'ihp-boost-tracker' ); ?></span>
							<span class="ihpb-badge ihpb-b-blue"><?php esc_html_e( 'Direct Key', 'ihp-boost-tracker' ); ?></span>
						</h2>
						<p class="ihpb-desc"><?php esc_html_e( 'Copy your Tracker Key & scoped WordPress API Key from boost.ihp.bd Settings and paste below:', 'ihp-boost-tracker' ); ?></p>
						<form method="post">
							<input type="hidden" name="_ihpb_nonce" value="<?php echo esc_attr( $nonce ); ?>">
							<input type="hidden" name="ihpb_action" value="save_settings">
							<div class="ihpb-field">
								<label for="ihpb_tkey"><?php esc_html_e( 'Tracker Key *', 'ihp-boost-tracker' ); ?></label>
								<input type="text" id="ihpb_tkey" name="tracker_key" placeholder="bs_ihp_xxxxxxxxxx" required>
							</div>
							<div class="ihpb-field">
								<label for="ihpb_asec"><?php esc_html_e( 'WordPress API Key (for Live Reports)', 'ihp-boost-tracker' ); ?></label>
								<input type="password" id="ihpb_asec" name="api_secret" placeholder="<?php esc_attr_e( 'Paste scoped API Key from Settings', 'ihp-boost-tracker' ); ?>">
							</div>
							<input type="hidden" name="smart_purchase" value="1">
							<button type="submit" class="ihpb-btn ihpb-btn-dark ihpb-btn-full"><?php esc_html_e( 'Save API Key & Connect', 'ihp-boost-tracker' ); ?></button>
						</form>
					</div>

					<div class="ihpb-card">
						<h2>
							<span><?php esc_html_e( 'Login with boost.ihp.bd Account', 'ihp-boost-tracker' ); ?></span>
							<span class="ihpb-badge ihpb-b-gray"><?php esc_html_e( 'Phone + Pass', 'ihp-boost-tracker' ); ?></span>
						</h2>
						<p class="ihpb-desc"><?php esc_html_e( 'Or sign in with your boost.ihp.bd phone & password to fetch your scoped API key automatically:', 'ihp-boost-tracker' ); ?></p>
						<form method="post">
							<input type="hidden" name="_ihpb_nonce" value="<?php echo esc_attr( $nonce ); ?>">
							<input type="hidden" name="ihpb_action" value="wp_login">
							<div class="ihpb-field">
								<label for="ihpb_login_phone"><?php esc_html_e( 'Phone Number *', 'ihp-boost-tracker' ); ?></label>
								<input type="text" id="ihpb_login_phone" name="ihpb_phone" placeholder="01XXXXXXXXX" required>
							</div>
							<div class="ihpb-field">
								<label for="ihpb_login_pass"><?php esc_html_e( 'Password *', 'ihp-boost-tracker' ); ?></label>
								<input type="password" id="ihpb_login_pass" name="ihpb_pass" required>
							</div>
							<button type="submit" class="ihpb-btn ihpb-btn-outline ihpb-btn-full"><?php esc_html_e( 'Login & Auto-Connect', 'ihp-boost-tracker' ); ?></button>
						</form>
					</div>
				</div>

			<?php else : ?>
				<?php
				if ( is_array( $stats ) ) :
					$month_used  = (int) ( $stats['month_used'] ?? 0 );
					$month_limit = max( 1, (int) ( $stats['month_limit'] ?? 500 ) );
					$pct         = min( 100, round( ( $month_used / $month_limit ) * 100, 1 ) );
					?>
					<div class="ihpb-card">
						<h2>
							<span><?php echo esc_html( __( 'Live Report', 'ihp-boost-tracker' ) . ' — ' . (string) ( $stats['business_name'] ?? '' ) ); ?></span>
							<form method="post">
								<input type="hidden" name="_ihpb_nonce" value="<?php echo esc_attr( $nonce ); ?>">
								<input type="hidden" name="ihpb_action" value="refresh_stats">
								<button type="submit" class="ihpb-btn ihpb-btn-outline ihpb-btn-sm"><?php esc_html_e( 'Refresh', 'ihp-boost-tracker' ); ?></button>
							</form>
						</h2>

						<div class="ihpb-grid-4">
							<div class="ihpb-kpi">
								<div class="ihpb-kpi-lbl"><?php esc_html_e( 'Live Visitors (5m)', 'ihp-boost-tracker' ); ?></div>
								<div class="ihpb-kpi-val"><?php echo esc_html( number_format_i18n( (int) ( $stats['live_visitors'] ?? 0 ) ) ); ?></div>
								<div class="ihpb-kpi-sub"><?php esc_html_e( 'Active Now', 'ihp-boost-tracker' ); ?></div>
							</div>
							<div class="ihpb-kpi">
								<div class="ihpb-kpi-lbl"><?php esc_html_e( 'Total Events', 'ihp-boost-tracker' ); ?></div>
								<div class="ihpb-kpi-val"><?php echo esc_html( number_format_i18n( (int) ( $stats['total_events'] ?? 0 ) ) ); ?></div>
								<div class="ihpb-kpi-sub"><?php echo esc_html( __( 'Today: +', 'ihp-boost-tracker' ) . number_format_i18n( (int) ( $stats['today_events'] ?? 0 ) ) ); ?></div>
							</div>
							<div class="ihpb-kpi">
								<div class="ihpb-kpi-lbl"><?php esc_html_e( 'Meta CAPI Sent', 'ihp-boost-tracker' ); ?></div>
								<div class="ihpb-kpi-val"><?php echo esc_html( number_format_i18n( (int) ( $stats['capi_delivered'] ?? 0 ) ) ); ?></div>
								<div class="ihpb-kpi-sub"><?php echo ! empty( $stats['meta_connected'] ) ? esc_html__( 'Pixel Connected', 'ihp-boost-tracker' ) : esc_html__( 'Setup Pixel in Dashboard', 'ihp-boost-tracker' ); ?></div>
							</div>
							<div class="ihpb-kpi">
								<div class="ihpb-kpi-lbl"><?php esc_html_e( 'Verified Orders', 'ihp-boost-tracker' ); ?></div>
								<div class="ihpb-kpi-val"><?php echo esc_html( number_format_i18n( (int) ( $stats['verified_orders'] ?? 0 ) ) ); ?></div>
								<div class="ihpb-kpi-sub"><?php echo esc_html( (string) ( $stats['currency'] ?? 'BDT' ) . ' ' . number_format_i18n( (float) ( $stats['revenue'] ?? 0 ), 0 ) ); ?></div>
							</div>
						</div>

						<div class="ihpb-field">
							<div class="ihpb-prog-head">
								<span>
									<?php
									$plan_lbl = strtoupper( (string) ( $stats['plan'] ?? 'free' ) );
									$exp_str  = ! empty( $stats['plan_expires'] ) ? ' • ' . __( 'Exp:', 'ihp-boost-tracker' ) . ' ' . (string) $stats['plan_expires'] : '';
									echo esc_html( __( 'Monthly Quota', 'ihp-boost-tracker' ) . ' (' . $plan_lbl . $exp_str . ')' );
									?>
								</span>
								<span><?php echo esc_html( number_format_i18n( $month_used ) . ' / ' . number_format_i18n( $month_limit ) . ' (' . $pct . '%)' ); ?></span>
							</div>
							<div class="ihpb-prog"><span style="width:<?php echo esc_attr( (string) max( 2, (float) $pct ) ); ?>%;"></span></div>
						</div>

						<div class="ihpb-btn-row ihpb-field">
							<a href="<?php echo esc_url( $dash_base . '?tab=settings' ); ?>" target="_blank" rel="noopener noreferrer" class="ihpb-btn ihpb-btn-dark"><?php esc_html_e( 'Setup Meta / TikTok / GA4', 'ihp-boost-tracker' ); ?></a>
							<a href="<?php echo esc_url( $dash_base . '?tab=overview' ); ?>" target="_blank" rel="noopener noreferrer" class="ihpb-btn ihpb-btn-outline"><?php esc_html_e( 'Open Full Dashboard', 'ihp-boost-tracker' ); ?></a>
							<a href="<?php echo esc_url( $base . '/tutorial' ); ?>" target="_blank" rel="noopener noreferrer" class="ihpb-btn ihpb-btn-outline"><?php esc_html_e( 'Setup Guide', 'ihp-boost-tracker' ); ?></a>
						</div>

						<?php if ( ! empty( $stats['recent_events'] ) && is_array( $stats['recent_events'] ) ) : ?>
							<p class="ihpb-kpi-lbl"><?php esc_html_e( 'Recent Live Events (EMQ):', 'ihp-boost-tracker' ); ?></p>
							<?php foreach ( $stats['recent_events'] as $re ) : ?>
								<div class="ihpb-ev-row">
									<div>
										<span class="ihpb-badge ihpb-b-blue"><?php echo esc_html( (string) ( $re['event_name'] ?? '' ) ); ?></span>
										<strong><?php echo esc_html( ! empty( $re['product_name'] ) ? (string) $re['product_name'] : '-' ); ?></strong>
										<span><?php echo esc_html( ( ! empty( $re['traffic_source'] ) ? (string) $re['traffic_source'] : 'Direct' ) . ' • ' . ( ! empty( $re['city'] ) ? (string) $re['city'] : ( ! empty( $re['country'] ) ? (string) $re['country'] : 'BD' ) ) ); ?></span>
									</div>
									<div>
										<span class="ihpb-badge ihpb-b-green"><?php echo esc_html( 'EMQ ' . number_format_i18n( (float) ( $re['emq_score'] ?? 0 ), 1 ) . '/10' ); ?></span>
										<?php if ( ! empty( $re['capi_sent'] ) ) : ?>
											<span class="ihpb-badge ihpb-b-gray"><?php esc_html_e( 'CAPI Sent', 'ihp-boost-tracker' ); ?></span>
										<?php endif; ?>
									</div>
								</div>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>

					<div id="ihpb_billing_card" class="ihpb-card ihpb-card-accent" data-dash-base="<?php echo esc_url( $dash_base ); ?>">
						<h2>
							<span><?php esc_html_e( 'Select Package & Pay', 'ihp-boost-tracker' ); ?></span>
							<span class="ihpb-badge ihpb-b-green"><?php esc_html_e( 'Instant Activation', 'ihp-boost-tracker' ); ?></span>
						</h2>
						<p class="ihpb-desc"><?php esc_html_e( 'Choose your package & billing period below, then complete payment securely on boost.ihp.bd via SSLCommerz or PayPal.', 'ihp-boost-tracker' ); ?></p>
						<div class="ihpb-grid-2 ihpb-field">
							<div class="ihpb-field">
								<label for="ihpb_pkg_sel"><?php esc_html_e( 'Choose Package', 'ihp-boost-tracker' ); ?></label>
								<select id="ihpb_pkg_sel">
									<option value="basic"><?php esc_html_e( 'Basic — BDT 100/mo or $1/mo (15,000 events, Smart CAPI)', 'ihp-boost-tracker' ); ?></option>
									<option value="pro" selected><?php esc_html_e( 'Pro — BDT 499/mo or $9/mo (200k+ events, TikTok, GA4, Custom Domain)', 'ihp-boost-tracker' ); ?></option>
								</select>
							</div>
							<div class="ihpb-field">
								<label for="ihpb_mon_sel"><?php esc_html_e( 'Billing Period', 'ihp-boost-tracker' ); ?></label>
								<select id="ihpb_mon_sel">
									<option value="1" selected><?php esc_html_e( '1 Month (Monthly)', 'ihp-boost-tracker' ); ?></option>
									<option value="12"><?php esc_html_e( '1 Year (2 Months Free)', 'ihp-boost-tracker' ); ?></option>
								</select>
							</div>
						</div>
						<div class="ihpb-btn-row">
							<a id="ihpb_pay_bd" href="<?php echo esc_url( $dash_base . '?tab=billing&lang=bn&plan=pro&months=1' ); ?>" target="_blank" rel="noopener noreferrer" class="ihpb-btn ihpb-btn-green"><?php esc_html_e( 'Pay with bKash / Nagad / Card (SSLCommerz)', 'ihp-boost-tracker' ); ?></a>
							<a id="ihpb_pay_pp" href="<?php echo esc_url( $dash_base . '?tab=billing&lang=en&plan=pro&months=1' ); ?>" target="_blank" rel="noopener noreferrer" class="ihpb-btn ihpb-btn-blue"><?php esc_html_e( 'Pay with PayPal / Int\'l Card', 'ihp-boost-tracker' ); ?></a>
						</div>
					</div>
				<?php elseif ( empty( $opts['api_secret'] ) ) : ?>
					<div class="ihpb-card ihpb-card-warn">
						<h2><span><?php esc_html_e( 'Connect API Key to View Live Reports', 'ihp-boost-tracker' ); ?></span></h2>
						<p class="ihpb-desc"><?php esc_html_e( 'Your website tracking is ACTIVE. Authorize via boost.ihp.bd or paste your scoped WordPress API Key below to view Live Reports.', 'ihp-boost-tracker' ); ?></p>
						<div class="ihpb-btn-row">
							<a href="<?php echo esc_url( $oauth_url ); ?>" class="ihpb-btn ihpb-btn-green"><?php esc_html_e( 'Authorize via boost.ihp.bd', 'ihp-boost-tracker' ); ?></a>
							<a href="<?php echo esc_url( $dash_base . '?tab=settings' ); ?>" target="_blank" rel="noopener noreferrer" class="ihpb-btn ihpb-btn-outline"><?php esc_html_e( 'Get API Key from Settings', 'ihp-boost-tracker' ); ?></a>
						</div>
					</div>
				<?php endif; ?>

				<div class="ihpb-card">
					<h2><span><?php esc_html_e( 'Tracker Settings', 'ihp-boost-tracker' ); ?></span></h2>
					<form method="post">
						<input type="hidden" name="_ihpb_nonce" value="<?php echo esc_attr( $nonce ); ?>">
						<input type="hidden" name="ihpb_action" value="save_settings">
						<div class="ihpb-grid-2">
							<div class="ihpb-field">
								<label for="ihpb_set_tkey"><?php esc_html_e( 'Tracker Key', 'ihp-boost-tracker' ); ?></label>
								<input type="text" id="ihpb_set_tkey" name="tracker_key" value="<?php echo esc_attr( $key ); ?>" required>
							</div>
							<div class="ihpb-field">
								<label for="ihpb_set_asec"><?php esc_html_e( 'WordPress API Key (Scoped Read-Only)', 'ihp-boost-tracker' ); ?></label>
								<input type="password" id="ihpb_set_asec" name="api_secret" value="<?php echo esc_attr( (string) $opts['api_secret'] ); ?>" placeholder="<?php esc_attr_e( 'Paste API Key from boost.ihp.bd Settings', 'ihp-boost-tracker' ); ?>">
							</div>
						</div>
						<div class="ihpb-field">
							<label for="ihpb_set_base"><?php esc_html_e( 'Tracking Domain (HTTPS only)', 'ihp-boost-tracker' ); ?></label>
							<?php if ( current_user_can( 'unfiltered_html' ) ) : ?>
								<input type="url" id="ihpb_set_base" name="endpoint_base" value="<?php echo esc_attr( $base ); ?>" placeholder="https://boost.ihp.bd" pattern="https://.*">
							<?php else : ?>
								<input type="url" id="ihpb_set_base" value="<?php echo esc_attr( $base ); ?>" readonly disabled>
								<p class="description"><?php esc_html_e( 'Custom HTTPS tracking domains can only be modified by Super Administrators.', 'ihp-boost-tracker' ); ?></p>
							<?php endif; ?>
						</div>
						<div class="ihpb-field">
							<label class="ihpb-check-lbl">
								<input type="checkbox" name="smart_purchase" value="1" <?php checked( 1, (int) $opts['smart_purchase'] ); ?>>
								<span><?php esc_html_e( 'Smart Purchase CAPI (Anti-Fake-Order): Send Lead on Thank You page, and fire verified Purchase only when order is marked Processing or Completed.', 'ihp-boost-tracker' ); ?></span>
							</label>
						</div>
						<div class="ihpb-btn-row">
							<button type="submit" class="ihpb-btn ihpb-btn-green"><?php esc_html_e( 'Save Settings', 'ihp-boost-tracker' ); ?></button>
						</div>
					</form>
					<form id="ihpb_disconnect_form" method="post" data-confirm="<?php esc_attr_e( 'Disconnect IHP Boost account from this site?', 'ihp-boost-tracker' ); ?>">
						<input type="hidden" name="_ihpb_nonce" value="<?php echo esc_attr( $nonce ); ?>">
						<input type="hidden" name="ihpb_action" value="disconnect">
						<p><button type="submit" class="ihpb-btn ihpb-btn-outline ihpb-btn-danger"><?php esc_html_e( 'Disconnect Account', 'ihp-boost-tracker' ); ?></button></p>
					</form>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Send non-blocking server-side event to boost.ihp.bd.
	 *
	 * @param string $event_name Standard event name.
	 * @param array  $extra      Additional event fields.
	 */
	private static function send_server_event( $event_name, $extra = array() ) {
		$opts = self::get_opts();
		if ( empty( $opts['tracker_key'] ) ) {
			return;
		}
		$base = self::get_endpoint_base( $opts );

		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$url  = esc_url_raw( ( is_ssl() ? 'https://' : 'http://' ) . $host . $uri );

		$payload = array_merge(
			array(
				'k'        => $opts['tracker_key'],
				'event'    => $event_name,
				'url'      => $url,
				'ref'      => wp_get_referer() ? esc_url_raw( wp_get_referer() ) : '',
				'fbp'      => isset( $_COOKIE['_fbp'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['_fbp'] ) ) : '',
				'fbc'      => isset( $_COOKIE['_fbc'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['_fbc'] ) ) : '',
				'currency' => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'BDT',
				'event_id' => 'wc_' . strtolower( $event_name ) . '_' . wp_generate_password( 10, false ),
			),
			$extra
		);

		wp_remote_post(
			$base . '/api/event.php',
			array(
				'timeout'  => 2,
				'blocking' => false,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( $payload ),
			)
		);
	}

	/**
	 * Track WooCommerce ViewContent event.
	 */
	public static function track_view_content() {
		global $product;
		if ( ! $product || ! is_a( $product, 'WC_Product' ) ) {
			return;
		}
		self::send_server_event(
			'ViewContent',
			array(
				'product' => $product->get_name(),
				'value'   => (float) $product->get_price(),
			)
		);
	}

	/**
	 * Track WooCommerce AddToCart event.
	 *
	 * @param string $cart_item_key  Cart item key.
	 * @param int    $product_id     Product ID.
	 * @param int    $quantity       Quantity added.
	 * @param int    $variation_id   Variation ID.
	 * @param array  $variation      Variation attributes.
	 * @param array  $cart_item_data Cart item metadata.
	 */
	public static function track_add_to_cart( $cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data ) {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return;
		}
		$prod = wc_get_product( $variation_id ? $variation_id : $product_id );
		if ( ! $prod ) {
			return;
		}
		self::send_server_event(
			'AddToCart',
			array(
				'product' => $prod->get_name(),
				'value'   => (float) $prod->get_price() * max( 1, (int) $quantity ),
			)
		);
	}

	/**
	 * Track WooCommerce InitiateCheckout event.
	 */
	public static function track_initiate_checkout() {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		self::send_server_event(
			'InitiateCheckout',
			array(
				'value'   => (float) WC()->cart->get_total( 'edit' ),
				'product' => 'Checkout (' . (int) WC()->cart->get_cart_contents_count() . ' items)',
			)
		);
	}

	/**
	 * Track WooCommerce Thank You page event (HPOS compatible).
	 *
	 * @param int $order_id Order ID.
	 */
	public static function track_thankyou_order( $order_id ) {
		if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_ihp_boost_ty_sent' ) ) {
			return;
		}

		$opts  = self::get_opts();
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_name();
		}
		$ev = ! empty( $opts['smart_purchase'] ) ? 'Lead' : 'Purchase';

		self::send_server_event(
			$ev,
			array(
				'event_id' => 'wc_ord_' . $order_id . '_' . strtolower( $ev ),
				'order_id' => (string) $order_id,
				'value'    => (float) $order->get_total(),
				'product'  => implode( ', ', array_slice( $items, 0, 3 ) ),
				'name'     => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'phone'    => $order->get_billing_phone(),
				'email'    => $order->get_billing_email(),
				'district' => $order->get_billing_city() ? $order->get_billing_city() : $order->get_billing_state(),
				'address'  => $order->get_billing_address_1(),
				'verified' => empty( $opts['smart_purchase'] ) ? 1 : 0,
			)
		);

		$order->update_meta_data( '_ihp_boost_ty_sent', '1' );
		$order->save();
	}

	/**
	 * Track WooCommerce verified order on Processing / Completed (HPOS compatible).
	 *
	 * @param int $order_id Order ID.
	 */
	public static function track_confirmed_order( $order_id ) {
		if ( ! $order_id || ! function_exists( 'wc_get_order' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || $order->get_meta( '_ihp_boost_purchase_sent' ) ) {
			return;
		}

		$items = array();
		foreach ( $order->get_items() as $item ) {
			$items[] = $item->get_name();
		}

		self::send_server_event(
			'Purchase',
			array(
				'event_id' => 'wc_ord_' . $order_id . '_purchase',
				'order_id' => (string) $order_id,
				'value'    => (float) $order->get_total(),
				'product'  => implode( ', ', array_slice( $items, 0, 3 ) ),
				'name'     => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
				'phone'    => $order->get_billing_phone(),
				'email'    => $order->get_billing_email(),
				'district' => $order->get_billing_city() ? $order->get_billing_city() : $order->get_billing_state(),
				'address'  => $order->get_billing_address_1(),
				'verified' => 1,
			)
		);

		$order->update_meta_data( '_ihp_boost_purchase_sent', '1' );
		$order->save();
	}
}

add_action( 'plugins_loaded', array( 'IHP_Boost_Tracker', 'init' ) );
