<?php
/**
 * The SEO pages list.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class NRSEO_Seo_Table extends WP_List_Table {

	private $remote = array();

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'seo-page',
				'plural'   => 'seo-pages',
				'ajax'     => false,
			)
		);
	}

	public function get_columns() {
		$columns = array(
			'title'    => __( 'Page', 'nice-rank-seo' ),
			'issues'   => __( 'To fix', 'nice-rank-seo' ),
			'words'    => __( 'Words', 'nice-rank-seo' ),
			'clicks'   => __( 'Clicks', 'nice-rank-seo' ),
			'position' => __( 'Position', 'nice-rank-seo' ),
		);
		if ( nrseo_standalone() ) {
			// These numbers come from Nice Rank.
			unset( $columns['clicks'], $columns['position'] );
		}
		return $columns;
	}

	protected function get_sortable_columns() {
		return array(
			'title'  => array( 'title', false ),
			'issues' => array( 'issues', true ),
			'words'  => array( 'words', false ),
		);
	}

	public static function current_view() {
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return in_array( $view, array( 'attention', 'all' ), true ) ? $view : 'attention';
	}

	/** A single finding to filter by, from the task list. */
	public static function current_issue() {
		$issue = isset( $_GET['issue'] ) ? sanitize_key( wp_unslash( $_GET['issue'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return preg_match( '/^[a-z_]{3,20}$/', $issue ) ? $issue : '';
	}

	protected function get_views() {
		$base    = admin_url( 'admin.php?page=nice-rank-seo' );
		$current = self::current_view();
		$views   = array();
		foreach ( array(
			'attention' => __( 'Needs attention', 'nice-rank-seo' ),
			'all'       => __( 'All pages', 'nice-rank-seo' ),
		) as $key => $label ) {
			$views[ $key ] = sprintf( '<a href="%s"%s>%s</a>', esc_url( add_query_arg( 'view', $key, $base ) ), $current === $key ? ' class="current" aria-current="page"' : '', esc_html( $label ) );
		}
		return $views;
	}

	public function prepare_items() {
		// phpcs:disable WordPress.Security.NonceVerification -- read-only list filters.
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		$order   = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:enable
		$view = self::current_view();
		$args = array(
			'post_type'      => NRSEO_Seo::post_types(),
			'post_status'    => 'publish',
			'posts_per_page' => 20,
			'paged'          => $this->get_pagenum(),
			's'              => $search,
		);
		$issue = self::current_issue();
		if ( '' !== $issue ) {
			// The scan is stored as a serialised list, so each finding appears in it as a quoted word.
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => '_nrseo_scan',
					'value'   => '"' . $issue . '"',
					'compare' => 'LIKE',
				),
			);
		} elseif ( 'attention' === $view ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery
				'nrseo_issues' => array(
					'key'     => '_nrseo_issues',
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			);
			if ( '' === $orderby ) {
				$orderby = 'issues';
			}
		}
		if ( 'issues' === $orderby || 'words' === $orderby ) {
			$args['meta_key'] = 'issues' === $orderby ? '_nrseo_issues' : '_nrseo_words'; // phpcs:ignore WordPress.DB.SlowDBQuery
			$args['orderby']  = array(
				'meta_value_num' => $order,
				'ID'             => 'DESC',
			);
		} elseif ( 'title' === $orderby ) {
			$args['orderby'] = 'title';
			$args['order']   = $order;
		} else {
			$args['orderby'] = 'modified';
			$args['order']   = 'DESC';
		}
		$query       = new WP_Query( $args );
		$this->items = $query->posts;
		$cache       = NRSEO_Seo::remote_pages();
		$this->remote          = isset( $cache['map'] ) && is_array( $cache['map'] ) ? $cache['map'] : array();
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'title' );
		$this->set_pagination_args(
			array(
				'total_items' => (int) $query->found_posts,
				'per_page'    => 20,
			)
		);
	}

	public function no_items() {
		if ( 'attention' === self::current_view() ) {
			$state = NRSEO_Seo::scan_state();
			echo esc_html( empty( $state['finished'] ) ? __( 'Press Scan to check every page on this site.', 'nice-rank-seo' ) : __( 'Nothing needs attention.', 'nice-rank-seo' ) );
			return;
		}
		esc_html_e( 'No published pages found.', 'nice-rank-seo' );
	}

	private function remote_for( $post ) {
		return $this->remote[ NRSEO_Seo::path_key( (string) get_permalink( $post ) ) ] ?? array();
	}

	/** The "To fix" cell, also returned on its own after an edit. */
	public static function issues_html( $post_id ) {
		$scan = get_post_meta( $post_id, '_nrseo_scan', true );
		if ( ! is_array( $scan ) ) {
			return '<span class="nrseo-muted">' . esc_html__( 'Not scanned yet', 'nice-rank-seo' ) . '</span>';
		}
		$labels = NRSEO_Seo::issue_labels( $scan );
		if ( ! $labels ) {
			return '<span class="nrseo-badge nrseo-sent">' . esc_html__( 'Looks good', 'nice-rank-seo' ) . '</span>';
		}
		$out = '';
		foreach ( $labels as $i => $label ) {
			$out .= '<span class="nrseo-badge nrseo-' . esc_attr( $label[1] ) . ( $i >= 2 ? ' nrseo-more' : '' ) . '">' . esc_html( $label[0] ) . '</span> ';
		}
		if ( count( $labels ) > 2 ) {
			/* translators: %d: number of further findings */
			$out .= '<button type="button" class="button-link nrseo-show-more">' . esc_html( sprintf( __( '+%d more', 'nice-rank-seo' ), count( $labels ) - 2 ) ) . '</button>';
		}
		return $out;
	}

	protected function column_title( $post ) {
		$meta    = NRSEO_Seo::get_meta( $post->ID );
		$remote  = $this->remote_for( $post );
		$keyword = '' !== $meta['keyword'] ? $meta['keyword'] : ( $remote['keyword'] ?? '' );
		$out     = '<strong>' . esc_html( '' !== $post->post_title ? $post->post_title : __( '(no title)', 'nice-rank-seo' ) ) . '</strong>';
		$out    .= '<br><span class="nrseo-muted">' . esc_html( '' !== $keyword ? $keyword : __( 'No target keyword', 'nice-rank-seo' ) ) . '</span>';
		$actions = array();
		if ( current_user_can( 'edit_post', $post->ID ) ) {
			if ( NRSEO_Seo::editable() ) {
				$actions['nrseo-edit'] = sprintf(
					'<button type="button" class="button-link nrseo-edit-seo" data-id="%d" data-title="%s" data-description="%s" data-fallback="%s">%s</button>',
					$post->ID,
					esc_attr( $meta['title'] ),
					esc_attr( $meta['description'] ),
					esc_attr( $post->post_title ),
					esc_html__( 'Edit search listing', 'nice-rank-seo' )
				);
			}
			$actions['edit'] = '<a href="' . esc_url( (string) get_edit_post_link( $post->ID ) ) . '">' . esc_html__( 'Edit page', 'nice-rank-seo' ) . '</a>';
		}
		$actions['view'] = '<a href="' . esc_url( (string) get_permalink( $post ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'View', 'nice-rank-seo' ) . '</a>';
		return $out . $this->row_actions( $actions );
	}

	protected function column_issues( $post ) {
		return '<span class="nrseo-issues" data-id="' . (int) $post->ID . '">' . self::issues_html( $post->ID ) . '</span>';
	}

	protected function column_words( $post ) {
		$words = get_post_meta( $post->ID, '_nrseo_words', true );
		return '' === $words ? '<span class="nrseo-muted">–</span>' : esc_html( number_format_i18n( (int) $words ) );
	}

	private function remote_number( $post, $key, $decimals ) {
		$remote = $this->remote_for( $post );
		if ( ! isset( $remote[ $key ] ) ) {
			return '<span class="nrseo-muted" title="' . esc_attr__( 'Not available yet', 'nice-rank-seo' ) . '">–</span>';
		}
		return esc_html( number_format_i18n( $remote[ $key ], $decimals ) );
	}

	protected function column_clicks( $post ) {
		return $this->remote_number( $post, 'clicks', 0 );
	}

	protected function column_position( $post ) {
		return $this->remote_number( $post, 'position', 1 );
	}
}
