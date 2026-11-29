<?php
/**
 * Pairing with a Nice Rank client: pop-up flow, pasted code fallback, and disconnect.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Connect {

	const OPTION = 'nrseo_connection';

	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'handle_popup_return' ) );
		add_action( 'admin_post_nrseo_pair_code', array( __CLASS__, 'handle_pair_code' ) );
		add_action( 'admin_post_nrseo_disconnect', array( __CLASS__, 'handle_disconnect' ) );
		add_action( 'wp_ajax_nrseo_status', array( __CLASS__, 'ajax_status' ) );
	}

	public static function connection() {
		$c = get_option( self::OPTION, array() );
		return is_array( $c ) ? $c : array();
	}

	public static function is_connected() {
		$c = self::connection();
		return ! empty( $c['site_id'] ) && ! empty( $c['site_key'] ) && 'connected' === ( $c['status'] ?? '' );
	}

	public static function needs_reconnect() {
		$c = self::connection();
		return ! empty( $c['site_id'] ) && 'reconnect' === ( $c['status'] ?? '' );
	}

	public static function mark_needs_reconnect() {
		$c = self::connection();
		if ( ! empty( $c['site_id'] ) && 'reconnect' !== ( $c['status'] ?? '' ) ) {
			$c['status'] = 'reconnect';
			update_option( self::OPTION, $c, false );
		}
	}

	/** The address the pop-up opens. A fresh state is stored for this user and checked on return. */
	public static function popup_url() {
		$state    = wp_generate_password( 32, false );
		$verifier = wp_generate_password( 48, false );
		update_user_meta(
			get_current_user_id(),
			'nrseo_pair_state',
			array(
				'hash'     => wp_hash( $state ),
				'verifier' => $verifier,
				'expires'  => time() + 20 * MINUTE_IN_SECONDS,
			)
		);
		return add_query_arg(
			array(
				'site'      => rawurlencode( untrailingslashit( home_url() ) ),
				'return'    => rawurlencode( admin_url( 'admin.php?page=nice-rank&nrseo_return=1' ) ),
				'state'     => $state,
				// Nice Rank keeps this hash with the code; only this site holds the value that matches it.
				'challenge' => hash( 'sha256', $verifier ),
			),
			NRSEO_Api::app_url() . '/connect/wordpress'
		);
	}

	/** Runs inside the pop-up when Nice Rank sends the person back with a one-time code. */
	public static function handle_popup_return() {
		if ( empty( $_GET['nrseo_return'] ) || empty( $_GET['page'] ) || 'nice-rank' !== $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to connect this site.', 'nice-rank-seo' ) );
		}
		$code   = isset( $_GET['nrc_code'] ) ? sanitize_text_field( wp_unslash( $_GET['nrc_code'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$state  = isset( $_GET['nrc_state'] ) ? sanitize_text_field( wp_unslash( $_GET['nrc_state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$stored = get_user_meta( get_current_user_id(), 'nrseo_pair_state', true );
		delete_user_meta( get_current_user_id(), 'nrseo_pair_state' );
		// The state stands in for a nonce: it was made for this user when the pop-up opened.
		$valid = is_array( $stored ) && '' !== $state && ! empty( $stored['hash'] ) && hash_equals( $stored['hash'], wp_hash( $state ) ) && time() < (int) $stored['expires'];
		if ( ! $valid || '' === $code ) {
			self::render_popup_result( false, __( 'That link has expired. Close this window and press Connect again.', 'nice-rank-seo' ) );
		}
		$result = self::pair( $code, (string) ( $stored['verifier'] ?? '' ) );
		if ( is_wp_error( $result ) ) {
			self::render_popup_result( false, $result->get_error_message() );
		}
		self::render_popup_result( true, __( 'Connected. You can close this window.', 'nice-rank-seo' ) );
	}

	private static function render_popup_result( $ok, $message ) {
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		wp_enqueue_style( 'nrseo-popup', NRSEO_URL . 'assets/popup.css', array(), NRSEO_VERSION );
		wp_enqueue_script( 'nrseo-popup', NRSEO_URL . 'assets/popup.js', array(), NRSEO_VERSION, true );
		echo '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . esc_html__( 'Nice Rank', 'nice-rank-seo' ) . '</title>';
		wp_print_styles( 'nrseo-popup' );
		// The script reads data-ok to tell the window that opened this one how it went, and to close this one.
		echo '</head><body class="nrseo-popup" data-ok="' . ( $ok ? '1' : '0' ) . '">';
		echo '<p class="nrseo-popup-message">' . esc_html( $message ) . '</p>';
		echo '<p><button type="button" class="nrseo-popup-close">' . esc_html__( 'Close', 'nice-rank-seo' ) . '</button></p>';
		wp_print_scripts( 'nrseo-popup' );
		echo '</body></html>';
		exit;
	}

	/** Pasted code fallback, for when the pop-up is blocked. */
	public static function handle_pair_code() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to connect this site.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_pair_code' );
		$code   = isset( $_POST['nrseo_code'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_code'] ) ) : '';
		$result = '' === $code ? new WP_Error( 'nrseo_code', __( 'Enter the pairing code from Nice Rank.', 'nice-rank-seo' ) ) : self::pair( $code );
		if ( is_wp_error( $result ) ) {
			set_transient( 'nrseo_notice_' . get_current_user_id(), array( 'error', $result->get_error_message() ), 60 );
		} else {
			set_transient( 'nrseo_notice_' . get_current_user_id(), array( 'success', __( 'Connected to Nice Rank.', 'nice-rank-seo' ) ), 60 );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-setup' ) );
		exit;
	}

	/**
	 * Swaps the one-time code for a site key. No WordPress password is created or sent, and Nice Rank never
	 * calls back into this site. In the pop-up flow the verifier proves the code is being used by the site
	 * that asked for it; a pasted code has no verifier and relies on being short-lived, single-use and tied
	 * to this site's address.
	 */
	public static function pair( $code, $verifier = '' ) {
		$reply = NRSEO_Api::request(
			'POST',
			'/api/public/wp/pair',
			array(
				'code'           => $code,
				'verifier'       => $verifier,
				'site_url'       => untrailingslashit( home_url() ),
				'plugin_version' => NRSEO_VERSION,
				'wp_version'     => get_bloginfo( 'version' ),
			),
			false
		);
		if ( is_wp_error( $reply ) || empty( $reply['site_id'] ) || empty( $reply['site_key'] ) ) {
			$err_code = is_wp_error( $reply ) ? ( $reply->get_error_data()['code'] ?? '' ) : '';
			return new WP_Error( 'nrseo_pair', self::pair_error( $err_code, is_wp_error( $reply ) ? $reply->get_error_message() : '' ) );
		}
		update_option(
			self::OPTION,
			array(
				'site_id'      => sanitize_text_field( $reply['site_id'] ),
				'site_key'     => sanitize_text_field( $reply['site_key'] ),
				'client_name'  => sanitize_text_field( $reply['client_name'] ?? '' ),
				'status'       => 'connected',
				'user_id'      => get_current_user_id(),
				'connected_at' => time(),
			),
			false
		);
		$settings = nrseo_settings();
		if ( ! empty( $settings['standalone'] ) ) {
			$settings['standalone'] = 0;
			update_option( 'nrseo_settings', $settings );
		}
		// Send anything that was waiting, and report site health straight away.
		wp_schedule_single_event( time(), 'nrseo_sync_leads' );
		NRSEO_Heartbeat::send();
		return true;
	}

	private static function pair_error( $code, $fallback ) {
		$map = array(
			'code_invalid'     => __( 'That code is not valid or has expired. Create a new one in Nice Rank.', 'nice-rank-seo' ),
			'site_mismatch'    => __( 'That code was made for a different site address.', 'nice-rank-seo' ),
			'not_allowed'      => __( 'Your Nice Rank account is not allowed to connect a site for that client.', 'nice-rank-seo' ),
		);
		if ( isset( $map[ $code ] ) ) {
			return $map[ $code ];
		}
		return $fallback ? $fallback : __( 'Could not connect to Nice Rank. Try again.', 'nice-rank-seo' );
	}

	public static function handle_disconnect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to disconnect this site.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_disconnect' );
		self::disconnect();
		set_transient( 'nrseo_notice_' . get_current_user_id(), array( 'success', __( 'Disconnected from Nice Rank. Leads stay saved on this site.', 'nice-rank-seo' ) ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-setup' ) );
		exit;
	}

	/** Tells Nice Rank (best effort) and forgets the key. */
	public static function disconnect() {
		$c = self::connection();
		if ( ! empty( $c['site_id'] ) && ! empty( $c['site_key'] ) ) {
			NRSEO_Api::request( 'POST', '/api/public/wp/disconnect', array() );
		}
		delete_option( self::OPTION );
		delete_option( 'nrseo_pages_cache' );
		delete_option( 'nrseo_heartbeat' );
	}

	/** The opener page polls this while the pop-up is open. */
	public static function ajax_status() {
		check_ajax_referer( 'nrseo_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( null, 403 );
		}
		wp_send_json_success( array( 'connected' => self::is_connected() ) );
	}
}
