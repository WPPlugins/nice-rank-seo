<?php
/**
 * Site health: gathered for the Overview page and reported to Nice Rank once a day.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Heartbeat {

	public static function init() {
		add_action( 'nrseo_daily', array( __CLASS__, 'send' ) );
	}

	public static function facts() {
		$counts = array();
		foreach ( array( 'post', 'page' ) as $type ) {
			$c               = wp_count_posts( $type );
			$counts[ $type ] = isset( $c->publish ) ? (int) $c->publish : 0;
		}
		return array(
			'wp_version'            => get_bloginfo( 'version' ),
			'php_version'           => PHP_VERSION,
			'plugin_version'        => NRSEO_VERSION,
			'https'                 => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
			'search_engines_blocked' => '0' === (string) get_option( 'blog_public' ),
			'seo_plugin'            => NRSEO_Seo::provider(),
			'permalinks'            => '' === (string) get_option( 'permalink_structure' ) ? 'plain' : 'pretty',
			'counts'                => $counts,
		);
	}

	public static function last() {
		$h = get_option( 'nrseo_heartbeat', array() );
		return is_array( $h ) ? $h : array();
	}

	public static function send() {
		if ( ! NRSEO_Connect::is_connected() ) {
			return false;
		}
		$reply = NRSEO_Api::request( 'POST', '/api/public/wp/heartbeat', self::facts() );
		$ok    = ! is_wp_error( $reply );
		$last  = self::last();
		update_option(
			'nrseo_heartbeat',
			array(
				'tried' => time(),
				'ok'    => $ok,
				'sent'  => $ok ? time() : (int) ( $last['sent'] ?? 0 ),
			),
			false
		);
		if ( $ok && ! empty( $reply['client_name'] ) ) {
			$c = NRSEO_Connect::connection();
			if ( ( $c['client_name'] ?? '' ) !== $reply['client_name'] ) {
				$c['client_name'] = sanitize_text_field( $reply['client_name'] );
				update_option( NRSEO_Connect::OPTION, $c, false );
			}
		}
		return $ok;
	}
}
