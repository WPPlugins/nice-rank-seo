<?php
/**
 * The gateway to the Nice Rank post scheduler. When a post goes live in WordPress, this site tells Nice Rank,
 * which prepares social posts about it in its scheduler. Nice Rank never signs in to this site, and nothing is
 * posted to a social account from here: the social posts are reviewed and scheduled in Nice Rank.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Social {

	const MAX_PER_SEND = 10;
	const MAX_TRIES    = 10;

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 10, 3 );
		add_action( 'nrseo_social_send', array( __CLASS__, 'send' ) );
		add_action( 'nrseo_sync_leads', array( __CLASS__, 'send' ), 30 );
		add_action( 'admin_post_nrseo_social_send', array( __CLASS__, 'handle_send' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
		add_action( 'save_post_post', array( __CLASS__, 'save_meta_box' ) );
	}

	public static function enabled() {
		return NRSEO_Connect::is_connected() && NRSEO_Frontend::on( 'social' );
	}

	/** A post that has just gone live (published by hand or by the WordPress schedule) is put in the queue once. */
	public static function on_status( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || 'post' !== $post->post_type || ! self::enabled() ) {
			return;
		}
		if ( '' !== (string) get_post_meta( $post->ID, '_nrseo_social_state', true ) ) {
			return;
		}
		update_post_meta( $post->ID, '_nrseo_social_state', 'pending' );
		// A minute later, so the choice made in the editor box is saved before it is read.
		if ( ! wp_next_scheduled( 'nrseo_social_send' ) ) {
			wp_schedule_single_event( time() + 60, 'nrseo_social_send' );
		}
	}

	private static function with_state( $state, $limit ) {
		return get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'ASC',
				'meta_key'       => '_nrseo_social_state', // phpcs:ignore WordPress.DB.SlowDBQuery
				'meta_value'     => $state, // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	public static function pending_count() {
		return count( self::with_state( 'pending', 50 ) );
	}

	private static function names( $post_id, $taxonomy ) {
		$terms = get_the_terms( $post_id, $taxonomy );
		return is_array( $terms ) ? array_values( array_slice( wp_list_pluck( $terms, 'name' ), 0, 10 ) ) : array();
	}

	/**
	 * Tells Nice Rank about posts that have gone live.
	 *
	 * @return array|WP_Error { queued: int, refused: int, skipped: int }
	 */
	public static function send() {
		$out = array(
			'queued'  => 0,
			'refused' => 0,
			'skipped' => 0,
		);
		if ( ! self::enabled() ) {
			return $out;
		}
		$items = array();
		foreach ( self::with_state( 'pending', self::MAX_PER_SEND ) as $p ) {
			if ( 'no' === get_post_meta( $p->ID, '_nrseo_social', true ) || '' !== (string) $p->post_password ) {
				update_post_meta( $p->ID, '_nrseo_social_state', 'skipped' );
				++$out['skipped'];
				continue;
			}
			$image   = get_the_post_thumbnail_url( $p, 'full' );
			$excerpt = has_excerpt( $p ) ? get_the_excerpt( $p ) : wp_trim_words( wp_strip_all_tags( strip_shortcodes( (string) $p->post_content ) ), 55, '…' );
			$items[] = array(
				'post_id'      => (int) $p->ID,
				'url'          => (string) get_permalink( $p ),
				'title'        => wp_strip_all_tags( get_the_title( $p ) ),
				'excerpt'      => wp_strip_all_tags( (string) $excerpt ),
				'image_url'    => $image ? (string) $image : '',
				'published_at' => (string) get_post_time( 'c', true, $p ),
				'categories'   => self::names( $p->ID, 'category' ),
				'tags'         => self::names( $p->ID, 'post_tag' ),
			);
		}
		if ( ! $items ) {
			return $out;
		}
		$reply = NRSEO_Api::request( 'POST', '/api/public/wp/posts', array( 'posts' => $items ) );
		if ( is_wp_error( $reply ) ) {
			foreach ( $items as $item ) {
				$tries = (int) get_post_meta( $item['post_id'], '_nrseo_social_tries', true ) + 1;
				update_post_meta( $item['post_id'], '_nrseo_social_tries', $tries );
				if ( $tries >= self::MAX_TRIES ) {
					update_post_meta( $item['post_id'], '_nrseo_social_state', 'failed' );
				}
			}
			return $reply;
		}
		$sent = wp_list_pluck( $items, 'post_id' );
		$app  = trailingslashit( NRSEO_Api::app_url() );
		foreach ( (array) ( $reply['results'] ?? array() ) as $r ) {
			$id = (int) ( $r['post_id'] ?? 0 );
			if ( ! in_array( $id, $sent, true ) ) {
				continue;
			}
			$status = (string) ( $r['status'] ?? '' );
			if ( 'queued' === $status || 'duplicate' === $status ) {
				update_post_meta( $id, '_nrseo_social_state', 'queued' );
				$link = esc_url_raw( (string) ( $r['review_url'] ?? '' ) );
				// Only a link into Nice Rank itself is kept.
				if ( '' !== $link && 0 === strpos( $link, $app ) ) {
					update_post_meta( $id, '_nrseo_social_url', $link );
				}
				++$out['queued'];
			} elseif ( 'refused' === $status ) {
				update_post_meta( $id, '_nrseo_social_state', 'refused' );
				update_post_meta( $id, '_nrseo_social_reason', sanitize_key( (string) ( $r['reason'] ?? '' ) ) );
				++$out['refused'];
			}
		}
		return $out;
	}

	public static function refusal_text( $reason ) {
		$map = array(
			'no_channels'         => __( 'No social accounts are connected in Nice Rank.', 'nice-rank-seo' ),
			'social_not_included' => __( 'Social Media is not part of this Nice Rank plan.', 'nice-rank-seo' ),
			'client_inactive'     => __( 'This Nice Rank account is not active.', 'nice-rank-seo' ),
		);
		return $map[ $reason ] ?? __( 'Nice Rank did not accept this post.', 'nice-rank-seo' );
	}

	/** [ css class, label ] for a post's place in the queue. */
	public static function state_label( $post_id ) {
		switch ( (string) get_post_meta( $post_id, '_nrseo_social_state', true ) ) {
			case 'pending':
				return array( 'nrseo-pending', __( 'Waiting to send', 'nice-rank-seo' ) );
			case 'queued':
				return array( 'nrseo-sent', __( 'In the Nice Rank scheduler', 'nice-rank-seo' ) );
			case 'refused':
				return array( 'nrseo-failed', __( 'Not accepted', 'nice-rank-seo' ) );
			case 'failed':
				return array( 'nrseo-failed', __( 'Could not be sent', 'nice-rank-seo' ) );
			case 'skipped':
				return array( 'nrseo-pending', __( 'Not shared', 'nice-rank-seo' ) );
		}
		return array( '', '' );
	}

	public static function handle_send() {
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_social_send' );
		$r = self::send();
		if ( is_wp_error( $r ) ) {
			$msg = array( 'error', $r->get_error_message() );
		} elseif ( $r['queued'] > 0 ) {
			/* translators: %d: number of posts */
			$msg = array( 'success', sprintf( _n( '%d post sent to the Nice Rank scheduler. Review its social posts in Nice Rank.', '%d posts sent to the Nice Rank scheduler. Review their social posts in Nice Rank.', $r['queued'], 'nice-rank-seo' ), $r['queued'] ) );
		} elseif ( $r['refused'] > 0 ) {
			$msg = array( 'error', __( 'Nice Rank did not accept the post. See the reason in the list.', 'nice-rank-seo' ) );
		} else {
			$msg = array( 'success', __( 'Nothing is waiting to be sent.', 'nice-rank-seo' ) );
		}
		set_transient( 'nrseo_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank' ) );
		exit;
	}

	/** The latest posts that went through the gateway, newest first. */
	public static function recent( $limit = 5 ) {
		return get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'meta_key'       => '_nrseo_social_state', // phpcs:ignore WordPress.DB.SlowDBQuery
			)
		);
	}

	public static function add_meta_box() {
		if ( self::enabled() ) {
			add_meta_box( 'nrseo-social', __( 'Nice Rank social posts', 'nice-rank-seo' ), array( __CLASS__, 'render_meta_box' ), 'post', 'side' );
		}
	}

	public static function render_meta_box( $post ) {
		wp_nonce_field( 'nrseo_social_box', 'nrseo_social_box_nonce' );
		$state = (string) get_post_meta( $post->ID, '_nrseo_social_state', true );
		if ( '' === $state || 'pending' === $state ) {
			echo '<label><input type="checkbox" name="nrseo_social" value="1"' . checked( 'no' !== get_post_meta( $post->ID, '_nrseo_social', true ), true, false ) . '> ' . esc_html__( 'Prepare social posts in Nice Rank when this is published', 'nice-rank-seo' ) . '</label>';
			echo '<p class="description">' . esc_html( 'pending' === $state ? __( 'Waiting to be sent to Nice Rank.', 'nice-rank-seo' ) : __( 'Nice Rank gets the title, link, summary and featured image. The social posts are reviewed and scheduled in Nice Rank.', 'nice-rank-seo' ) ) . '</p>';
			return;
		}
		$label = self::state_label( $post->ID );
		echo '<p><strong>' . esc_html( $label[1] ) . '</strong></p>';
		if ( 'refused' === $state ) {
			echo '<p class="description">' . esc_html( self::refusal_text( (string) get_post_meta( $post->ID, '_nrseo_social_reason', true ) ) ) . '</p>';
		}
		$link = (string) get_post_meta( $post->ID, '_nrseo_social_url', true );
		if ( 'queued' === $state && '' !== $link ) {
			echo '<p><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . esc_html__( 'Review in Nice Rank', 'nice-rank-seo' ) . '</a></p>';
		}
	}

	public static function save_meta_box( $post_id ) {
		if ( ! isset( $_POST['nrseo_social_box_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['nrseo_social_box_nonce'] ) ), 'nrseo_social_box' ) ) {
			return;
		}
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( empty( $_POST['nrseo_social'] ) ) {
			update_post_meta( $post_id, '_nrseo_social', 'no' );
		} else {
			delete_post_meta( $post_id, '_nrseo_social' );
		}
	}
}
