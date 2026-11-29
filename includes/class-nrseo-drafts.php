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
		update_option( 'nrseo_drafts_checked', time(), false );
		return array(
			'created' => $created,
			'failed'  => $failed,
		);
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
