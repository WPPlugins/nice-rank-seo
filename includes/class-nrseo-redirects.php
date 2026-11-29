<?php
/**
 * Redirects from old addresses to new ones, automatic redirects when a page's address changes,
 * and a log of addresses visitors asked for that don't exist.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Redirects {

	const MAX_LOG     = 1000;
	const LOG_DAYS    = 90;
	const MAX_IMPORT  = 5000;
	const PER_SCREEN  = 200;

	public static function init() {
		add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'log_404' ), 99 );
		add_action( 'post_updated', array( __CLASS__, 'on_post_updated' ), 10, 3 );
		add_action( 'nrseo_daily', array( __CLASS__, 'trim_log' ) );
		add_action( 'admin_post_nrseo_redirect_action', array( __CLASS__, 'handle_action' ) );
		add_action( 'admin_post_nrseo_redirect_export', array( __CLASS__, 'handle_export' ) );
	}

	public static function enabled() {
		return NRSEO_Frontend::on( 'redirects' );
	}

	public static function types() {
		return array(
			301 => __( '301 Moved permanently', 'nice-rank-seo' ),
			302 => __( '302 Moved for now', 'nice-rank-seo' ),
			410 => __( '410 Gone for good', 'nice-rank-seo' ),
		);
	}

	private static function table() {
		global $wpdb;
		return $wpdb->prefix . 'nrseo_redirects';
	}

	private static function log_table() {
		global $wpdb;
		return $wpdb->prefix . 'nrseo_404';
	}

	/** The path part of an address, starting with a slash and without a slash on the end. */
	public static function normalize( $raw ) {
		$path = wp_parse_url( trim( (string) $raw ), PHP_URL_PATH );
		$path = '/' . ltrim( rawurldecode( is_string( $path ) ? $path : '' ), '/' );
		$path = (string) preg_replace( '/[\x00-\x1f\x7f]/', '', $path );
		return strlen( $path ) > 1 ? rtrim( $path, '/' ) : '/';
	}

	private static function key( $path ) {
		return md5( function_exists( 'mb_strtolower' ) ? mb_strtolower( $path ) : strtolower( $path ) );
	}

	/** True when a target points back at this site (a path, or a full address on this host). */
	private static function is_local( $target ) {
		$host = wp_parse_url( $target, PHP_URL_HOST );
		return ! $host || strtolower( (string) $host ) === strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Adds a redirect, or updates the one already set for that address.
	 *
	 * @return int|WP_Error Row id.
	 */
	public static function add( $source, $target, $type = 301, $auto = false ) {
		global $wpdb;
		$source = self::normalize( $source );
		$type   = isset( self::types()[ (int) $type ] ) ? (int) $type : 301;
		$target = trim( (string) $target );
		if ( '/' === $source || strlen( $source ) > 500 ) {
			return new WP_Error( 'nrseo_source', __( 'Enter the old address as a path, such as /old-page. The home page can’t be redirected.', 'nice-rank-seo' ) );
		}
		if ( 410 === $type ) {
			$target = '';
		} else {
			// Only a path or an http(s) address: anything else with a scheme (javascript:, data: and so on) is refused.
			if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $target ) && ! preg_match( '#^https?://#i', $target ) ) {
				$target = '';
			}
			if ( '' !== $target && '/' !== $target[0] && ! preg_match( '#^https?://#i', $target ) ) {
				$target = '/' . $target;
			}
			$target = esc_url_raw( $target, array( 'http', 'https' ) );
			if ( '' === $target || strlen( $target ) > 1000 ) {
				return new WP_Error( 'nrseo_target', __( 'Enter where the old address should go: a path such as /new-page, or a full address starting with https://.', 'nice-rank-seo' ) );
			}
			if ( self::is_local( $target ) && self::key( self::normalize( $target ) ) === self::key( $source ) ) {
				return new WP_Error( 'nrseo_loop', __( 'The old and new address are the same.', 'nice-rank-seo' ) );
			}
		}
		$key = self::key( $source );
		$id  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . self::table() . ' WHERE source_key = %s', $key ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		$row = array(
			'source'  => $source,
			'target'  => $target,
			'type'    => $type,
			'enabled' => 1,
			'auto'    => $auto ? 1 : 0,
		);
		if ( $id ) {
			$wpdb->update( self::table(), $row, array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
		} else {
			$row['source_key']  = $key;
			$row['created_gmt'] = gmdate( 'Y-m-d H:i:s' );
			$wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB
			$id = (int) $wpdb->insert_id;
		}
		if ( ! $id ) {
			return new WP_Error( 'nrseo_save', __( 'The redirect could not be saved.', 'nice-rank-seo' ) );
		}
		// An address that now redirects is no longer a missing page.
		$wpdb->delete( self::log_table(), array( 'path_key' => $key ) ); // phpcs:ignore WordPress.DB
		return $id;
	}

	private static function request_path() {
		return isset( $_SERVER['REQUEST_URI'] ) ? self::normalize( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- reduced to a path.
	}

	public static function maybe_redirect() {
		global $wpdb;
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( ! self::enabled() || is_admin() || is_preview() || ! in_array( $method, array( 'GET', 'HEAD' ), true ) ) {
			return;
		}
		$path = self::request_path();
		if ( '/' === $path ) {
			return;
		}
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, target, type FROM ' . self::table() . ' WHERE source_key = %s AND enabled = 1', self::key( $path ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		if ( ! $row ) {
			return;
		}
		$type = (int) $row->type;
		if ( 410 !== $type && self::is_local( $row->target ) && self::key( self::normalize( $row->target ) ) === self::key( $path ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET hits = hits + 1, last_hit_gmt = %s WHERE id = %d', gmdate( 'Y-m-d H:i:s' ), (int) $row->id ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		if ( 410 === $type ) {
			nocache_headers();
			wp_die( esc_html__( 'This page is no longer available.', 'nice-rank-seo' ), esc_html__( 'Gone', 'nice-rank-seo' ), array( 'response' => 410 ) );
		}
		// The target was checked when it was saved and may be another site, so this is not limited to this host.
		wp_redirect( $row->target, 302 === $type ? 302 : 301, 'Nice Rank SEO' ); // phpcs:ignore WordPress.Security.SafeRedirect
		exit;
	}

	public static function log_404() {
		global $wpdb;
		if ( ! self::enabled() || ! is_404() ) {
			return;
		}
		$path = self::request_path();
		// Missing images, scripts and the like are noise, not pages.
		if ( '/' === $path || strlen( $path ) > 500 || preg_match( '/\.(?:png|jpe?g|gif|webp|avif|svg|ico|css|js|map|woff2?|ttf|eot|php|xml|txt|json)$/i', $path ) ) {
			return;
		}
		$wpdb->query( $wpdb->prepare( 'INSERT INTO ' . self::log_table() . ' (path, path_key, hits, last_seen_gmt) VALUES (%s, %s, 1, %s) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen_gmt = VALUES(last_seen_gmt)', $path, self::key( $path ), gmdate( 'Y-m-d H:i:s' ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
	}

	public static function trim_log() {
		global $wpdb;
		$t = self::log_table();
		$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE last_seen_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - self::LOG_DAYS * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		$cut = $wpdb->get_var( $wpdb->prepare( "SELECT last_seen_gmt FROM $t ORDER BY last_seen_gmt DESC LIMIT %d, 1", self::MAX_LOG ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		if ( $cut ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM $t WHERE last_seen_gmt <= %s", $cut ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		}
	}

	/** When a published page's address changes, the old address is sent to the new one. */
	public static function on_post_updated( $post_id, $after, $before ) {
		global $wpdb;
		if ( ! self::enabled() || 'publish' !== $after->post_status || 'publish' !== $before->post_status || ! in_array( $after->post_type, NRSEO_Seo::post_types(), true ) ) {
			return;
		}
		if ( $after->post_name === $before->post_name && (int) $after->post_parent === (int) $before->post_parent ) {
			return;
		}
		$old = self::normalize( (string) get_permalink( $before ) );
		$new = self::normalize( (string) get_permalink( $post_id ) );
		if ( '/' === $old || '/' === $new || self::key( $old ) === self::key( $new ) ) {
			return;
		}
		// The new address must not redirect anywhere, and older redirects go straight to the new address.
		$wpdb->delete( self::table(), array( 'source_key' => self::key( $new ) ) ); // phpcs:ignore WordPress.DB
		// The target keeps the address exactly as WordPress writes it (with its closing slash), so there is no second hop.
		$to = (string) wp_parse_url( (string) get_permalink( $post_id ), PHP_URL_PATH );
		$to = '' !== $to ? $to : $new;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET target = %s WHERE target IN (%s, %s)', $to, $old, trailingslashit( $old ) ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		self::add( $old, $to, 301, true );
	}

	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
	}

	public static function log_count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::log_table() ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
	}

	private static function notice( $type, $text, $view = '' ) {
		set_transient( 'nrseo_notice_' . get_current_user_id(), array( $type, $text ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-redirects' . ( $view ? '&view=' . $view : '' ) ) );
		exit;
	}

	public static function handle_action() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_redirect_action' );
		$do = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$id = isset( $_REQUEST['id'] ) ? absint( $_REQUEST['id'] ) : 0;
		switch ( $do ) {
			case 'add':
				$r = self::add(
					isset( $_POST['source'] ) ? sanitize_text_field( wp_unslash( $_POST['source'] ) ) : '',
					isset( $_POST['target'] ) ? sanitize_text_field( wp_unslash( $_POST['target'] ) ) : '',
					isset( $_POST['type'] ) ? absint( $_POST['type'] ) : 301
				);
				self::notice( is_wp_error( $r ) ? 'error' : 'success', is_wp_error( $r ) ? $r->get_error_message() : __( 'Redirect saved.', 'nice-rank-seo' ) );
				break;
			case 'toggle':
				$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::table() . ' SET enabled = 1 - enabled WHERE id = %d', $id ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
				self::notice( 'success', __( 'Redirect updated.', 'nice-rank-seo' ) );
				break;
			case 'delete':
				$wpdb->delete( self::table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
				self::notice( 'success', __( 'Redirect deleted.', 'nice-rank-seo' ) );
				break;
			case 'dismiss':
				$wpdb->delete( self::log_table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
				self::notice( 'success', __( 'Removed from the list.', 'nice-rank-seo' ), '404' );
				break;
			case 'clear':
				$wpdb->query( 'DELETE FROM ' . self::log_table() ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
				self::notice( 'success', __( 'The list of missing pages was cleared.', 'nice-rank-seo' ), '404' );
				break;
			case 'import':
				self::notice( ...self::import() );
				break;
		}
		self::notice( 'error', __( 'Nothing was changed.', 'nice-rank-seo' ) );
	}

	/** Reads an uploaded CSV of old address, new address, type. Returns [ notice type, text ]. */
	private static function import() {
		$file = isset( $_FILES['file']['tmp_name'] ) ? (string) $_FILES['file']['tmp_name'] : ''; // phpcs:ignore WordPress.Security -- nonce checked by the caller; the path comes from PHP.
		if ( '' === $file || ! is_uploaded_file( $file ) || filesize( $file ) > 2 * MB_IN_BYTES ) {
			return array( 'error', __( 'Choose a CSV file smaller than 2 MB.', 'nice-rank-seo' ) );
		}
		$handle = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! $handle ) {
			return array( 'error', __( 'The file could not be read.', 'nice-rank-seo' ) );
		}
		$added   = 0;
		$skipped = 0;
		$line    = 0;
		while ( ( $cells = fgetcsv( $handle ) ) !== false && $line < self::MAX_IMPORT ) { // phpcs:ignore WordPress.CodeAnalysis.AssignmentInCondition
			++$line;
			$from = sanitize_text_field( (string) ( $cells[0] ?? '' ) );
			if ( '' === $from || ( 1 === $line && preg_match( '/^(source|from|old)/i', ltrim( $from, "\xEF\xBB\xBF" ) ) ) ) {
				continue;
			}
			$type = (int) ( $cells[2] ?? 301 );
			$r    = self::add( $from, sanitize_text_field( (string) ( $cells[1] ?? '' ) ), $type ? $type : 301 );
			if ( is_wp_error( $r ) ) {
				++$skipped;
			} else {
				++$added;
			}
		}
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		/* translators: 1: redirects saved, 2: rows skipped */
		return array( $added ? 'success' : 'error', sprintf( __( '%1$d redirects saved, %2$d rows skipped.', 'nice-rank-seo' ), $added, $skipped ) );
	}

	public static function handle_export() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_redirect_export' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="redirects-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fputcsv( $out, array( 'source', 'target', 'type' ) );
		foreach ( (array) $wpdb->get_results( 'SELECT source, target, type FROM ' . self::table() . ' ORDER BY id ASC', ARRAY_N ) as $row ) { // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			// A leading apostrophe stops a spreadsheet treating a cell as a formula.
			fputcsv( $out, array_map( static function ( $cell ) {
				return preg_match( '/^[=+\-@\t\r]/', (string) $cell ) ? "'" . $cell : $cell;
			}, $row ) );
		}
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	private static function action_url( $do, $id = 0 ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=nrseo_redirect_action&do=' . $do . ( $id ? '&id=' . (int) $id : '' ) ), 'nrseo_redirect_action' );
	}

	private static function when( $gmt ) {
		$time = $gmt ? strtotime( $gmt . ' UTC' ) : 0;
		/* translators: %s: time span such as "5 mins" */
		return $time ? sprintf( __( '%s ago', 'nice-rank-seo' ), human_time_diff( $time ) ) : '—';
	}

	public static function page() {
		global $wpdb;
		$view = isset( $_GET['view'] ) && '404' === $_GET['view'] ? '404' : 'list'; // phpcs:ignore WordPress.Security.NonceVerification
		$base = admin_url( 'admin.php?page=nice-rank-redirects' );
		NRSEO_UI::open( 'nice-rank-redirects' );
		if ( ! self::enabled() ) {
			NRSEO_UI::banner( 'warn', __( 'Redirects are switched off, so none of these are in use and missing pages are not being recorded.', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-settings' ), __( 'Switch them on in Settings', 'nice-rank-seo' ) );
		}
		$missing = self::log_count();
		$tabs    = '<nav class="nrseo-tabs" aria-label="' . esc_attr__( 'Redirects', 'nice-rank-seo' ) . '"><a href="' . esc_url( $base ) . '"' . ( 'list' === $view ? ' class="is-current" aria-current="page"' : '' ) . '>' . esc_html__( 'Redirects', 'nice-rank-seo' ) . ' <span class="nrseo-count">' . esc_html( number_format_i18n( self::count() ) ) . '</span></a><a href="' . esc_url( $base . '&view=404' ) . '"' . ( '404' === $view ? ' class="is-current" aria-current="page"' : '' ) . '>' . esc_html__( 'Missing pages', 'nice-rank-seo' ) . ' <span class="nrseo-count">' . esc_html( number_format_i18n( $missing ) ) . '</span></a></nav>';

		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'Redirects', 'nice-rank-seo' ), __( 'Send visitors and search engines from an old address to the right page, so links and rankings are not lost.', 'nice-rank-seo' ) );
		echo wp_kses( '<div class="nrseo-card-pad">' . $tabs, nrseo_allowed_html() );

		if ( '404' === $view ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id, path, hits, last_seen_gmt FROM ' . self::log_table() . ' ORDER BY hits DESC, last_seen_gmt DESC LIMIT %d', self::PER_SCREEN ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			if ( ! $rows ) {
				echo '<p class="nrseo-empty">' . esc_html__( 'No missing pages have been asked for. Addresses that visitors or search engines try and that don’t exist will be listed here.', 'nice-rank-seo' ) . '</p>';
			} else {
				echo '<div class="nrseo-table-wrap"><table class="nrseo-table"><thead><tr><th>' . esc_html__( 'Address', 'nice-rank-seo' ) . '</th><th class="is-num">' . esc_html__( 'Visits', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Last asked for', 'nice-rank-seo' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $rows as $row ) {
					echo '<tr><td class="nrseo-path">' . esc_html( $row->path ) . '</td><td class="is-num">' . esc_html( number_format_i18n( (int) $row->hits ) ) . '</td><td>' . esc_html( self::when( $row->last_seen_gmt ) ) . '</td><td class="is-num nrseo-row-actions"><a class="nrseo-link" href="' . esc_url( add_query_arg( 'from', rawurlencode( $row->path ), $base ) ) . '">' . esc_html__( 'Redirect', 'nice-rank-seo' ) . '</a> <a class="nrseo-link" href="' . esc_url( self::action_url( 'dismiss', $row->id ) ) . '">' . esc_html__( 'Dismiss', 'nice-rank-seo' ) . '</a></td></tr>';
				}
				echo '</tbody></table></div><p><a class="nrseo-btn nrseo-confirm" data-confirm="' . esc_attr__( 'Clear the whole list of missing pages?', 'nice-rank-seo' ) . '" href="' . esc_url( self::action_url( 'clear' ) ) . '">' . esc_html__( 'Clear the list', 'nice-rank-seo' ) . '</a></p>';
			}
			echo '</div></section>';
			NRSEO_UI::close();
			return;
		}

		$from = isset( $_GET['from'] ) ? self::normalize( sanitize_text_field( wp_unslash( $_GET['from'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		echo '<form class="nrseo-redirect-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_redirect_action"><input type="hidden" name="do" value="add">';
		wp_nonce_field( 'nrseo_redirect_action' );
		echo '<div class="nrseo-field"><label for="nrseo-r-source">' . esc_html__( 'Old address', 'nice-rank-seo' ) . '</label><input class="nrseo-input" type="text" id="nrseo-r-source" name="source" value="' . esc_attr( '/' === $from ? '' : $from ) . '" placeholder="/old-page" required></div>';
		echo '<div class="nrseo-field"><label for="nrseo-r-target">' . esc_html__( 'New address', 'nice-rank-seo' ) . '</label><input class="nrseo-input" type="text" id="nrseo-r-target" name="target" placeholder="/new-page"></div>';
		echo '<div class="nrseo-field"><label for="nrseo-r-type">' . esc_html__( 'Type', 'nice-rank-seo' ) . '</label><select class="nrseo-input" id="nrseo-r-type" name="type">';
		foreach ( self::types() as $code => $label ) {
			echo '<option value="' . (int) $code . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></div><div class="nrseo-field"><button type="submit" class="nrseo-btn nrseo-btn-primary">' . esc_html__( 'Add redirect', 'nice-rank-seo' ) . '</button></div></form>';
		echo '<p class="nrseo-help">' . esc_html__( 'Changing a published page’s address in WordPress adds its redirect for you. “Gone for good” needs no new address.', 'nice-rank-seo' ) . '</p>';

		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$like   = '%' . $wpdb->esc_like( $search ) . '%';
		$rows   = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::table() . ' WHERE source LIKE %s OR target LIKE %s ORDER BY id DESC LIMIT %d', $like, $like, self::PER_SCREEN ) ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		$types  = self::types();
		if ( $rows || '' !== $search ) {
			echo '<form class="nrseo-inline-form nrseo-search" method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="nice-rank-redirects"><label class="screen-reader-text" for="nrseo-r-search">' . esc_html__( 'Search redirects', 'nice-rank-seo' ) . '</label><input class="nrseo-input" type="search" id="nrseo-r-search" name="s" value="' . esc_attr( $search ) . '"><button type="submit" class="nrseo-btn">' . esc_html__( 'Search', 'nice-rank-seo' ) . '</button></form>';
		}
		if ( ! $rows ) {
			echo '<p class="nrseo-empty">' . esc_html( '' !== $search ? __( 'No redirects match that search.', 'nice-rank-seo' ) : __( 'No redirects yet. Add the first one above.', 'nice-rank-seo' ) ) . '</p>';
		} else {
			echo '<div class="nrseo-table-wrap"><table class="nrseo-table"><thead><tr><th>' . esc_html__( 'Old address', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'New address', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Type', 'nice-rank-seo' ) . '</th><th class="is-num">' . esc_html__( 'Used', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Last used', 'nice-rank-seo' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$on = (int) $row->enabled;
				echo '<tr' . ( $on ? '' : ' class="is-off"' ) . '><td class="nrseo-path">' . esc_html( $row->source ) . ( (int) $row->auto ? ' <span class="nrseo-pill">' . esc_html__( 'Automatic', 'nice-rank-seo' ) . '</span>' : '' ) . ( $on ? '' : ' <span class="nrseo-badge nrseo-pending">' . esc_html__( 'Off', 'nice-rank-seo' ) . '</span>' ) . '</td><td class="nrseo-path">' . ( '' !== $row->target ? esc_html( $row->target ) : '—' ) . '</td><td>' . esc_html( (string) (int) $row->type ) . '</td><td class="is-num">' . esc_html( number_format_i18n( (int) $row->hits ) ) . '</td><td>' . esc_html( self::when( $row->last_hit_gmt ) ) . '</td><td class="is-num nrseo-row-actions"><a class="nrseo-link" href="' . esc_url( self::action_url( 'toggle', $row->id ) ) . '">' . esc_html( $on ? __( 'Switch off', 'nice-rank-seo' ) : __( 'Switch on', 'nice-rank-seo' ) ) . '</a> <a class="nrseo-link nrseo-confirm" data-confirm="' . esc_attr__( 'Delete this redirect?', 'nice-rank-seo' ) . '" href="' . esc_url( self::action_url( 'delete', $row->id ) ) . '">' . esc_html__( 'Delete', 'nice-rank-seo' ) . '</a></td></tr>';
			}
			echo '</tbody></table></div>';
			if ( count( $rows ) >= self::PER_SCREEN ) {
				/* translators: %d: number of rows */
				echo '<p class="nrseo-muted">' . esc_html( sprintf( __( 'Showing the newest %d. Search to find others.', 'nice-rank-seo' ), self::PER_SCREEN ) ) . '</p>';
			}
		}
		echo '</div></section>';

		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'Import and export', 'nice-rank-seo' ), __( 'A CSV file with three columns: old address, new address, type (301, 302 or 410).', 'nice-rank-seo' ), NRSEO_Admin::button( __( 'Export CSV', 'nice-rank-seo' ), wp_nonce_url( admin_url( 'admin-post.php?action=nrseo_redirect_export' ), 'nrseo_redirect_export' ), 'download' ), 2 );
		echo '<div class="nrseo-card-pad"><form class="nrseo-inline-form" method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_redirect_action"><input type="hidden" name="do" value="import">';
		wp_nonce_field( 'nrseo_redirect_action' );
		echo '<label class="screen-reader-text" for="nrseo-r-file">' . esc_html__( 'CSV file', 'nice-rank-seo' ) . '</label><input type="file" id="nrseo-r-file" name="file" accept=".csv,text/csv" required><button type="submit" class="nrseo-btn">' . esc_html__( 'Import', 'nice-rank-seo' ) . '</button></form></div></section>';
		NRSEO_UI::close();
	}
}
