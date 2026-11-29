<?php
/**
 * Drafts from Nice Rank. The site asks Nice Rank for approved articles and saves each one as a WordPress draft.
 * Nice Rank never signs in to this site and nothing is ever published from here: a person publishes in WordPress.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Drafts {

	const MAX_PER_PULL = 10;

	public static function init() {
		add_action( 'nrseo_sync_leads', array( __CLASS__, 'pull' ), 20 );
		add_action( 'admin_post_nrseo_pull_drafts', array( __CLASS__, 'handle_pull' ) );
	}

	public static function enabled() {
		return NRSEO_Connect::is_connected() && NRSEO_Frontend::on( 'drafts' );
	}

	private static function find_post( $draft_id ) {
		$found = get_posts(
			array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => '_nrseo_draft_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $draft_id, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Category and tag names from Nice Rank, cleaned and limited (10 categories, 20 tags, 60 characters each).
	 *
	 * @param mixed $list Names as sent.
	 * @param int   $max  Most names kept.
	 * @return string[]
	 */
	private static function names( $list, $max ) {
		$out = array();
		foreach ( array_slice( (array) $list, 0, $max ) as $name ) {
			$name = trim( sanitize_text_field( (string) $name ) );
			if ( '' !== $name && mb_strlen( $name ) <= 60 && ! in_array( mb_strtolower( $name ), array_map( 'mb_strtolower', $out ), true ) ) {
				$out[] = $name;
			}
		}
		return $out;
	}

	/**
	 * Sets the draft's categories (an existing category of the same name, or a new one) and tags.
	 *
	 * @param int   $post_id Draft just created.
	 * @param array $d       The draft from Nice Rank.
	 */
	private static function apply_terms( $post_id, $d ) {
		$ids = array();
		foreach ( self::names( $d['categories'] ?? array(), 10 ) as $name ) {
			$term = term_exists( $name, 'category' );
			if ( ! $term ) {
				$term = wp_insert_term( $name, 'category' );
			}
			if ( ! is_wp_error( $term ) && ! empty( $term['term_id'] ) ) {
				$ids[] = (int) $term['term_id'];
			}
		}
		if ( $ids ) {
			wp_set_post_categories( $post_id, $ids, false );
		}
		$tags = self::names( $d['tags'] ?? array(), 20 );
		if ( $tags ) {
			wp_set_post_tags( $post_id, $tags, false );
		}
	}

	/**
	 * Downloads the picture Nice Rank sent (a short-lived https link) into the Media Library and sets it as the
	 * draft's featured image, with its alternative text.
	 *
	 * @param int   $post_id Draft just created.
	 * @param array $image   { url, filename, alt }.
	 */
	private static function apply_featured_image( $post_id, $image ) {
		// https only; plain http is accepted only while the plugin itself talks to an http app (a local test copy).
		$schemes = 0 === strpos( NRSEO_Api::app_url(), 'http://' ) ? array( 'http', 'https' ) : array( 'https' );
		$url     = esc_url_raw( (string) ( $image['url'] ?? '' ), $schemes );
		if ( '' === $url ) {
			return;
		}
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return;
		}
		$name = sanitize_file_name( (string) ( $image['filename'] ?? '' ) );
		$file = array(
			'name'     => '' !== $name ? $name : 'nice-rank-image.jpg',
			'tmp_name' => $tmp,
		);
		$check = wp_check_filetype_and_ext( $tmp, $file['name'] );
		if ( empty( $check['type'] ) || ! in_array( $check['type'], array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif' ), true ) ) {
			wp_delete_file( $tmp );
			return;
		}
		$attachment = media_handle_sideload( $file, $post_id );
		if ( is_wp_error( $attachment ) ) {
			wp_delete_file( $tmp );
			return;
		}
		$alt = sanitize_text_field( (string) ( $image['alt'] ?? '' ) );
		if ( '' !== $alt ) {
			update_post_meta( (int) $attachment, '_wp_attachment_image_alt', $alt );
		}
		set_post_thumbnail( $post_id, (int) $attachment );
	}

	/**
	 * Fetches waiting drafts, saves them, and tells Nice Rank what happened. Also reports drafts published since.
	 *
	 * @return array|WP_Error { created: int, failed: int }
	 */
	public static function pull() {
		if ( ! self::enabled() ) {
			return array(
				'created' => 0,
				'failed'  => 0,
			);
		}
		$reply = NRSEO_Api::request( 'GET', '/api/public/wp/drafts' );
		if ( is_wp_error( $reply ) ) {
			return $reply;
		}
		$conn    = NRSEO_Connect::connection();
		$author  = ! empty( $conn['user_id'] ) && get_userdata( (int) $conn['user_id'] ) ? (int) $conn['user_id'] : 0;
		$results = array();
		$created = 0;
		$failed  = 0;
		foreach ( array_slice( (array) ( $reply['drafts'] ?? array() ), 0, self::MAX_PER_PULL ) as $d ) {
			if ( ! is_array( $d ) || empty( $d['id'] ) ) {
				continue;
			}
			$draft_id = sanitize_text_field( (string) $d['id'] );
			$post_id  = self::find_post( $draft_id );
			if ( ! $post_id ) {
				$title   = sanitize_text_field( (string) ( $d['title'] ?? '' ) );
				// Scripts and styles are dropped whole (tags and what is inside them), then the rest is cleaned as post content.
				$content = wp_kses_post( (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', (string) ( $d['content_html'] ?? '' ) ) );
				if ( '' === $title || '' === trim( wp_strip_all_tags( $content ) ) ) {
					++$failed;
					$results[] = array(
						'id'     => $draft_id,
						'status' => 'failed',
						'error'  => 'empty_draft',
					);
					continue;
				}
				$post_id = wp_insert_post(
					array(
						'post_type'    => 'page' === ( $d['post_type'] ?? '' ) ? 'page' : 'post',
						// Always a draft, whatever was sent.
						'post_status'  => 'draft',
						'post_title'   => $title,
						'post_content' => $content,
						'post_excerpt' => sanitize_textarea_field( (string) ( $d['excerpt'] ?? '' ) ),
						'post_author'  => $author,
					),
					true
				);
				if ( is_wp_error( $post_id ) || ! $post_id ) {
					++$failed;
					$results[] = array(
						'id'     => $draft_id,
						'status' => 'failed',
						'error'  => 'could_not_save',
					);
					continue;
				}
				update_post_meta( $post_id, '_nrseo_draft_id', $draft_id );
				if ( NRSEO_Seo::editable() ) {
					NRSEO_Seo::save_meta( $post_id, sanitize_text_field( (string) ( $d['meta_title'] ?? '' ) ), sanitize_text_field( (string) ( $d['meta_description'] ?? '' ) ) );
				}
				if ( 'none' === NRSEO_Seo::provider() && ! empty( $d['keyword'] ) ) {
					update_post_meta( $post_id, '_nrseo_keyword', sanitize_text_field( (string) $d['keyword'] ) );
				}
				// Categories, tags and the featured image chosen in Nice Rank (1.3.0). Each is optional and never fails the draft.
				if ( 'post' === get_post_type( $post_id ) ) {
					self::apply_terms( (int) $post_id, $d );
				}
				if ( ! empty( $d['featured_image'] ) && is_array( $d['featured_image'] ) ) {
					self::apply_featured_image( (int) $post_id, $d['featured_image'] );
				}
				++$created;
			}
			// A draft that already exists here is confirmed again, so a lost reply never makes a second copy.
			$results[] = array(
				'id'       => $draft_id,
				'status'   => 'draft',
				'post_id'  => (int) $post_id,
				'edit_url' => admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ),
			);
		}
		// Drafts a person has published since the last report.
		$published = get_posts(
			array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => 20,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array(
						'key'     => '_nrseo_draft_id',
						'compare' => 'EXISTS',
					),
					array(
						'key'     => '_nrseo_publish_reported',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		$reported  = array();
		foreach ( $published as $p ) {
			$results[]  = array(
				'id'      => (string) get_post_meta( $p->ID, '_nrseo_draft_id', true ),
				'status'  => 'published',
				'post_id' => (int) $p->ID,
				'url'     => (string) get_permalink( $p ),
			);
			$reported[] = (int) $p->ID;
		}
		if ( $results ) {
			$ack = NRSEO_Api::request( 'POST', '/api/public/wp/drafts/ack', array( 'results' => $results ) );
			if ( ! is_wp_error( $ack ) ) {
				foreach ( $reported as $id ) {
					update_post_meta( $id, '_nrseo_publish_reported', time() );
				}
			}
		}
		// Structured data from Schema Builder (1.2.7), collected on the same check. It never affects the drafts above.
		self::pull_schemas();
		update_option( 'nrseo_drafts_checked', time(), false );
		return array(
			'created' => $created,
			'failed'  => $failed,
		);
	}

	/**
	 * The post or page at a Nice Rank page address on this site, or 0. The home page counts when it shows a page.
	 *
	 * @param string $url Page address from Nice Rank.
	 * @return int
	 */
	private static function post_for_url( $url ) {
		$url  = esc_url_raw( (string) $url );
		$bare = static function ( $u ) {
			return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
		};
		if ( '' === $url || $bare( $url ) !== $bare( home_url() ) ) {
			return 0;
		}
		// The same host with or without www, http or https: look the page up by its path on this site's own address.
		$path  = (string) wp_parse_url( $url, PHP_URL_PATH );
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		$url   = home_url( '/' . ltrim( $path, '/' ) . ( '' !== $query ? '?' . $query : '' ) );
		$id    = url_to_postid( $url );
		if ( ! $id && untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ) === untrailingslashit( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ) ) && 'page' === get_option( 'show_on_front' ) ) {
			$id = (int) get_option( 'page_on_front' );
		}
		return $id && in_array( get_post_status( $id ), array( 'publish', 'private', 'draft', 'pending', 'future' ), true ) ? (int) $id : 0;
	}

	/**
	 * Collects approved schemas and keeps each one waiting on its page until someone ticks "Add to this page" in the page's
	 * Nice Rank SEO box. A schema already waiting there is replaced; one already on the page stays until the new one is added.
	 */
	public static function pull_schemas() {
		$reply = NRSEO_Api::request( 'GET', '/api/public/wp/schemas' );
		if ( is_wp_error( $reply ) ) {
			return;
		}
		$results = array();
		foreach ( array_slice( (array) ( $reply['schemas'] ?? array() ), 0, 20 ) as $item ) {
			if ( ! is_array( $item ) || empty( $item['id'] ) ) {
				continue;
			}
			$id     = sanitize_text_field( (string) $item['id'] );
			$schema = is_array( $item['schema_json'] ?? null ) ? $item['schema_json'] : null;
			$type   = $schema && is_string( $schema['@type'] ?? null ) ? sanitize_text_field( $schema['@type'] ) : '';
			if ( '' === $type ) {
				$results[] = array( 'id' => $id, 'status' => 'failed', 'error' => 'invalid_schema' );
				continue;
			}
			$post_id = self::post_for_url( (string) ( $item['page_url'] ?? '' ) );
			if ( ! $post_id ) {
				$results[] = array( 'id' => $id, 'status' => 'failed', 'error' => 'page_not_found' );
				continue;
			}
			unset( $schema['@context'] );
			$json = wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			if ( ! $json || strlen( $json ) > 20000 ) {
				$results[] = array( 'id' => $id, 'status' => 'failed', 'error' => 'invalid_schema' );
				continue;
			}
			$saved = update_post_meta(
				$post_id,
				'_nrseo_schema_pending',
				array(
					'id'       => $id,
					'type'     => $type,
					'json'     => $json,
					'received' => time(),
				)
			);
			$results[] = false === $saved && ! get_post_meta( $post_id, '_nrseo_schema_pending', true )
				? array( 'id' => $id, 'status' => 'failed', 'error' => 'could_not_save' )
				: array( 'id' => $id, 'status' => 'saved', 'post_id' => $post_id );
		}
		if ( $results ) {
			NRSEO_Api::request( 'POST', '/api/public/wp/schemas/ack', array( 'results' => $results ) );
		}
	}

	public static function handle_pull() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_pull_drafts' );
		$r = self::pull();
		if ( is_wp_error( $r ) ) {
			$msg = array( 'error', $r->get_error_message() );
		} elseif ( $r['created'] > 0 ) {
			/* translators: %d: number of drafts */
			$msg = array( 'success', sprintf( _n( '%d new draft from Nice Rank. Review and publish it in WordPress.', '%d new drafts from Nice Rank. Review and publish them in WordPress.', $r['created'], 'nice-rank-seo' ), $r['created'] ) );
		} else {
			$msg = array( 'success', __( 'No new drafts are waiting in Nice Rank.', 'nice-rank-seo' ) );
		}
		set_transient( 'nrseo_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank' ) );
		exit;
	}

	/** The latest posts that came from Nice Rank, newest first. */
	public static function recent( $limit = 5 ) {
		return get_posts(
			array(
				'post_type'      => array( 'post', 'page' ),
				'post_status'    => array( 'draft', 'pending', 'future', 'publish' ),
				'posts_per_page' => $limit,
				'meta_key'       => '_nrseo_draft_id', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
	}
}
