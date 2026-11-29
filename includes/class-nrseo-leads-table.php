<?php
/**
 * The Leads list.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

class NRSEO_Leads_Table extends WP_List_Table {

	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'lead',
				'plural'   => 'leads',
				'ajax'     => false,
			)
		);
	}

	public static function source_name( $source ) {
		$names = array(
			'cf7'         => 'Contact Form 7',
			'wpforms'     => 'WPForms',
			'gravity'     => 'Gravity Forms',
			'elementor'   => 'Elementor',
			'fluent'      => 'Fluent Forms',
			'woocommerce' => 'WooCommerce',
			'nice_rank'   => 'Nice Rank form',
		);
		return $names[ $source ] ?? $source;
	}

	public static function status_label( $status ) {
		$labels = array(
			'pending' => nrseo_standalone() ? __( 'Saved', 'nice-rank-seo' ) : __( 'Waiting', 'nice-rank-seo' ),
			'sent'    => __( 'Sent', 'nice-rank-seo' ),
			'failed'  => __( 'Failed', 'nice-rank-seo' ),
		);
		return $labels[ $status ] ?? $status;
	}

	public function get_columns() {
		return array(
			'cb'      => '<input type="checkbox">',
			'contact' => __( 'Contact', 'nice-rank-seo' ),
			'form'    => __( 'Form', 'nice-rank-seo' ),
			'page'    => __( 'Page', 'nice-rank-seo' ),
			'created' => __( 'Received', 'nice-rank-seo' ),
			'status'  => __( 'Status', 'nice-rank-seo' ),
		);
	}

	protected function get_sortable_columns() {
		return array( 'created' => array( 'created', true ) );
	}

	protected function get_bulk_actions() {
		$actions = array(
			'resend' => __( 'Send again', 'nice-rank-seo' ),
			'delete' => __( 'Delete', 'nice-rank-seo' ),
		);
		if ( nrseo_standalone() ) {
			unset( $actions['resend'] );
		}
		return $actions;
	}

	protected function get_views() {
		$counts  = NRSEO_Leads::counts();
		$current = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification
		$base    = admin_url( 'admin.php?page=nice-rank-leads' );
		$views   = array();
		foreach ( array(
			'all'     => __( 'All', 'nice-rank-seo' ),
			'sent'    => __( 'Sent', 'nice-rank-seo' ),
			'pending' => nrseo_standalone() ? __( 'Saved', 'nice-rank-seo' ) : __( 'Waiting', 'nice-rank-seo' ),
			'failed'  => __( 'Failed', 'nice-rank-seo' ),
		) as $key => $label ) {
			if ( nrseo_standalone() && in_array( $key, array( 'sent', 'failed' ), true ) && ! $counts[ $key ] ) {
				continue;
			}
			$views[ $key ] = sprintf(
				'<a href="%s"%s>%s <span class="count">(%s)</span></a>',
				esc_url( 'all' === $key ? $base : add_query_arg( 'status', $key, $base ) ),
				$current === $key ? ' class="current" aria-current="page"' : '',
				esc_html( $label ),
				esc_html( number_format_i18n( $counts[ $key ] ) )
			);
		}
		return $views;
	}

	public function prepare_items() {
		global $wpdb;
		$table    = NRSEO_Leads::table();
		$per_page = 20;
		$where    = array( '1=1' );
		$args     = array();
		// phpcs:disable WordPress.Security.NonceVerification -- read-only list filters.
		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '';
		if ( in_array( $status, array( 'pending', 'sent', 'failed' ), true ) ) {
			$where[] = 'status = %s';
			$args[]  = $status;
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		if ( '' !== $search ) {
			$like    = '%' . $wpdb->esc_like( $search ) . '%';
			$where[] = '( name LIKE %s OR email LIKE %s OR phone LIKE %s OR form_name LIKE %s )';
			array_push( $args, $like, $like, $like, $like );
		}
		$order = isset( $_GET['order'] ) && 'asc' === strtolower( sanitize_key( wp_unslash( $_GET['order'] ) ) ) ? 'ASC' : 'DESC';
		// phpcs:enable
		$where_sql = implode( ' AND ', $where );
		$offset    = ( $this->get_pagenum() - 1 ) * $per_page;
		// phpcs:disable WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin's own table; the filter is built from fixed column names and every value is prepared.
		$count_sql   = "SELECT COUNT(*) FROM {$table} WHERE {$where_sql}";
		$total       = (int) ( $args ? $wpdb->get_var( $wpdb->prepare( $count_sql, $args ) ) : $wpdb->get_var( $count_sql ) );
		$this->items = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where_sql} ORDER BY id {$order} LIMIT %d OFFSET %d", array_merge( $args, array( $per_page, $offset ) ) ), ARRAY_A );
		// phpcs:enable
		$this->_column_headers = array( $this->get_columns(), array(), $this->get_sortable_columns(), 'contact' );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => $per_page,
			)
		);
	}

	public function no_items() {
		esc_html_e( 'No leads yet. When someone sends a form on this site, it appears here.', 'nice-rank-seo' );
	}

	protected function column_cb( $item ) {
		return '<input type="checkbox" name="lead[]" value="' . esc_attr( $item['id'] ) . '">';
	}

	protected function column_contact( $item ) {
		$name = '' !== $item['name'] ? $item['name'] : ( '' !== $item['email'] ? $item['email'] : $item['phone'] );
		$out  = '<strong>' . esc_html( $name ) . '</strong>';
		$sub  = array_filter( array( '' !== $item['name'] ? $item['email'] : '', '' !== $item['name'] || '' !== $item['email'] ? $item['phone'] : '' ) );
		if ( $sub ) {
			$out .= '<br><span class="nrseo-muted">' . esc_html( implode( ' · ', $sub ) ) . '</span>';
		}
		$fields = (array) json_decode( (string) $item['fields'], true );
		$extra  = '';
		foreach ( $fields as $label => $value ) {
			$extra .= '<dt>' . esc_html( $label ) . '</dt><dd>' . nl2br( esc_html( $value ) ) . '</dd>';
		}
		if ( $item['email_opt_in'] ) {
			$extra .= '<dt>' . esc_html__( 'Agreed to marketing emails', 'nice-rank-seo' ) . '</dt><dd>' . esc_html( '' !== (string) $item['consent_text'] ? $item['consent_text'] : __( 'Yes', 'nice-rank-seo' ) ) . '</dd>';
		}
		foreach ( array(
			'landing_url' => __( 'First page visited', 'nice-rank-seo' ),
			'referrer'    => __( 'Came from', 'nice-rank-seo' ),
		) as $key => $label ) {
			if ( '' !== $item[ $key ] ) {
				$extra .= '<dt>' . esc_html( $label ) . '</dt><dd>' . esc_html( $item[ $key ] ) . '</dd>';
			}
		}
		if ( '' !== $extra ) {
			$out .= '<details class="nrseo-details"><summary>' . esc_html__( 'Details', 'nice-rank-seo' ) . '</summary><dl>' . $extra . '</dl></details>';
		}
		$actions = array();
		if ( 'sent' !== $item['status'] && ! nrseo_standalone() ) {
			$actions['resend'] = '<a href="' . esc_url( $this->action_url( 'resend', $item['id'] ) ) . '">' . esc_html__( 'Send again', 'nice-rank-seo' ) . '</a>';
		}
		$actions['delete'] = '<a class="nrseo-confirm" data-confirm="' . esc_attr__( 'Delete this lead from this site? This can’t be undone.', 'nice-rank-seo' ) . '" href="' . esc_url( $this->action_url( 'delete', $item['id'] ) ) . '">' . esc_html__( 'Delete', 'nice-rank-seo' ) . '</a>';
		return $out . $this->row_actions( $actions );
	}

	private function action_url( $action, $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=nrseo_leads_action&do=' . $action . '&lead[]=' . (int) $id ), 'nrseo_leads_action' );
	}

	protected function column_form( $item ) {
		return esc_html( '' !== $item['form_name'] ? $item['form_name'] : __( 'Form', 'nice-rank-seo' ) ) . '<br><span class="nrseo-muted">' . esc_html( self::source_name( $item['source'] ) ) . '</span>';
	}

	protected function column_page( $item ) {
		if ( '' === $item['page_url'] ) {
			return '<span class="nrseo-muted">' . esc_html__( 'Not recorded', 'nice-rank-seo' ) . '</span>';
		}
		$path = (string) wp_parse_url( $item['page_url'], PHP_URL_PATH );
		return '<a href="' . esc_url( $item['page_url'] ) . '" target="_blank" rel="noopener">' . esc_html( '' !== $path ? $path : '/' ) . '</a>';
	}

	protected function column_created( $item ) {
		$ts = strtotime( $item['created_gmt'] . ' UTC' );
		/* translators: %s: time span such as "5 mins" */
		$text = time() - $ts < DAY_IN_SECONDS ? sprintf( __( '%s ago', 'nice-rank-seo' ), human_time_diff( $ts ) ) : wp_date( get_option( 'date_format' ), $ts );
		return '<span title="' . esc_attr( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ts ) ) . '">' . esc_html( $text ) . '</span>';
	}

	protected function column_status( $item ) {
		$saved = nrseo_standalone() && 'pending' === $item['status'];
		$out   = '<span class="nrseo-badge nrseo-' . esc_attr( $saved ? 'sent' : $item['status'] ) . '">' . esc_html( self::status_label( $item['status'] ) ) . '</span>';
		if ( 'sent' !== $item['status'] && '' !== $item['last_error'] && ! $saved ) {
			$out .= '<br><span class="nrseo-muted">' . esc_html( $item['last_error'] ) . '</span>';
		} elseif ( 'pending' === $item['status'] && ! NRSEO_Connect::is_connected() && ! $saved ) {
			$out .= '<br><span class="nrseo-muted">' . esc_html__( 'Connect to Nice Rank to send it.', 'nice-rank-seo' ) . '</span>';
		}
		return $out;
	}
}
