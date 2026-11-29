<?php
/**
 * Leads: saved on this site first, then sent to Nice Rank with retries. Also privacy tools and retention.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Leads {

	const MAX_ATTEMPTS = 10;
	const BATCH        = 20;

	public static function init() {
		add_action( 'nrseo_sync_leads', array( __CLASS__, 'sync' ) );
		add_action( 'nrseo_daily', array( __CLASS__, 'purge_old' ) );
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_eraser' ) );
		add_action( 'admin_init', array( __CLASS__, 'privacy_policy_text' ) );
	}

	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'nrseo_leads';
	}

	private static function clip( $value, $max ) {
		$value = (string) $value;
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max ) : substr( $value, 0, $max );
	}

	/**
	 * Saves one lead. Needs a valid email or a phone number, otherwise it is not a lead and nothing is saved.
	 *
	 * @param array $lead source, form_id, form_name, name, email, phone, message, fields (label => value),
	 *                    page_url, landing_url, referrer, utm, email_opt_in, consent_text.
	 * @return int|false Row id, or false when not saved.
	 */
	public static function add( array $lead ) {
		global $wpdb;
		$email = sanitize_email( $lead['email'] ?? '' );
		if ( '' !== $email && ! is_email( $email ) ) {
			$email = '';
		}
		$phone = self::clip( sanitize_text_field( $lead['phone'] ?? '' ), 40 );
		if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 7 ) {
			$phone = '';
		}
		if ( '' === $email && '' === $phone ) {
			return false;
		}
		$fields = array();
		foreach ( (array) ( $lead['fields'] ?? array() ) as $label => $value ) {
			if ( count( $fields ) >= 40 ) {
				break;
			}
			$fields[ self::clip( sanitize_text_field( (string) $label ), 120 ) ] = self::clip( sanitize_textarea_field( (string) $value ), 2000 );
		}
		$utm = array();
		foreach ( (array) ( $lead['utm'] ?? array() ) as $k => $v ) {
			if ( count( $utm ) >= 10 ) {
				break;
			}
			$utm[ self::clip( sanitize_key( $k ), 40 ) ] = self::clip( sanitize_text_field( (string) $v ), 200 );
		}
		$opt_in = ! empty( $lead['email_opt_in'] ) && '' !== $email;
		$row    = array(
			'uid'          => md5( wp_generate_uuid4() . microtime( true ) ),
			'created_gmt'  => current_time( 'mysql', true ),
			'source'       => self::clip( sanitize_key( $lead['source'] ?? '' ), 40 ),
			'form_id'      => self::clip( sanitize_text_field( (string) ( $lead['form_id'] ?? '' ) ), 60 ),
			'form_name'    => self::clip( sanitize_text_field( (string) ( $lead['form_name'] ?? '' ) ), 190 ),
			'name'         => self::clip( sanitize_text_field( (string) ( $lead['name'] ?? '' ) ), 200 ),
			'email'        => self::clip( $email, 190 ),
			'phone'        => $phone,
			'message'      => self::clip( sanitize_textarea_field( (string) ( $lead['message'] ?? '' ) ), 5000 ),
			'fields'       => wp_json_encode( $fields ),
			'page_url'     => self::clip( esc_url_raw( (string) ( $lead['page_url'] ?? '' ) ), 500 ),
			'landing_url'  => self::clip( esc_url_raw( (string) ( $lead['landing_url'] ?? '' ) ), 500 ),
			'referrer'     => self::clip( esc_url_raw( (string) ( $lead['referrer'] ?? '' ) ), 500 ),
			'utm'          => wp_json_encode( $utm ),
			'email_opt_in' => $opt_in ? 1 : 0,
			'consent_text' => $opt_in ? self::clip( sanitize_textarea_field( (string) ( $lead['consent_text'] ?? '' ) ), 1000 ) : '',
			'status'       => 'pending',
		);
		if ( ! $wpdb->insert( self::table(), $row ) ) { // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			return false;
		}
		$id = (int) $wpdb->insert_id;
		if ( NRSEO_Connect::is_connected() ) {
			wp_schedule_single_event( time(), 'nrseo_sync_leads' );
		}
		self::notify( $row );
		do_action( 'nrseo_lead_saved', $id, $row );
		return $id;
	}

	/**
	 * Emails a new lead from the Nice Rank form to the address in Settings. Other form plugins send their own
	 * emails, so they are left alone to avoid two emails for one lead.
	 */
	private static function notify( array $row ) {
		$to = sanitize_email( (string) nrseo_settings()['notify_email'] );
		if ( 'nice_rank' !== $row['source'] || ! is_email( $to ) ) {
			return;
		}
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lines = array();
		foreach ( array(
			__( 'Name', 'nice-rank-seo' )    => $row['name'],
			__( 'Email', 'nice-rank-seo' )   => $row['email'],
			__( 'Phone', 'nice-rank-seo' )   => $row['phone'],
			__( 'Message', 'nice-rank-seo' ) => $row['message'],
			__( 'Page', 'nice-rank-seo' )    => $row['page_url'],
		) as $label => $value ) {
			if ( '' !== (string) $value ) {
				$lines[] = $label . ': ' . $value;
			}
		}
		if ( $row['email_opt_in'] ) {
			$lines[] = __( 'Agreed to marketing emails', 'nice-rank-seo' ) . ': ' . ( '' !== (string) $row['consent_text'] ? $row['consent_text'] : __( 'Yes', 'nice-rank-seo' ) );
		}
		$lines[] = '';
		$lines[] = __( 'See all leads:', 'nice-rank-seo' ) . ' ' . admin_url( 'admin.php?page=nice-rank-leads' );
		$headers = array();
		// Replying goes to the person who sent the form. The address was validated when the lead was saved.
		if ( is_email( $row['email'] ) ) {
			$headers[] = 'Reply-To: ' . $row['email'];
		}
		/* translators: 1: form name, 2: site name */
		$subject = sprintf( __( 'New lead from %1$s on %2$s', 'nice-rank-seo' ), '' !== $row['form_name'] ? $row['form_name'] : __( 'your form', 'nice-rank-seo' ), $site );
		wp_mail( $to, str_replace( array( "\r", "\n" ), ' ', $subject ), implode( "\n", $lines ), $headers );
	}

	/** Sends waiting leads, up to one batch. Safe to call often: it locks itself. */
	public static function sync() {
		global $wpdb;
		if ( ! NRSEO_Connect::is_connected() || get_transient( 'nrseo_sync_lock' ) ) {
			return;
		}
		set_transient( 'nrseo_sync_lock', 1, 60 );
		$table = self::table();
		$now   = current_time( 'mysql', true );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE status = 'pending' AND ( next_attempt_gmt IS NULL OR next_attempt_gmt <= %s ) ORDER BY id ASC LIMIT %d", $now, self::BATCH ), ARRAY_A ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		if ( ! $rows ) {
			delete_transient( 'nrseo_sync_lock' );
			return;
		}
		$payload = array();
		foreach ( $rows as $r ) {
			$payload[] = array(
				'uid'          => $r['uid'],
				'form_plugin'  => $r['source'],
				'form_id'      => $r['form_id'],
				'form_name'    => $r['form_name'],
				'name'         => $r['name'],
				'email'        => $r['email'],
				'phone'        => $r['phone'],
				'message'      => (string) $r['message'],
				'fields'       => (object) ( json_decode( (string) $r['fields'], true ) ?: array() ),
				'page_url'     => $r['page_url'],
				'landing_url'  => $r['landing_url'],
				'referrer'     => $r['referrer'],
				'utm'          => (object) ( json_decode( (string) $r['utm'], true ) ?: array() ),
				'email_opt_in' => (bool) $r['email_opt_in'],
				'consent_text' => (string) $r['consent_text'],
				'submitted_at' => gmdate( 'c', strtotime( $r['created_gmt'] . ' UTC' ) ),
			);
		}
		$reply = NRSEO_Api::request( 'POST', '/api/public/wp/leads', array( 'leads' => $payload ) );
		if ( is_wp_error( $reply ) ) {
			$data  = (array) $reply->get_error_data();
			$retry = max( 0, (int) ( $data['retry_after'] ?? 0 ) );
			foreach ( $rows as $r ) {
				self::retry_later( $r, $reply->get_error_message(), $retry );
			}
			delete_transient( 'nrseo_sync_lock' );
			return;
		}
		$by_uid = array();
		foreach ( (array) ( $reply['results'] ?? array() ) as $res ) {
			if ( is_array( $res ) && isset( $res['uid'] ) ) {
				$by_uid[ (string) $res['uid'] ] = $res;
			}
		}
		foreach ( $rows as $r ) {
			$res    = $by_uid[ $r['uid'] ] ?? null;
			$status = is_array( $res ) ? (string) ( $res['status'] ?? '' ) : '';
			if ( 'accepted' === $status || 'duplicate' === $status ) {
				$wpdb->update( // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
					$table,
					array(
						'status'     => 'sent',
						'sent_gmt'   => current_time( 'mysql', true ),
						'last_error' => '',
					),
					array( 'id' => $r['id'] )
				);
			} elseif ( 'refused' === $status ) {
				// Nice Rank looked at it and said no. Trying again by itself would not help.
				$wpdb->update( // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
					$table,
					array(
						'status'     => 'failed',
						'attempts'   => (int) $r['attempts'] + 1,
						'last_error' => self::refusal_text( (string) ( $res['reason'] ?? '' ) ),
					),
					array( 'id' => $r['id'] )
				);
			} else {
				self::retry_later( $r, __( 'Nice Rank did not confirm this lead. It will be tried again.', 'nice-rank-seo' ), 0 );
			}
		}
		delete_transient( 'nrseo_sync_lock' );
		$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = 'pending' AND ( next_attempt_gmt IS NULL OR next_attempt_gmt <= %s )", current_time( 'mysql', true ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		if ( $left > 0 ) {
			wp_schedule_single_event( time() + 30, 'nrseo_sync_leads' );
		}
	}

	/** Waits 5 minutes, then doubles each time up to a day. After the last try the lead is marked failed. */
	private static function retry_later( array $row, $message, $retry_after ) {
		global $wpdb;
		$attempts = (int) $row['attempts'] + 1;
		$delay    = max( (int) $retry_after, min( DAY_IN_SECONDS, 5 * MINUTE_IN_SECONDS * pow( 2, $attempts - 1 ) ) );
		$wpdb->update( // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			self::table(),
			array(
				'attempts'         => $attempts,
				'last_error'       => self::clip( $message, 255 ),
				'status'           => $attempts >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
				'next_attempt_gmt' => gmdate( 'Y-m-d H:i:s', time() + $delay ),
			),
			array( 'id' => $row['id'] )
		);
	}

	public static function refusal_text( $reason ) {
		$map = array(
			'contact_limit'           => __( 'The contact limit on this client’s Nice Rank package has been reached. The lead is saved here.', 'nice-rank-seo' ),
			'invalid_email'           => __( 'Nice Rank did not accept the email address.', 'nice-rank-seo' ),
			'invalid_phone'           => __( 'Nice Rank did not accept the phone number.', 'nice-rank-seo' ),
			'email_or_phone_required' => __( 'The lead has no email address or phone number.', 'nice-rank-seo' ),
			'client_inactive'         => __( 'This client’s Nice Rank account is not active.', 'nice-rank-seo' ),
		);
		return $map[ sanitize_key( $reason ) ] ?? __( 'Nice Rank did not accept this lead. It is saved here.', 'nice-rank-seo' );
	}

	/** Puts leads back in the queue. */
	public static function resend( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$table = self::table();
		$in    = implode( ',', $ids );
		$n     = (int) $wpdb->query( "UPDATE {$table} SET status = 'pending', attempts = 0, last_error = '', next_attempt_gmt = NULL WHERE status <> 'sent' AND id IN ({$in})" ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		wp_schedule_single_event( time(), 'nrseo_sync_leads' );
		return $n;
	}

	public static function delete( array $ids ) {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return 0;
		}
		$table = self::table();
		$in    = implode( ',', $ids );
		return (int) $wpdb->query( "DELETE FROM {$table} WHERE id IN ({$in})" ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
	}

	/** Counts by status, plus 'all' and 'month' (received this calendar month, site time). */
	public static function counts() {
		global $wpdb;
		$table = self::table();
		$out   = array(
			'all'     => 0,
			'pending' => 0,
			'sent'    => 0,
			'failed'  => 0,
			'month'   => 0,
		);
		foreach ( (array) $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$table} GROUP BY status", ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			if ( isset( $out[ $r['status'] ] ) ) {
				$out[ $r['status'] ] = (int) $r['n'];
			}
			$out['all'] += (int) $r['n'];
		}
		$month_start  = get_gmt_from_date( wp_date( 'Y-m-01 00:00:00' ) );
		$out['month'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE created_gmt >= %s", $month_start ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		return $out;
	}

	/**
	 * Leads received per day (site time) for the last $days days, oldest first, plus the total for the $days before.
	 *
	 * @return array { series: date => count, total: int, before: int }
	 */
	public static function daily( $days = 28 ) {
		global $wpdb;
		$table  = self::table();
		$series = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$series[ wp_date( 'Y-m-d', time() - $i * DAY_IN_SECONDS ) ] = 0;
		}
		$first  = (string) array_key_first( $series );
		$start  = strtotime( get_gmt_from_date( $first . ' 00:00:00' ) . ' UTC' );
		$before = $start - $days * DAY_IN_SECONDS;
		$rows   = $wpdb->get_col( $wpdb->prepare( "SELECT created_gmt FROM {$table} WHERE created_gmt >= %s ORDER BY id DESC LIMIT 20000", gmdate( 'Y-m-d H:i:s', $before ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		$prev   = 0;
		foreach ( (array) $rows as $gmt ) {
			$ts = strtotime( $gmt . ' UTC' );
			if ( $ts < $start ) {
				++$prev;
				continue;
			}
			$day = wp_date( 'Y-m-d', $ts );
			if ( isset( $series[ $day ] ) ) {
				++$series[ $day ];
			}
		}
		return array(
			'series' => $series,
			'total'  => array_sum( $series ),
			'before' => $prev,
		);
	}

	/** Deletes sent leads older than the retention setting. 0 keeps them. */
	public static function purge_old() {
		global $wpdb;
		$days = (int) nrseo_settings()['retention_days'];
		if ( $days <= 0 ) {
			return;
		}
		$table  = self::table();
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );
		if ( nrseo_standalone() ) {
			// Without Nice Rank there is nowhere to send leads, so the setting covers every lead.
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_gmt < %s", $cutoff ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			return;
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status = 'sent' AND created_gmt < %s", $cutoff ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
	}

	// ---- Privacy tools (Tools > Export / Erase Personal Data) ----

	public static function register_exporter( $exporters ) {
		$exporters['nice-rank-seo'] = array(
			'exporter_friendly_name' => __( 'Nice Rank leads', 'nice-rank-seo' ),
			'callback'               => array( __CLASS__, 'export_personal_data' ),
		);
		return $exporters;
	}

	public static function register_eraser( $erasers ) {
		$erasers['nice-rank-seo'] = array(
			'eraser_friendly_name' => __( 'Nice Rank leads', 'nice-rank-seo' ),
			'callback'             => array( __CLASS__, 'erase_personal_data' ),
		);
		return $erasers;
	}

	public static function export_personal_data( $email, $page = 1 ) {
		global $wpdb;
		$table = self::table();
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE email = %s ORDER BY id ASC LIMIT 500", $email ), ARRAY_A ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		$items = array();
		foreach ( (array) $rows as $r ) {
			$data = array(
				array(
					'name'  => __( 'Received', 'nice-rank-seo' ),
					'value' => $r['created_gmt'] . ' UTC',
				),
				array(
					'name'  => __( 'Form', 'nice-rank-seo' ),
					'value' => $r['form_name'],
				),
				array(
					'name'  => __( 'Name', 'nice-rank-seo' ),
					'value' => $r['name'],
				),
				array(
					'name'  => __( 'Email', 'nice-rank-seo' ),
					'value' => $r['email'],
				),
				array(
					'name'  => __( 'Phone', 'nice-rank-seo' ),
					'value' => $r['phone'],
				),
				array(
					'name'  => __( 'Message', 'nice-rank-seo' ),
					'value' => (string) $r['message'],
				),
				array(
					'name'  => __( 'Page', 'nice-rank-seo' ),
					'value' => $r['page_url'],
				),
			);
			foreach ( (array) json_decode( (string) $r['fields'], true ) as $label => $value ) {
				$data[] = array(
					'name'  => $label,
					'value' => $value,
				);
			}
			$items[] = array(
				'group_id'    => 'nrseo-leads',
				'group_label' => __( 'Nice Rank leads', 'nice-rank-seo' ),
				'item_id'     => 'nrseo-lead-' . $r['id'],
				'data'        => $data,
			);
		}
		return array(
			'data' => $items,
			'done' => true,
		);
	}

	public static function erase_personal_data( $email, $page = 1 ) {
		global $wpdb;
		$table   = self::table();
		$removed = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE email = %s", $email ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		return array(
			'items_removed'  => $removed,
			'items_retained' => false,
			'messages'       => $removed ? array( __( 'Leads already sent to Nice Rank must be removed there too.', 'nice-rank-seo' ) ) : array(),
			'done'           => true,
		);
	}

	public static function privacy_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		wp_add_privacy_policy_content(
			'Nice Rank Connect',
			wp_kses_post( '<p>' . __( 'When you send a form on this site, the details you enter, the page you were on, the page you first arrived at and where you came from are saved on this site so we can reply to you. If this site is connected to Nice Rank, our marketing platform, they are also sent there. If you tick a box to receive marketing emails, the wording you agreed to is recorded with it. A cookie named <code>nrseo_attr</code> remembers the first page you visited and where you came from for 30 days.', 'nice-rank-seo' ) . '</p>' )
		);
	}
}
