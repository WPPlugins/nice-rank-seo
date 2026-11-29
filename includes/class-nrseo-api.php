<?php
/**
 * Talks to the Nice Rank app. Every call after pairing carries the site id and site key.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Api {

	/** The Nice Rank app address. Set NICE_RANK_APP_URL in wp-config.php to point at staging. */
	public static function app_url() {
		$url = defined( 'NICE_RANK_APP_URL' ) ? NICE_RANK_APP_URL : 'https://app.nicerankmarketing.com';
		return untrailingslashit( (string) apply_filters( 'nrseo_app_url', $url ) );
	}

	/** Only https, except a local address used for testing. */
	private static function url_allowed( $url ) {
		$parts = wp_parse_url( $url );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		if ( 'https' === $parts['scheme'] ) {
			return true;
		}
		return 'http' === $parts['scheme'] && in_array( $parts['host'], array( 'localhost', '127.0.0.1' ), true );
	}

	/**
	 * @param string     $method GET or POST.
	 * @param string     $path   Path starting with /api/public/wp/.
	 * @param array|null $body   JSON body.
	 * @param bool       $signed Whether to send the site id and key.
	 * @return array|WP_Error Decoded reply, or an error whose data holds 'status', 'code' and 'retry_after'.
	 */
	public static function request( $method, $path, $body = null, $signed = true ) {
		$url = self::app_url() . $path;
		if ( ! self::url_allowed( $url ) ) {
			return new WP_Error( 'nrseo_bad_url', __( 'The Nice Rank address is not valid.', 'nice-rank-seo' ), array( 'status' => 0 ) );
		}
		$headers = array(
			'Accept'       => 'application/json',
			'Content-Type' => 'application/json',
		);
		if ( $signed ) {
			$conn = NRSEO_Connect::connection();
			if ( empty( $conn['site_id'] ) || empty( $conn['site_key'] ) ) {
				return new WP_Error( 'nrseo_not_connected', __( 'This site is not connected to Nice Rank.', 'nice-rank-seo' ), array( 'status' => 0 ) );
			}
			$headers['X-NiceRank-Site'] = $conn['site_id'];
			$headers['X-NiceRank-Key']  = $conn['site_key'];
		}
		$args = array(
			'method'      => $method,
			'timeout'     => 15,
			'redirection' => 0,
			'headers'     => $headers,
			'user-agent'  => 'NiceRankConnect/' . NRSEO_VERSION,
		);
		if ( null !== $body ) {
			$args['body'] = wp_json_encode( $body );
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'nrseo_unreachable', __( 'Could not reach Nice Rank.', 'nice-rank-seo' ), array( 'status' => 0 ) );
		}
		$status = (int) wp_remote_retrieve_response_code( $res );
		$data   = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $status >= 200 && $status < 300 && is_array( $data ) ) {
			return $data;
		}
		if ( 401 === $status && $signed ) {
			NRSEO_Connect::mark_needs_reconnect();
		}
		return new WP_Error(
			'nrseo_http',
			self::plain_error( $status ),
			array(
				'status'      => $status,
				'code'        => is_array( $data ) && isset( $data['error'] ) ? sanitize_key( $data['error'] ) : '',
				'retry_after' => (int) wp_remote_retrieve_header( $res, 'retry-after' ),
			)
		);
	}

	public static function plain_error( $status ) {
		if ( 401 === $status ) {
			return __( 'This site needs reconnecting to Nice Rank.', 'nice-rank-seo' );
		}
		if ( 429 === $status ) {
			return __( 'Nice Rank is busy. This will be tried again.', 'nice-rank-seo' );
		}
		if ( $status >= 500 ) {
			return __( 'Nice Rank is unavailable right now. This will be tried again.', 'nice-rank-seo' );
		}
		/* translators: %d: HTTP status code */
		return sprintf( __( 'Nice Rank did not accept the request (code %d).', 'nice-rank-seo' ), $status );
	}
}
