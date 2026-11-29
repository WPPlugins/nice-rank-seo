<?php
/**
 * SEO pages: reads and writes search titles and descriptions (through the installed SEO plugin when there is one),
 * scans each page for things to fix, and fetches clicks and positions from Nice Rank.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Seo {

	const TITLE_MIN = 30;
	const TITLE_MAX = 60;
	const DESC_MIN  = 70;
	const DESC_MAX  = 160;
	const THIN      = 300;

	public static function init() {
		add_action( 'save_post', array( __CLASS__, 'on_save_post' ), 20, 2 );
		add_action( 'deleted_post', array( __CLASS__, 'on_delete_post' ) );
		add_action( 'nrseo_scan_batch', array( __CLASS__, 'scan_step' ) );
	}

	// ---- Which SEO plugin owns titles and descriptions ----

	public static function provider() {
		if ( defined( 'WPSEO_VERSION' ) ) {
			return 'yoast';
		}
		if ( class_exists( 'RankMath' ) ) {
			return 'rankmath';
		}
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			return 'seopress';
		}
		if ( defined( 'AIOSEO_VERSION' ) ) {
			return 'aioseo';
		}
		return 'none';
	}

	public static function provider_name() {
		$names = array(
			'yoast'    => 'Yoast SEO',
			'rankmath' => 'Rank Math',
			'seopress' => 'SEOPress',
			'aioseo'   => 'All in One SEO',
			'none'     => '',
		);
		return $names[ self::provider() ];
	}

	private static function keys() {
		$map = array(
			'yoast'    => array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_canonical' ),
			'rankmath' => array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url' ),
			'seopress' => array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical' ),
			'none'     => array( '_nrseo_title', '_nrseo_description', '_nrseo_keyword', '' ),
		);
		return $map[ self::provider() ] ?? null;
	}

	/** All in One SEO keeps its data in its own table, so it is shown but not edited from here. */
	public static function editable() {
		return null !== self::keys();
	}

	public static function get_meta( $post_id ) {
		$out  = array(
			'title'       => '',
			'description' => '',
			'keyword'     => '',
			'canonical'   => '',
			'noindex'     => false,
		);
		$keys = self::keys();
		if ( ! $keys ) {
			return $out;
		}
		$out['title']       = (string) get_post_meta( $post_id, $keys[0], true );
		$out['description'] = (string) get_post_meta( $post_id, $keys[1], true );
		$out['keyword']     = $keys[2] ? (string) get_post_meta( $post_id, $keys[2], true ) : '';
		$out['canonical']   = $keys[3] ? (string) get_post_meta( $post_id, $keys[3], true ) : '';
		switch ( self::provider() ) {
			case 'yoast':
				$out['noindex'] = '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true );
				break;
			case 'rankmath':
				$out['noindex'] = in_array( 'noindex', (array) get_post_meta( $post_id, 'rank_math_robots', true ), true );
				// Rank Math allows several keywords, comma separated; the first is the main one.
				$out['keyword'] = trim( (string) strtok( $out['keyword'], ',' ) );
				break;
			case 'seopress':
				$out['noindex'] = 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true );
				break;
			case 'none':
				$out['noindex'] = (bool) get_post_meta( $post_id, '_nrseo_noindex', true );
				break;
		}
		return $out;
	}

	public static function save_meta( $post_id, $title, $description ) {
		$keys = self::keys();
		if ( ! $keys ) {
			return false;
		}
		foreach ( array( $keys[0] => $title, $keys[1] => $description ) as $key => $value ) {
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, $value );
			}
		}
		return true;
	}

	// ---- Scan ----

	public static function post_types() {
		$types = get_post_types( array( 'public' => true ) );
		unset( $types['attachment'] );
		return array_values( (array) apply_filters( 'nrseo_seo_post_types', $types ) );
	}

	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text ) : strlen( $text );
	}

	/** True when a title holds a template variable (%%title%% or %title%), so its real length is unknown here. */
	private static function has_variables( $text ) {
		return (bool) preg_match( '/%%?[a-z_]+%%?/i', $text );
	}

	/**
	 * Looks at one post's stored content. Saves what it finds and returns it.
	 * Content drawn by a page builder at view time is not seen, so counts can be low on those pages.
	 */
	public static function scan_post( $post ) {
		global $wpdb;
		$post = get_post( $post );
		if ( ! $post || 'publish' !== $post->post_status || ! in_array( $post->post_type, self::post_types(), true ) ) {
			return null;
		}
		$meta    = self::get_meta( $post->ID );
		$content = (string) $post->post_content;
		$text    = wp_strip_all_tags( strip_shortcodes( $content ) );
		$words   = (int) preg_match_all( '/[\p{L}\p{N}][\p{L}\p{N}\'’-]*/u', $text );

		$no_alt = 0;
		if ( preg_match_all( '/<img\b[^>]*>/i', $content, $imgs ) ) {
			foreach ( $imgs[0] as $img ) {
				if ( ! preg_match( '/\balt\s*=\s*("[^"]*\S[^"]*"|\'[^\']*\S[^\']*\'|[^\s"\'>]+)/i', $img ) ) {
					++$no_alt;
				}
			}
		}

		$home_host = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$targets   = array();
		$links_out = 0;
		if ( preg_match_all( '/<a\b[^>]*\bhref\s*=\s*["\']([^"\']+)["\']/i', $content, $links ) ) {
			foreach ( array_unique( $links[1] ) as $href ) {
				$href = html_entity_decode( $href, ENT_QUOTES );
				if ( '' === $href || '#' === $href[0] || preg_match( '/^(mailto|tel|javascript|sms):/i', $href ) ) {
					continue;
				}
				$host = wp_parse_url( $href, PHP_URL_HOST );
				if ( $host && strtolower( $host ) !== $home_host ) {
					continue;
				}
				++$links_out;
				$target = url_to_postid( $host ? $href : home_url( $href ) );
				if ( $target && (int) $target !== (int) $post->ID ) {
					$targets[ (int) $target ] = true;
				}
			}
		}
		$wpdb->delete( $wpdb->prefix . 'nrseo_links', array( 'source_id' => $post->ID ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		foreach ( array_keys( $targets ) as $target ) {
			$wpdb->replace( // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
				$wpdb->prefix . 'nrseo_links',
				array(
					'source_id' => $post->ID,
					'target_id' => $target,
				)
			);
		}

		$issues = array();
		if ( $meta['noindex'] || '0' === (string) get_option( 'blog_public' ) ) {
			$issues[] = 'noindex';
		}
		if ( 'aioseo' !== self::provider() ) {
			$title = '' !== $meta['title'] ? $meta['title'] : $post->post_title;
			if ( 'none' === self::provider() ) {
				// Nice Rank writes the title itself, so measure what visitors and Google actually get.
				$title = NRSEO_Frontend::fill( '' !== $meta['title'] ? $meta['title'] : NRSEO_Frontend::template_for( $post->post_type ), $post );
			}
			if ( ! self::has_variables( $title ) ) {
				$len = self::length( $title );
				if ( $len > self::TITLE_MAX ) {
					$issues[] = 'title_long';
				} elseif ( $len < self::TITLE_MIN && '' !== $meta['title'] && 'none' !== self::provider() ) {
					$issues[] = 'title_short';
				}
			}
			if ( '' === trim( $meta['description'] ) ) {
				$issues[] = 'no_description';
			} elseif ( ! self::has_variables( $meta['description'] ) ) {
				$len = self::length( $meta['description'] );
				if ( $len > self::DESC_MAX ) {
					$issues[] = 'desc_long';
				} elseif ( $len < self::DESC_MIN ) {
					$issues[] = 'desc_short';
				}
			}
		}
		if ( $words < self::THIN ) {
			$issues[] = 'thin';
		}
		if ( $no_alt > 0 ) {
			$issues[] = 'no_alt';
		}
		if ( preg_match( '/<h1[\s>]/i', $content ) ) {
			$issues[] = 'extra_h1';
		}

		$scan = array(
			'issues'    => $issues,
			'words'     => $words,
			'no_alt'    => $no_alt,
			'links_out' => $links_out,
			'scanned'   => time(),
		);
		$old  = get_post_meta( $post->ID, '_nrseo_scan', true );
		// Findings that depend on other pages are kept until the next full scan recomputes them.
		$scan['extra'] = is_array( $old ) && isset( $old['extra'] ) ? (array) $old['extra'] : array();
		$scan['in']    = is_array( $old ) && isset( $old['in'] ) ? (int) $old['in'] : null;
		update_post_meta( $post->ID, '_nrseo_scan', $scan );
		update_post_meta( $post->ID, '_nrseo_issues', count( $issues ) + count( $scan['extra'] ) );
		update_post_meta( $post->ID, '_nrseo_words', $words );
		update_post_meta( $post->ID, '_nrseo_title_hash', md5( strtolower( trim( '' !== $meta['title'] ? $meta['title'] : $post->post_title ) ) ) );
		update_post_meta( $post->ID, '_nrseo_desc_hash', '' === trim( $meta['description'] ) ? '' : md5( strtolower( trim( $meta['description'] ) ) ) );
		delete_transient( 'nrseo_issue_stats' );
		return $scan;
	}

	public static function on_save_post( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		self::scan_post( $post );
	}

	public static function on_delete_post( $post_id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}nrseo_links WHERE source_id = %d OR target_id = %d", $post_id, $post_id ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
	}

	// ---- Full scan, 20 pages at a time ----

	public static function scan_state() {
		$s = get_option( 'nrseo_scan_state', array() );
		return is_array( $s ) ? $s : array();
	}

	private static function count_pages() {
		global $wpdb;
		$types = self::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in)", $types ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
	}

	public static function start_scan() {
		$state = array(
			'running' => true,
			'last_id' => 0,
			'done'    => 0,
			'total'   => self::count_pages(),
			'started' => time(),
		);
		update_option( 'nrseo_scan_state', $state, false );
		if ( ! wp_next_scheduled( 'nrseo_scan_batch' ) ) {
			wp_schedule_single_event( time() + 30, 'nrseo_scan_batch' );
		}
		return $state;
	}

	/** Scans the next 20 pages. Called by the Scan button (repeatedly) and by WP-Cron as a fallback. */
	public static function scan_step() {
		global $wpdb;
		$state = self::scan_state();
		if ( empty( $state['running'] ) ) {
			return $state;
		}
		$types = self::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND ID > %d ORDER BY ID ASC LIMIT 20", array_merge( $types, array( (int) $state['last_id'] ) ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		if ( ! $ids ) {
			self::finish_scan();
			$state['running']  = false;
			$state['finished'] = time();
			update_option( 'nrseo_scan_state', $state, false );
			return $state;
		}
		foreach ( $ids as $id ) {
			self::scan_post( (int) $id );
			$state['last_id'] = (int) $id;
			++$state['done'];
		}
		update_option( 'nrseo_scan_state', $state, false );
		if ( ! wp_next_scheduled( 'nrseo_scan_batch' ) ) {
			wp_schedule_single_event( time() + 60, 'nrseo_scan_batch' );
		}
		return $state;
	}

	/** Findings that need every page scanned first: links from other pages, and repeated titles or descriptions. */
	private static function finish_scan() {
		global $wpdb;
		$links_in = array();
		foreach ( (array) $wpdb->get_results( "SELECT target_id, COUNT(*) AS n FROM {$wpdb->prefix}nrseo_links GROUP BY target_id", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			$links_in[ (int) $r['target_id'] ] = (int) $r['n'];
		}
		$dupes = array();
		foreach ( array( '_nrseo_title_hash' => 'dup_title', '_nrseo_desc_hash' => 'dup_desc' ) as $key => $code ) {
			$hashes = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> '' GROUP BY meta_value HAVING COUNT(*) > 1", $key ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			$dupes[ $code ] = array( $key, array_flip( (array) $hashes ) );
		}
		$front = (int) get_option( 'page_on_front' );
		$blog  = (int) get_option( 'page_for_posts' );
		$ids   = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s", '_nrseo_scan' ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		foreach ( (array) $ids as $id ) {
			$id   = (int) $id;
			$scan = get_post_meta( $id, '_nrseo_scan', true );
			if ( ! is_array( $scan ) ) {
				continue;
			}
			$extra      = array();
			$scan['in'] = $links_in[ $id ] ?? 0;
			if ( 0 === $scan['in'] && $id !== $front && $id !== $blog ) {
				$extra[] = 'no_links_in';
			}
			foreach ( $dupes as $code => $pair ) {
				$hash = (string) get_post_meta( $id, $pair[0], true );
				if ( '' !== $hash && isset( $pair[1][ $hash ] ) ) {
					$extra[] = $code;
				}
			}
			$scan['extra'] = $extra;
			update_post_meta( $id, '_nrseo_scan', $scan );
			update_post_meta( $id, '_nrseo_issues', count( (array) $scan['issues'] ) + count( $extra ) );
		}
		delete_transient( 'nrseo_issue_stats' );
	}

	/** Findings in the order they matter, each with a short label and a tone. */
	public static function issue_labels( array $scan ) {
		$defs = array(
			'noindex'        => array( __( 'Hidden from Google', 'nice-rank-seo' ), 'bad' ),
			'no_description' => array( __( 'No description', 'nice-rank-seo' ), 'bad' ),
			'dup_title'      => array( __( 'Same title as another page', 'nice-rank-seo' ), 'warn' ),
			'thin'           => array( __( 'Thin content', 'nice-rank-seo' ), 'warn' ),
			/* translators: %d: number of images */
			'no_alt'         => array( sprintf( _n( '%d image, no alt text', '%d images, no alt text', (int) ( $scan['no_alt'] ?? 0 ), 'nice-rank-seo' ), (int) ( $scan['no_alt'] ?? 0 ) ), 'warn' ),
			'no_links_in'    => array( __( 'No links from other pages', 'nice-rank-seo' ), 'warn' ),
			'title_long'     => array( __( 'Title too long', 'nice-rank-seo' ), 'warn' ),
			'title_short'    => array( __( 'Title too short', 'nice-rank-seo' ), 'warn' ),
			'dup_desc'       => array( __( 'Same description as another page', 'nice-rank-seo' ), 'warn' ),
			'desc_long'      => array( __( 'Description too long', 'nice-rank-seo' ), 'warn' ),
			'desc_short'     => array( __( 'Description too short', 'nice-rank-seo' ), 'warn' ),
			'extra_h1'       => array( __( 'Extra main heading in the content', 'nice-rank-seo' ), 'warn' ),
		);
		$have = array_merge( (array) ( $scan['issues'] ?? array() ), (array) ( $scan['extra'] ?? array() ) );
		$out  = array();
		foreach ( $defs as $code => $def ) {
			if ( in_array( $code, $have, true ) ) {
				$out[] = $def;
			}
		}
		return $out;
	}

	/**
	 * How many scanned pages have each finding, and which ones (up to 5,000 pages).
	 *
	 * @return array { scanned: int, by: code => post ids }
	 */
	public static function issue_stats() {
		global $wpdb;
		$cached = get_transient( 'nrseo_issue_stats' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$out  = array(
			'scanned' => 0,
			'by'      => array(),
		);
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pm.post_id, pm.meta_value FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id WHERE pm.meta_key = %s AND p.post_status = 'publish' LIMIT 5000", '_nrseo_scan' ), ARRAY_A ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		foreach ( (array) $rows as $r ) {
			$scan = maybe_unserialize( $r['meta_value'] );
			if ( ! is_array( $scan ) ) {
				continue;
			}
			++$out['scanned'];
			foreach ( array_merge( (array) ( $scan['issues'] ?? array() ), (array) ( $scan['extra'] ?? array() ) ) as $code ) {
				$out['by'][ $code ][] = (int) $r['post_id'];
			}
		}
		set_transient( 'nrseo_issue_stats', $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}

	public static function attention_count() {
		$q = new WP_Query(
			array(
				'post_type'      => self::post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_nrseo_issues',
						'value'   => 0,
						'compare' => '>',
						'type'    => 'NUMERIC',
					),
				),
			)
		);
		return (int) $q->found_posts;
	}

	// ---- Clicks and positions from Nice Rank ----

	public static function path_key( $url ) {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		$path = strtolower( untrailingslashit( $path ) );
		return '' === $path ? '/' : $path;
	}

	/** Per-page numbers from Nice Rank, refreshed at most every 12 hours. Missing values stay missing, never zero. */
	public static function remote_pages( $force = false ) {
		$cache = get_option( 'nrseo_pages_cache', array() );
		$cache = is_array( $cache ) ? $cache : array();
		$fresh = ! empty( $cache['fetched'] ) && time() - (int) $cache['fetched'] < 12 * HOUR_IN_SECONDS;
		if ( ( $fresh && ! $force ) || ! NRSEO_Connect::is_connected() ) {
			return $cache;
		}
		$reply = NRSEO_Api::request( 'GET', '/api/public/wp/pages' );
		if ( is_wp_error( $reply ) ) {
			// Keep showing the last numbers; try again in an hour rather than on every page load.
			$cache['fetched'] = time() - 11 * HOUR_IN_SECONDS;
			update_option( 'nrseo_pages_cache', $cache, false );
			return $cache;
		}
		$map = array();
		foreach ( (array) ( $reply['pages'] ?? array() ) as $p ) {
			if ( ! is_array( $p ) || empty( $p['url'] ) ) {
				continue;
			}
			$row = array();
			foreach ( array( 'clicks', 'impressions', 'position', 'findings' ) as $k ) {
				if ( isset( $p[ $k ] ) && is_numeric( $p[ $k ] ) ) {
					$row[ $k ] = $p[ $k ] + 0;
				}
			}
			if ( ! empty( $p['keyword'] ) ) {
				$row['keyword'] = sanitize_text_field( (string) $p['keyword'] );
			}
			$map[ self::path_key( (string) $p['url'] ) ] = $row;
		}
		$cache = array(
			'fetched' => time(),
			'as_of'   => sanitize_text_field( (string) ( $reply['as_of'] ?? '' ) ),
			'map'     => $map,
		);
		update_option( 'nrseo_pages_cache', $cache, false );
		return $cache;
	}
}
