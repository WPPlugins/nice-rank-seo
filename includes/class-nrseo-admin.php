<?php
/**
 * The Nice Rank SEO screens in wp-admin: Dashboard, Task list, Leads, SEO pages, Setup and Settings.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Admin {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'hide_inner_pages' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'admin_body_class', array( __CLASS__, 'body_class' ) );
		add_action( 'admin_post_nrseo_save_settings', array( __CLASS__, 'save_settings' ) );
		add_action( 'admin_post_nrseo_leads_action', array( __CLASS__, 'leads_action' ) );
		add_action( 'admin_post_nrseo_export_leads', array( __CLASS__, 'export_leads' ) );
		add_action( 'admin_post_nrseo_sync_now', array( __CLASS__, 'sync_now' ) );
		add_action( 'admin_post_nrseo_set_standalone', array( __CLASS__, 'set_standalone' ) );
		add_action( 'wp_ajax_nrseo_scan', array( __CLASS__, 'ajax_scan' ) );
		add_action( 'wp_ajax_nrseo_save_seo', array( __CLASS__, 'ajax_save_seo' ) );
	}

	private static function current_page() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return 0 === strpos( $page, 'nice-rank' ) ? $page : '';
	}

	public static function body_class( $classes ) {
		return self::current_page() ? $classes . ' nrseo-admin' : $classes;
	}

	public static function menu() {
		add_menu_page( 'Nice Rank SEO', 'Nice Rank SEO', 'edit_posts', 'nice-rank', array( __CLASS__, 'page_dashboard' ), 'none', 58 ); // The icon is the Nice Rank mark, set in assets/menu.css.
		$callbacks = array(
			'nice-rank'          => 'page_dashboard',
			'nice-rank-tasks'    => 'page_tasks',
			'nice-rank-leads'    => 'page_leads',
			'nice-rank-seo'      => 'page_seo',
			'nice-rank-setup'    => 'page_setup',
			'nice-rank-settings' => 'page_settings',
		);
		$own = array(
			'nice-rank-redirects' => array( 'NRSEO_Redirects', 'page' ),
			'nice-rank-local'     => array( 'NRSEO_Local', 'page' ),
			'nice-rank-robots'    => array( 'NRSEO_Robots', 'page' ),
		);
		foreach ( NRSEO_UI::pages() as $slug => $page ) {
			$label = $page[0];
			if ( 'nice-rank-leads' === $slug ) {
				$waiting = NRSEO_Leads::counts();
				$n       = nrseo_standalone() ? $waiting['failed'] : $waiting['pending'] + $waiting['failed'];
				$label  .= $n ? ' <span class="awaiting-mod">' . esc_html( number_format_i18n( $n ) ) . '</span>' : '';
			}
			add_submenu_page( 'nice-rank', $page[0] . ' ‹ Nice Rank SEO', $label, $page[2], $slug, $own[ $slug ] ?? array( __CLASS__, $callbacks[ $slug ] ) );
		}
	}

	/** Screens listed in the Nice Rank menu beside the page are left out of the WordPress sidebar, so nothing is listed twice. */
	public static function hide_inner_pages() {
		$rules = array();
		foreach ( NRSEO_UI::pages() as $slug => $page ) {
			if ( 'inner' === $page[3] ) {
				$rules[] = '#toplevel_page_nice-rank .wp-submenu a[href$="page=' . $slug . '"]';
			}
		}
		// The sidebar icon, on every admin screen; the rule that hides the doubled-up items is attached to it.
		wp_enqueue_style( 'nrseo-menu', NRSEO_URL . 'assets/menu.css', array(), NRSEO_VERSION );
		if ( $rules ) {
			wp_add_inline_style( 'nrseo-menu', implode( ',', $rules ) . '{display:none}' );
		}
	}

	public static function assets() {
		$page = self::current_page();
		if ( ! $page ) {
			return;
		}
		if ( 'nice-rank-settings' === $page ) {
			wp_enqueue_media();
		}
		wp_enqueue_style( 'nrseo-admin', NRSEO_URL . 'assets/admin.css', array(), NRSEO_VERSION );
		wp_enqueue_script( 'nrseo-admin', NRSEO_URL . 'assets/admin.js', array(), NRSEO_VERSION, true );
		wp_localize_script(
			'nrseo-admin',
			'nrseoAdmin',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( 'nrseo_admin' ),
				'max'   => array(
					'title' => NRSEO_Seo::TITLE_MAX,
					'desc'  => NRSEO_Seo::DESC_MAX,
				),
				'text'  => array(
					'blocked'  => __( 'Your browser blocked the pop-up. Allow pop-ups for this site and press Connect again, or use a pairing code below.', 'nice-rank-seo' ),
					'scanning' => __( 'Scanning', 'nice-rank-seo' ),
					'of'       => __( 'of', 'nice-rank-seo' ),
					'scanFail' => __( 'The scan stopped. Press Scan to carry on.', 'nice-rank-seo' ),
					'saveFail' => __( 'Couldn’t save. Try again.', 'nice-rank-seo' ),
					'title'    => __( 'Search title', 'nice-rank-seo' ),
					'desc'     => __( 'Description', 'nice-rank-seo' ),
					'save'     => __( 'Save', 'nice-rank-seo' ),
					'cancel'   => __( 'Cancel', 'nice-rank-seo' ),
					'titleTip' => __( 'Leave empty to use the template.', 'nice-rank-seo' ),
					'pick'     => __( 'Choose an image', 'nice-rank-seo' ),
					'gbpWorking' => __( 'Asking Nice Rank for your Google Business Profile…', 'nice-rank-seo' ),
					/* translators: %d: number of fields */
					'gbpDone'  => __( '%d fields filled from Google. Check them, then press Save changes.', 'nice-rank-seo' ),
					'gbpFail'  => __( 'Couldn’t get the details. Try again.', 'nice-rank-seo' ),
					'use'      => __( 'Use this image', 'nice-rank-seo' ),
				),
			)
		);
	}

	public static function button( $label, $url, $icon = '', $primary = false, $attrs = '' ) {
		return '<a class="nrseo-btn' . ( $primary ? ' nrseo-btn-primary' : '' ) . '" href="' . esc_url( $url ) . '"' . $attrs . '>' . ( $icon ? NRSEO_UI::icon( $icon, 16 ) : '' ) . esc_html( $label ) . '</a>';
	}

	// ---- The right-hand column ----

	private static function rail() {
		$conn      = NRSEO_Connect::connection();
		$connected = NRSEO_Connect::is_connected();
		$last      = NRSEO_Heartbeat::last();
		echo '<section class="nrseo-card nrseo-card-pad"><h2 class="nrseo-h3">' . esc_html__( 'Nice Rank', 'nice-rank-seo' ) . '</h2>';
		if ( $connected ) {
			echo wp_kses( '<p class="nrseo-status is-good">' . NRSEO_UI::icon( 'check', 16 ) . esc_html( '' !== ( $conn['client_name'] ?? '' ) ? sprintf( /* translators: %s: client name */ __( 'Connected to %s', 'nice-rank-seo' ), $conn['client_name'] ) : __( 'Connected', 'nice-rank-seo' ) ) . '</p>', nrseo_allowed_html() );
			echo '<p class="nrseo-muted">' . esc_html( ! empty( $last['sent'] ) ? sprintf( /* translators: %s: time span such as "3 hours" */ __( 'Last reported %s ago.', 'nice-rank-seo' ), human_time_diff( (int) $last['sent'] ) ) : __( 'Not reported yet.', 'nice-rank-seo' ) ) . '</p>';
			echo wp_kses( '<p>' . self::button( __( 'Open Nice Rank', 'nice-rank-seo' ), NRSEO_Api::app_url(), 'external', false, ' target="_blank" rel="noopener"' ) . '</p>', nrseo_allowed_html() );
		} else {
			echo '<p class="nrseo-muted">' . esc_html( nrseo_standalone() ? __( 'You’re using Nice Rank SEO on its own. With Nice Rank, leads go to your contacts, approved articles arrive as drafts, and each page shows its clicks and position.', 'nice-rank-seo' ) : __( 'Connect this site to send leads to your Nice Rank contacts and see clicks and positions for each page.', 'nice-rank-seo' ) ) . '</p>';
			if ( current_user_can( 'manage_options' ) ) {
				echo wp_kses( '<p>' . self::button( NRSEO_Connect::needs_reconnect() ? __( 'Reconnect', 'nice-rank-seo' ) : __( 'Connect', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-setup' ), 'plug', ! nrseo_standalone() ) . '</p>', nrseo_allowed_html() );
			}
		}
		echo '</section>';

		$facts = NRSEO_Heartbeat::facts();
		echo '<section class="nrseo-card nrseo-card-pad"><h2 class="nrseo-h3">' . esc_html__( 'Site health', 'nice-rank-seo' ) . '</h2><ul class="nrseo-health">';
		self::health_row( $facts['search_engines_blocked'] ? __( 'Search engines are blocked', 'nice-rank-seo' ) : __( 'Search engines can index the site', 'nice-rank-seo' ), ! $facts['search_engines_blocked'] );
		self::health_row( $facts['https'] ? __( 'Secure address (https)', 'nice-rank-seo' ) : __( 'The address is not secure (http)', 'nice-rank-seo' ), $facts['https'] );
		self::health_row( 'pretty' === $facts['permalinks'] ? __( 'Page addresses are readable', 'nice-rank-seo' ) : __( 'Page addresses use plain numbers', 'nice-rank-seo' ), 'pretty' === $facts['permalinks'] );
		$php_ok = version_compare( PHP_VERSION, '8.1', '>=' );
		/* translators: %s: PHP version */
		self::health_row( sprintf( $php_ok ? __( 'PHP %s is up to date', 'nice-rank-seo' ) : __( 'PHP %s is out of date', 'nice-rank-seo' ), $facts['php_version'] ), $php_ok );
		echo '</ul><p class="nrseo-muted">' . esc_html( sprintf( /* translators: %s: WordPress version */ __( 'WordPress %s', 'nice-rank-seo' ), $facts['wp_version'] ) ) . '</p></section>';
	}

	private static function health_row( $label, $good ) {
		echo wp_kses( '<li class="' . ( $good ? 'is-good' : 'is-warn' ) . '">' . NRSEO_UI::icon( $good ? 'check' : 'alert', 16 ) . '<span>' . esc_html( $label ) . '</span></li>', nrseo_allowed_html() );
	}

	// ---- Dashboard ----

	public static function page_dashboard() {
		$user   = wp_get_current_user();
		$daily  = NRSEO_Leads::daily( 28 );
		$cache  = NRSEO_Seo::remote_pages();
		$remote = isset( $cache['map'] ) && is_array( $cache['map'] ) ? $cache['map'] : array();
		NRSEO_UI::open( 'nice-rank', true );

		echo '<section class="nrseo-card">';
		/* translators: %s: the person's name */
		NRSEO_UI::head( sprintf( __( 'Hi %s,', 'nice-rank-seo' ), $user->display_name ), __( 'Here is how your site is doing: the leads your forms bring in, how your pages show in search, and what to fix next.', 'nice-rank-seo' ) );
		echo '</section>';

		// Totals across the pages Nice Rank has numbers for. Missing stays missing: no zeros are invented.
		$clicks = null;
		$impr   = null;
		$pos_w  = 0;
		foreach ( $remote as $row ) {
			if ( isset( $row['clicks'] ) ) {
				$clicks = (int) $clicks + $row['clicks'];
			}
			if ( isset( $row['impressions'] ) ) {
				$impr = (int) $impr + $row['impressions'];
				if ( isset( $row['position'] ) ) {
					$pos_w += $row['position'] * $row['impressions'];
				}
			}
		}
		$na = '<span class="nrseo-na" title="' . esc_attr__( 'Appears once this site is connected and Nice Rank has Search Console data.', 'nice-rank-seo' ) . '">' . esc_html__( 'Not available yet', 'nice-rank-seo' ) . '</span>';
		echo '<section class="nrseo-card nrseo-tiles">';
		self::tile( esc_html( number_format_i18n( $daily['total'] ) ), __( 'Leads, last 28 days', 'nice-rank-seo' ), NRSEO_UI::delta( $daily['total'], $daily['before'] ) );
		if ( nrseo_standalone() ) {
			// Without Nice Rank there are no search numbers, so show what this site knows by itself.
			$tasks = self::tasks();
			$done  = count(
				array_filter(
					$tasks,
					function ( $t ) {
						return $t['done'];
					}
				)
			);
			self::tile( esc_html( number_format_i18n( (int) NRSEO_Seo::issue_stats()['scanned'] ) ), __( 'Pages scanned', 'nice-rank-seo' ) );
			self::tile( esc_html( number_format_i18n( NRSEO_Seo::attention_count() ) ), __( 'Pages needing attention', 'nice-rank-seo' ) );
			self::tile( esc_html( $done . ' / ' . count( $tasks ) ), __( 'Tasks done', 'nice-rank-seo' ) );
		} else {
			self::tile( null === $impr ? $na : esc_html( number_format_i18n( $impr ) ), __( 'Impressions', 'nice-rank-seo' ) );
			self::tile( null === $clicks ? $na : esc_html( number_format_i18n( $clicks ) ), __( 'Clicks', 'nice-rank-seo' ) );
			self::tile( $impr && $pos_w ? esc_html( number_format_i18n( $pos_w / $impr, 1 ) ) : $na, __( 'Average position', 'nice-rank-seo' ) );
		}
		echo '</section>';

		echo wp_kses( '<section class="nrseo-card nrseo-card-pad"><h2 class="nrseo-h2">' . esc_html__( 'Leads', 'nice-rank-seo' ) . '</h2><p class="nrseo-big">' . esc_html( number_format_i18n( $daily['total'] ) ) . ' ' . NRSEO_UI::delta( $daily['total'], $daily['before'] ) . '</p><p class="nrseo-muted">' . esc_html__( 'Last 28 days', 'nice-rank-seo' ) . '</p>', nrseo_allowed_html() );
		echo wp_kses( NRSEO_UI::chart( $daily['series'], __( 'Leads received each day over the last 28 days', 'nice-rank-seo' ) ), nrseo_allowed_html() );
		echo '</section>';

		if ( nrseo_standalone() ) {
			self::fix_first_card();
		} else {
		echo '<section class="nrseo-card nrseo-card-pad"><h2 class="nrseo-h2">' . esc_html__( 'Top pages', 'nice-rank-seo' ) . '</h2>';
		uasort(
			$remote,
			function ( $a, $b ) {
				return ( $b['clicks'] ?? 0 ) <=> ( $a['clicks'] ?? 0 );
			}
		);
		$top = array_slice( $remote, 0, 5, true );
		if ( ! $top ) {
			echo '<p class="nrseo-empty">' . esc_html( NRSEO_Connect::is_connected() ? __( 'Nice Rank has no search numbers for this site yet. They appear here once Search Console is connected in Nice Rank.', 'nice-rank-seo' ) : __( 'Connect this site to Nice Rank to see which pages bring the most visitors from search.', 'nice-rank-seo' ) ) . '</p>';
		} else {
			echo '<div class="nrseo-table-wrap"><table class="nrseo-table"><thead><tr><th>' . esc_html__( 'Page', 'nice-rank-seo' ) . '</th><th class="is-num">' . esc_html__( 'Clicks', 'nice-rank-seo' ) . '</th><th class="is-num">' . esc_html__( 'Impressions', 'nice-rank-seo' ) . '</th><th class="is-num">' . esc_html__( 'Click rate', 'nice-rank-seo' ) . '</th><th class="is-num">' . esc_html__( 'Position', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'To fix', 'nice-rank-seo' ) . '</th><th></th></tr></thead><tbody>';
			$dash = '<span class="nrseo-muted">–</span>';
			foreach ( $top as $path => $row ) {
				$post_id = url_to_postid( home_url( $path ) );
				$issues  = $post_id ? get_post_meta( $post_id, '_nrseo_issues', true ) : '';
				$dot     = '' === $issues ? '<span class="nrseo-dotmark is-none" title="' . esc_attr__( 'Not scanned yet', 'nice-rank-seo' ) . '"></span>' : ( (int) $issues ? '<span class="nrseo-dotmark is-warn"></span> ' . esc_html( number_format_i18n( (int) $issues ) ) : '<span class="nrseo-dotmark is-good"></span> ' . esc_html__( 'None', 'nice-rank-seo' ) );
				echo '<tr><td>' . esc_html( $path ) . '</td>';
				echo wp_kses( '<td class="is-num">' . ( isset( $row['clicks'] ) ? esc_html( number_format_i18n( $row['clicks'] ) ) : $dash ) . '</td>', nrseo_allowed_html() );
				echo wp_kses( '<td class="is-num">' . ( isset( $row['impressions'] ) ? esc_html( number_format_i18n( $row['impressions'] ) ) : $dash ) . '</td>', nrseo_allowed_html() );
				echo wp_kses( '<td class="is-num">' . ( isset( $row['clicks'], $row['impressions'] ) && $row['impressions'] > 0 ? esc_html( number_format_i18n( $row['clicks'] / $row['impressions'] * 100, 2 ) . '%' ) : $dash ) . '</td>', nrseo_allowed_html() );
				echo wp_kses( '<td class="is-num">' . ( isset( $row['position'] ) ? esc_html( number_format_i18n( $row['position'], 1 ) ) : $dash ) . '</td>', nrseo_allowed_html() );
				echo wp_kses( '<td>' . $dot . '</td>', nrseo_allowed_html() );
				echo wp_kses( '<td class="is-num">' . ( $post_id && current_user_can( 'edit_post', $post_id ) ? '<a class="nrseo-link" href="' . esc_url( (string) get_edit_post_link( $post_id ) ) . '">' . NRSEO_UI::icon( 'edit', 14 ) . esc_html__( 'Edit', 'nice-rank-seo' ) . '</a>' : '' ) . '</td></tr>', nrseo_allowed_html() );
			}
			echo '</tbody></table></div>';
			if ( ! empty( $cache['as_of'] ) ) {
				/* translators: %s: date */
				echo '<p class="nrseo-muted">' . esc_html( sprintf( __( 'Search numbers from Nice Rank, as of %s.', 'nice-rank-seo' ), $cache['as_of'] ) ) . '</p>';
			}
		}
		echo '</section>';
		}

		if ( NRSEO_Drafts::enabled() ) {
			$drafts  = NRSEO_Drafts::recent( 5 );
			$checked = (int) get_option( 'nrseo_drafts_checked' );
			echo wp_kses( '<section class="nrseo-card"><header class="nrseo-head nrseo-head-sub"><div><h2 class="nrseo-h2">' . esc_html__( 'Drafts from Nice Rank', 'nice-rank-seo' ) . '</h2><p>' . esc_html__( 'Articles approved in Nice Rank arrive here as drafts. Review each one and publish it yourself.', 'nice-rank-seo' ) . '</p></div><div class="nrseo-actions"><span class="nrseo-muted">' . esc_html( $checked ? sprintf( /* translators: %s: time span such as "5 mins" */ __( 'Checked %s ago', 'nice-rank-seo' ), human_time_diff( $checked ) ) : '' ) . '</span>' . self::button( __( 'Check now', 'nice-rank-seo' ), wp_nonce_url( admin_url( 'admin-post.php?action=nrseo_pull_drafts' ), 'nrseo_pull_drafts' ), 'refresh' ) . '</div></header><div class="nrseo-card-pad">', nrseo_allowed_html() );
			if ( ! $drafts ) {
				echo '<p class="nrseo-empty">' . esc_html__( 'No drafts have arrived yet.', 'nice-rank-seo' ) . '</p>';
			} else {
				echo '<div class="nrseo-table-wrap"><table class="nrseo-table"><thead><tr><th>' . esc_html__( 'Title', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Status', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Arrived', 'nice-rank-seo' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $drafts as $d ) {
					$live = 'publish' === $d->post_status;
					echo wp_kses( '<tr><td>' . esc_html( get_the_title( $d ) ) . '</td><td><span class="nrseo-badge ' . ( $live ? 'nrseo-sent' : 'nrseo-pending' ) . '">' . esc_html( $live ? __( 'Published', 'nice-rank-seo' ) : __( 'Draft', 'nice-rank-seo' ) ) . '</span></td><td>' . esc_html( get_the_date( '', $d ) ) . '</td><td class="is-num">' . ( current_user_can( 'edit_post', $d->ID ) ? '<a class="nrseo-link" href="' . esc_url( (string) get_edit_post_link( $d->ID ) ) . '">' . NRSEO_UI::icon( 'edit', 14 ) . esc_html( $live ? __( 'Edit', 'nice-rank-seo' ) : __( 'Review', 'nice-rank-seo' ) ) . '</a>' : '' ) . '</td></tr>', nrseo_allowed_html() );
				}
				echo '</tbody></table></div>';
			}
			echo '</div></section>';
		}

		if ( NRSEO_Social::enabled() ) {
			$shared  = NRSEO_Social::recent( 5 );
			$waiting = NRSEO_Social::pending_count();
			echo wp_kses( '<section class="nrseo-card"><header class="nrseo-head nrseo-head-sub"><div><h2 class="nrseo-h2">' . esc_html__( 'Social posts for new articles', 'nice-rank-seo' ) . '</h2><p>' . esc_html__( 'When a post goes live here, Nice Rank prepares social posts about it. Review and schedule them in Nice Rank.', 'nice-rank-seo' ) . '</p></div><div class="nrseo-actions">' . ( $waiting ? self::button( __( 'Send now', 'nice-rank-seo' ), wp_nonce_url( admin_url( 'admin-post.php?action=nrseo_social_send' ), 'nrseo_social_send' ), 'send' ) : '' ) . '</div></header><div class="nrseo-card-pad">', nrseo_allowed_html() );
			if ( ! $shared ) {
				echo '<p class="nrseo-empty">' . esc_html__( 'Nothing yet. The next post you publish will appear here.', 'nice-rank-seo' ) . '</p>';
			} else {
				echo '<div class="nrseo-table-wrap"><table class="nrseo-table"><thead><tr><th>' . esc_html__( 'Post', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Status', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'Published', 'nice-rank-seo' ) . '</th><th></th></tr></thead><tbody>';
				foreach ( $shared as $s ) {
					$label = NRSEO_Social::state_label( $s->ID );
					$state = (string) get_post_meta( $s->ID, '_nrseo_social_state', true );
					$link  = (string) get_post_meta( $s->ID, '_nrseo_social_url', true );
					$note  = 'refused' === $state ? '<br><span class="nrseo-muted">' . esc_html( NRSEO_Social::refusal_text( (string) get_post_meta( $s->ID, '_nrseo_social_reason', true ) ) ) . '</span>' : '';
					echo wp_kses( '<tr><td>' . esc_html( get_the_title( $s ) ) . '</td><td><span class="nrseo-badge ' . esc_attr( $label[0] ) . '">' . esc_html( $label[1] ) . '</span>' . $note . '</td><td>' . esc_html( get_the_date( '', $s ) ) . '</td><td class="is-num">' . ( 'queued' === $state && '' !== $link ? '<a class="nrseo-link" href="' . esc_url( $link ) . '" target="_blank" rel="noopener">' . NRSEO_UI::icon( 'external', 14 ) . esc_html__( 'Review in Nice Rank', 'nice-rank-seo' ) . '</a>' : '' ) . '</td></tr>', nrseo_allowed_html() );
				}
				echo '</tbody></table></div>';
			}
			echo '</div></section>';
		}

		NRSEO_UI::rail_open();
		self::rail();
		NRSEO_UI::close( true );
	}

	/** The five pages with the most to fix, for sites used without Nice Rank. */
	private static function fix_first_card() {
		require_once NRSEO_DIR . 'includes/class-nrseo-seo-table.php';
		$pages = get_posts(
			array(
				'post_type'      => NRSEO_Seo::post_types(),
				'post_status'    => 'publish',
				'posts_per_page' => 5,
				'meta_key'       => '_nrseo_issues', // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'        => array(
					'meta_value_num' => 'DESC',
					'ID'             => 'DESC',
				),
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
		echo '<section class="nrseo-card nrseo-card-pad"><h2 class="nrseo-h2">' . esc_html__( 'Pages to fix first', 'nice-rank-seo' ) . '</h2>';
		if ( ! $pages ) {
			$state = NRSEO_Seo::scan_state();
			echo wp_kses( '<p class="nrseo-empty">' . esc_html( empty( $state['finished'] ) ? __( 'Scan your pages to see what to fix.', 'nice-rank-seo' ) : __( 'Nothing needs attention.', 'nice-rank-seo' ) ) . '</p><p>' . self::button( __( 'Open SEO pages', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-seo' ) ) . '</p></section>', nrseo_allowed_html() );
			return;
		}
		echo '<div class="nrseo-table-wrap"><table class="nrseo-table"><thead><tr><th>' . esc_html__( 'Page', 'nice-rank-seo' ) . '</th><th>' . esc_html__( 'To fix', 'nice-rank-seo' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $pages as $page ) {
			echo wp_kses( '<tr><td>' . esc_html( get_the_title( $page ) ) . '</td><td><span class="nrseo-issues">' . NRSEO_Seo_Table::issues_html( $page->ID ) . '</span></td><td class="is-num">' . ( current_user_can( 'edit_post', $page->ID ) ? '<a class="nrseo-link" href="' . esc_url( (string) get_edit_post_link( $page->ID ) ) . '">' . NRSEO_UI::icon( 'edit', 14 ) . esc_html__( 'Edit', 'nice-rank-seo' ) . '</a>' : '' ) . '</td></tr>', nrseo_allowed_html() );
		}
		echo wp_kses( '</tbody></table></div><p>' . self::button( __( 'See all pages', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-seo' ) ) . '</p></section>', nrseo_allowed_html() );
	}

	private static function tile( $value_html, $label, $delta_html = '' ) {
		echo wp_kses( '<div class="nrseo-tile"><div class="nrseo-tile-value">' . $value_html . '</div><div class="nrseo-tile-label">' . esc_html( $label ) . '</div>' . ( $delta_html ? '<div class="nrseo-tile-delta">' . $delta_html . '</div>' : '' ) . '</div>', nrseo_allowed_html() );
	}

	// ---- Task list ----

	/** Each task: id, title, text, done, priority (high|medium), minutes, progress [ok, total] or null, pages (ids), url, link. */
	public static function tasks() {
		$stats   = NRSEO_Seo::issue_stats();
		$scanned = (int) $stats['scanned'];
		$state   = NRSEO_Seo::scan_state();
		$seo_url = admin_url( 'admin.php?page=nice-rank-seo&view=all&issue=' );
		$tasks   = array();
		$tasks[] = array(
			'id'       => 'connect',
			'title'    => __( 'Connect this site to Nice Rank', 'nice-rank-seo' ),
			'text'     => __( 'Leads go straight to your Nice Rank contacts, and each page shows its clicks and position in search.', 'nice-rank-seo' ),
			'done'     => NRSEO_Connect::is_connected(),
			'priority' => 'high',
			'minutes'  => 2,
			'url'      => admin_url( 'admin.php?page=nice-rank-setup' ),
			'link'     => __( 'Open setup', 'nice-rank-seo' ),
		);
		$tasks[] = array(
			'id'       => 'indexing',
			'title'    => __( 'Let search engines index this site', 'nice-rank-seo' ),
			'text'     => __( 'WordPress is asking search engines to stay away, so no page can rank. Untick “Discourage search engines” in Settings › Reading.', 'nice-rank-seo' ),
			'done'     => '0' !== (string) get_option( 'blog_public' ),
			'priority' => 'high',
			'minutes'  => 1,
			'url'      => admin_url( 'options-reading.php' ),
			'link'     => __( 'Open Reading settings', 'nice-rank-seo' ),
		);
		$tasks[] = array(
			'id'       => 'scan',
			'title'    => __( 'Scan your pages', 'nice-rank-seo' ),
			'text'     => __( 'The scan reads every published page and lists what to fix. Run it again after big changes.', 'nice-rank-seo' ),
			'done'     => ! empty( $state['finished'] ),
			'priority' => 'high',
			'minutes'  => 1,
			'url'      => admin_url( 'admin.php?page=nice-rank-seo' ),
			'link'     => __( 'Open SEO pages', 'nice-rank-seo' ),
		);
		$per_page = array(
			'noindex'        => array( __( 'Unhide pages hidden from Google', 'nice-rank-seo' ), __( 'These pages tell search engines not to show them. Keep that only for pages that should stay private, such as thank-you pages.', 'nice-rank-seo' ), 'high', 2 ),
			'no_description' => array( __( 'Write missing descriptions', 'nice-rank-seo' ), __( 'The description is the line under the title in search results. A clear one earns more clicks.', 'nice-rank-seo' ), 'high', 3 ),
			'dup_title'      => array( __( 'Give each page its own title', 'nice-rank-seo' ), __( 'Pages sharing a title compete with each other. Make each one say what that page is about.', 'nice-rank-seo' ), 'medium', 3 ),
			'title_long'     => array( __( 'Shorten long titles', 'nice-rank-seo' ), __( 'Titles over 60 characters are cut off in search results.', 'nice-rank-seo' ), 'medium', 2 ),
			'thin'           => array( __( 'Add content to thin pages', 'nice-rank-seo' ), __( 'Pages with under 300 words rarely rank. Answer the questions a visitor would have.', 'nice-rank-seo' ), 'medium', 30 ),
			'no_alt'         => array( __( 'Describe images that have no alt text', 'nice-rank-seo' ), __( 'Alt text tells search engines and screen readers what an image shows.', 'nice-rank-seo' ), 'medium', 2 ),
			'no_links_in'    => array( __( 'Link to pages nothing links to', 'nice-rank-seo' ), __( 'A page no other page links to is hard for visitors and search engines to find.', 'nice-rank-seo' ), 'medium', 5 ),
			'dup_desc'       => array( __( 'Give each page its own description', 'nice-rank-seo' ), __( 'Repeated descriptions make pages look the same in search results.', 'nice-rank-seo' ), 'medium', 3 ),
			'desc_long'      => array( __( 'Shorten long descriptions', 'nice-rank-seo' ), __( 'Descriptions over 160 characters are cut off in search results.', 'nice-rank-seo' ), 'medium', 2 ),
			'desc_short'     => array( __( 'Lengthen short descriptions', 'nice-rank-seo' ), __( 'A description under 70 characters leaves space unused. Say what the visitor gets.', 'nice-rank-seo' ), 'medium', 2 ),
			'extra_h1'       => array( __( 'Remove extra main headings', 'nice-rank-seo' ), __( 'The page title is already the main heading. Change other “Heading 1” blocks in the content to “Heading 2”.', 'nice-rank-seo' ), 'medium', 2 ),
		);
		if ( $scanned ) {
			foreach ( $per_page as $code => $def ) {
				$ids     = isset( $stats['by'][ $code ] ) ? (array) $stats['by'][ $code ] : array();
				$tasks[] = array(
					'id'       => $code,
					'title'    => $def[0],
					'text'     => $def[1],
					'done'     => ! $ids,
					'priority' => $def[2],
					'minutes'  => $def[3] * count( $ids ),
					'progress' => array( $scanned - count( $ids ), $scanned ),
					'pages'    => array_slice( $ids, 0, 8 ),
					'more'     => max( 0, count( $ids ) - 8 ),
					'url'      => $seo_url . $code,
					'link'     => __( 'See these pages', 'nice-rank-seo' ),
				);
			}
		}
		$counts = NRSEO_Leads::counts();
		if ( $counts['failed'] > 0 ) {
			$tasks[] = array(
				'id'       => 'failed_leads',
				'title'    => __( 'Check leads that did not reach Nice Rank', 'nice-rank-seo' ),
				'text'     => __( 'These leads are saved on this site but Nice Rank did not accept them. Each one says why.', 'nice-rank-seo' ),
				'done'     => false,
				'priority' => 'high',
				'minutes'  => 5,
				'url'      => admin_url( 'admin.php?page=nice-rank-leads&status=failed' ),
				'link'     => __( 'Open failed leads', 'nice-rank-seo' ),
			);
		}
		if ( nrseo_standalone() ) {
			$tasks = array_values(
				array_filter(
					$tasks,
					function ( $t ) {
						return 'connect' !== $t['id'];
					}
				)
			);
		}
		// Open tasks first, the most important at the top; finished ones after.
		usort(
			$tasks,
			function ( $a, $b ) {
				if ( $a['done'] !== $b['done'] ) {
					return $a['done'] ? 1 : -1;
				}
				return ( 'high' === $a['priority'] ? 0 : 1 ) <=> ( 'high' === $b['priority'] ? 0 : 1 );
			}
		);
		return $tasks;
	}

	public static function page_tasks() {
		$tasks = self::tasks();
		$done  = count(
			array_filter(
				$tasks,
				function ( $t ) {
					return $t['done'];
				}
			)
		);
		$total = count( $tasks );
		NRSEO_UI::open( 'nice-rank-tasks', true );
		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'Task list', 'nice-rank-seo' ), __( 'Work through these to get your site in shape for search. The list is rebuilt from the latest scan, so finished work ticks itself off.', 'nice-rank-seo' ) );
		echo '<div class="nrseo-card-pad">';
		echo '<p class="nrseo-progress-label"><strong>' . esc_html__( 'Tasks', 'nice-rank-seo' ) . '</strong> ' . esc_html( $done . ' / ' . $total ) . '</p>';
		echo '<div class="nrseo-progress" role="progressbar" aria-valuemin="0" aria-valuemax="' . (int) $total . '" aria-valuenow="' . (int) $done . '" aria-label="' . esc_attr__( 'Tasks done', 'nice-rank-seo' ) . '"><span style="width:' . ( $total ? round( $done / $total * 100 ) : 0 ) . '%"></span></div>';
		echo '<div class="nrseo-tasks"><div class="nrseo-task-head" aria-hidden="true"><span>' . esc_html__( 'Task', 'nice-rank-seo' ) . '</span><span>' . esc_html__( 'Priority', 'nice-rank-seo' ) . '</span><span>' . esc_html__( 'Est. time', 'nice-rank-seo' ) . '</span><span>' . esc_html__( 'Progress', 'nice-rank-seo' ) . '</span><span></span></div>';
		foreach ( $tasks as $t ) {
			$high = 'high' === $t['priority'];
			echo '<details class="nrseo-task' . ( $t['done'] ? ' is-done' : '' ) . '"><summary>';
			echo wp_kses( '<span class="nrseo-task-title"><span class="nrseo-task-mark">' . ( $t['done'] ? NRSEO_UI::icon( 'check', 14 ) : '' ) . '</span><span class="screen-reader-text">' . esc_html( $t['done'] ? __( 'Done:', 'nice-rank-seo' ) : __( 'To do:', 'nice-rank-seo' ) ) . '</span>' . esc_html( $t['title'] ) . '</span>', nrseo_allowed_html() );
			echo '<span class="nrseo-task-priority ' . ( $high ? 'is-high' : 'is-medium' ) . '">' . esc_html( $high ? __( 'High', 'nice-rank-seo' ) : __( 'Medium', 'nice-rank-seo' ) ) . '</span>';
			echo wp_kses( '<span class="nrseo-task-time">' . NRSEO_UI::icon( 'clock', 14 ) . esc_html( NRSEO_UI::minutes( $t['done'] ? 0 : $t['minutes'] ) ) . '</span>', nrseo_allowed_html() );
			echo '<span class="nrseo-task-progress">' . ( ! empty( $t['progress'] ) ? '<span class="nrseo-pill' . ( $t['done'] ? ' is-good' : '' ) . '">' . esc_html( number_format_i18n( $t['progress'][0] ) . ' / ' . number_format_i18n( $t['progress'][1] ) ) . '</span>' : '' ) . '</span>';
			echo wp_kses( '<span class="nrseo-task-chevron">' . NRSEO_UI::icon( 'chevron', 16 ) . '</span></summary><div class="nrseo-task-body"><p>' . esc_html( $t['text'] ) . '</p>', nrseo_allowed_html() );
			if ( ! empty( $t['pages'] ) ) {
				echo '<ul>';
				foreach ( $t['pages'] as $id ) {
					$link = current_user_can( 'edit_post', $id ) ? (string) get_edit_post_link( $id ) : '';
					echo '<li>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( get_the_title( $id ) ) . '</a>' : esc_html( get_the_title( $id ) ) ) . '</li>';
				}
				if ( ! empty( $t['more'] ) ) {
					/* translators: %d: number of pages */
					echo '<li class="nrseo-muted">' . esc_html( sprintf( _n( 'and %d more page', 'and %d more pages', $t['more'], 'nice-rank-seo' ), $t['more'] ) ) . '</li>';
				}
				echo '</ul>';
			}
			if ( ! $t['done'] && ! empty( $t['url'] ) ) {
				echo wp_kses( '<p>' . self::button( $t['link'], $t['url'], '', true ) . '</p>', nrseo_allowed_html() );
			}
			echo '</div></details>';
		}
		echo '</div></div></section>';
		NRSEO_UI::rail_open();
		self::rail();
		NRSEO_UI::close( true );
	}

	// ---- Leads ----

	public static function page_leads() {
		require_once NRSEO_DIR . 'includes/class-nrseo-leads-table.php';
		$table = new NRSEO_Leads_Table();
		$table->prepare_items();
		$counts  = NRSEO_Leads::counts();
		$actions = '';
		if ( $counts['pending'] > 0 && NRSEO_Connect::is_connected() ) {
			$actions .= self::button( __( 'Send now', 'nice-rank-seo' ), wp_nonce_url( admin_url( 'admin-post.php?action=nrseo_sync_now' ), 'nrseo_sync_now' ), 'send', true );
		}
		$actions .= self::button( __( 'Export', 'nice-rank-seo' ), wp_nonce_url( admin_url( 'admin-post.php?action=nrseo_export_leads' ), 'nrseo_export_leads' ), 'download' );
		NRSEO_UI::open( 'nice-rank-leads' );
		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'Leads', 'nice-rank-seo' ), nrseo_standalone() ? __( 'Everyone who sent a form on this site. Leads are saved here.', 'nice-rank-seo' ) : __( 'Everyone who sent a form on this site. Each lead is saved here first, then sent to your Nice Rank contacts.', 'nice-rank-seo' ), $actions );
		echo '<div class="nrseo-card-pad nrseo-list">';
		$table->views();
		echo '<form method="get"><input type="hidden" name="page" value="nice-rank-leads">';
		$table->search_box( __( 'Search leads', 'nice-rank-seo' ), 'nrseo-leads' );
		echo '</form><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_leads_action">';
		wp_nonce_field( 'nrseo_leads_action' );
		$table->display();
		echo '</form></div></section>';
		NRSEO_UI::close();
	}

	public static function sync_now() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_sync_now' );
		global $wpdb;
		$table = NRSEO_Leads::table();
		// Sending by hand skips the wait between automatic tries.
		$wpdb->query( "UPDATE {$table} SET next_attempt_gmt = NULL WHERE status = 'pending'" ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
		delete_transient( 'nrseo_sync_lock' );
		$before = NRSEO_Leads::counts();
		NRSEO_Leads::sync();
		$after = NRSEO_Leads::counts();
		$sent  = $after['sent'] - $before['sent'];
		if ( $sent > 0 ) {
			/* translators: %d: number of leads */
			$msg = array( 'success', sprintf( _n( '%d lead sent to Nice Rank.', '%d leads sent to Nice Rank.', $sent, 'nice-rank-seo' ), $sent ) );
		} else {
			$msg = array( 'warning', __( 'No leads were sent. Each waiting lead shows the reason.', 'nice-rank-seo' ) );
		}
		set_transient( 'nrseo_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-leads' ) );
		exit;
	}

	/** Setup › "Use without Nice Rank". Connecting later switches it off again. */
	public static function set_standalone() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_set_standalone' );
		$settings               = nrseo_settings();
		$settings['standalone'] = 1;
		if ( '' === $settings['notify_email'] ) {
			// So a lead from the Nice Rank form is not missed: it can be changed or cleared in Settings › Leads.
			$settings['notify_email'] = sanitize_email( (string) get_option( 'admin_email' ) );
		}
		update_option( 'nrseo_settings', $settings );
		set_transient( 'nrseo_notice_' . get_current_user_id(), array( 'success', __( 'Nice Rank SEO is set up to work on its own. New leads from the Nice Rank form are emailed to the site admin address; change that in Settings › Leads.', 'nice-rank-seo' ) ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-setup' ) );
		exit;
	}

	public static function leads_action() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_leads_action' );
		$do = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		if ( '' === $do ) {
			foreach ( array( 'action2', 'bulk_action' ) as $k ) {
				if ( isset( $_REQUEST[ $k ] ) && '-1' !== $_REQUEST[ $k ] ) {
					$do = sanitize_key( wp_unslash( $_REQUEST[ $k ] ) );
				}
			}
		}
		$ids = isset( $_REQUEST['lead'] ) ? array_map( 'absint', (array) wp_unslash( $_REQUEST['lead'] ) ) : array();
		$msg = array( 'warning', __( 'Choose at least one lead and an action.', 'nice-rank-seo' ) );
		if ( $ids && 'resend' === $do ) {
			$n = NRSEO_Leads::resend( $ids );
			/* translators: %d: number of leads */
			$msg = array( 'success', sprintf( _n( '%d lead queued to send again.', '%d leads queued to send again.', $n, 'nice-rank-seo' ), $n ) );
		} elseif ( $ids && 'delete' === $do ) {
			$n = NRSEO_Leads::delete( $ids );
			/* translators: %d: number of leads */
			$msg = array( 'success', sprintf( _n( '%d lead deleted.', '%d leads deleted.', $n, 'nice-rank-seo' ), $n ) );
		}
		set_transient( 'nrseo_notice_' . get_current_user_id(), $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-leads' ) );
		exit;
	}

	public static function export_leads() {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_export_leads' );
		$table = NRSEO_Leads::table();
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="nice-rank-leads-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' );
		// A leading =, +, - or @ would run as a formula in a spreadsheet.
		$safe = function ( $v ) {
			$v = (string) $v;
			return '' !== $v && false !== strpos( "=+-@\t\r", $v[0] ) ? "'" . $v : $v;
		};
		fputcsv( $out, array( 'Received (UTC)', 'Name', 'Email', 'Phone', 'Message', 'Form', 'Form plugin', 'Page', 'First page visited', 'Came from', 'Agreed to marketing emails', 'Status' ) );
		$last = 0;
		do {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT 500", $last ), ARRAY_A ); // phpcs:ignore WordPress.DB, PluginCheck.Security.DirectDB.UnescapedDBParameter -- A query on the plugin's own table, or one WordPress has no function for. Table names come from $wpdb->prefix and every value is prepared.
			foreach ( (array) $rows as $r ) {
				$last = (int) $r['id'];
				fputcsv( $out, array_map( $safe, array( $r['created_gmt'], $r['name'], $r['email'], $r['phone'], (string) $r['message'], $r['form_name'], $r['source'], $r['page_url'], $r['landing_url'], $r['referrer'], $r['email_opt_in'] ? 'Yes' : 'No', $r['status'] ) ) );
			}
		} while ( $rows );
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		exit;
	}

	// ---- SEO pages ----

	public static function page_seo() {
		require_once NRSEO_DIR . 'includes/class-nrseo-seo-table.php';
		$table = new NRSEO_Seo_Table();
		$table->prepare_items();
		$state  = NRSEO_Seo::scan_state();
		$status = ! empty( $state['finished'] ) && empty( $state['running'] ) ? sprintf( /* translators: %s: time span such as "2 hours" */ __( 'Last full scan %s ago', 'nice-rank-seo' ), human_time_diff( (int) $state['finished'] ) ) : '';
		$scan   = '<span class="nrseo-muted" id="nrseo-scan-status" role="status">' . esc_html( $status ) . '</span><button type="button" class="nrseo-btn nrseo-btn-primary" id="nrseo-scan"' . ( ! empty( $state['running'] ) ? ' data-resume="1"' : '' ) . '>' . NRSEO_UI::icon( 'refresh', 16 ) . esc_html__( 'Scan', 'nice-rank-seo' ) . '</button>';
		NRSEO_UI::open( 'nice-rank-seo' );
		$provider = NRSEO_Seo::provider_name();
		if ( 'aioseo' === NRSEO_Seo::provider() ) {
			NRSEO_UI::banner( 'warn', __( 'Titles and descriptions on this site are managed by All in One SEO, so they are edited there and not checked here.', 'nice-rank-seo' ) );
		} elseif ( '' !== $provider ) {
			/* translators: %s: SEO plugin name */
			NRSEO_UI::banner( 'warn', sprintf( __( '%s is active, so titles and descriptions are read from and saved to it. Switch it off to let Nice Rank SEO write them.', 'nice-rank-seo' ), $provider ) );
		}
		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'SEO pages', 'nice-rank-seo' ), __( 'Every published page with what to fix. Word and image counts come from each page’s saved content, so pages laid out in a page builder can show lower numbers than visitors see.', 'nice-rank-seo' ), $scan );
		echo '<div class="nrseo-card-pad nrseo-list">';
		$issue = NRSEO_Seo_Table::current_issue();
		if ( '' !== $issue ) {
			$labels = NRSEO_Seo::issue_labels(
				array(
					'issues' => array( $issue ),
					'no_alt' => 2,
				)
			);
			echo '<p class="nrseo-filter">' . esc_html__( 'Showing pages with:', 'nice-rank-seo' ) . ' <span class="nrseo-badge nrseo-warn">' . esc_html( 'no_alt' === $issue ? __( 'Images with no alt text', 'nice-rank-seo' ) : ( $labels[0][0] ?? $issue ) ) . '</span> <a href="' . esc_url( admin_url( 'admin.php?page=nice-rank-seo' ) ) . '">' . esc_html__( 'Show all', 'nice-rank-seo' ) . '</a></p>';
		} else {
			$table->views();
		}
		echo '<form method="get"><input type="hidden" name="page" value="nice-rank-seo"><input type="hidden" name="view" value="' . esc_attr( NRSEO_Seo_Table::current_view() ) . '">';
		$table->search_box( __( 'Search pages', 'nice-rank-seo' ), 'nrseo-seo' );
		$table->display();
		echo '</form></div></section>';
		NRSEO_UI::close();
	}

	public static function ajax_scan() {
		check_ajax_referer( 'nrseo_admin', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( null, 403 );
		}
		if ( ! empty( $_POST['start'] ) ) {
			NRSEO_Seo::start_scan();
		}
		$state = NRSEO_Seo::scan_step();
		wp_send_json_success(
			array(
				'running' => ! empty( $state['running'] ),
				'done'    => (int) ( $state['done'] ?? 0 ),
				'total'   => (int) ( $state['total'] ?? 0 ),
			)
		);
	}

	public static function ajax_save_seo() {
		check_ajax_referer( 'nrseo_admin', 'nonce' );
		$post_id = isset( $_POST['id'] ) ? absint( $_POST['id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) || ! NRSEO_Seo::editable() ) {
			wp_send_json_error( null, 403 );
		}
		$title = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$desc  = isset( $_POST['description'] ) ? sanitize_text_field( wp_unslash( $_POST['description'] ) ) : '';
		NRSEO_Seo::save_meta( $post_id, $title, $desc );
		NRSEO_Seo::scan_post( $post_id );
		require_once NRSEO_DIR . 'includes/class-nrseo-seo-table.php';
		wp_send_json_success(
			array(
				'issues'      => NRSEO_Seo_Table::issues_html( $post_id ),
				'title'       => $title,
				'description' => $desc,
			)
		);
	}

	// ---- Setup ----

	public static function page_setup() {
		$connected = NRSEO_Connect::is_connected();
		$alone     = nrseo_standalone();
		$state     = NRSEO_Seo::scan_state();
		$scanned   = ! empty( $state['finished'] );
		$forms     = self::form_plugins();
		$capturing = array();
		foreach ( $forms as $key => $form ) {
			if ( $form[1] && ! empty( nrseo_settings()['capture'][ $key ] ) && 'woocommerce' !== $key ) {
				$capturing[] = $form[0];
			}
		}
		$has_leads = NRSEO_Leads::counts()['all'] > 0;
		$steps     = array(
			array( $alone ? __( 'Connect to Nice Rank (optional)', 'nice-rank-seo' ) : __( 'Connect to Nice Rank', 'nice-rank-seo' ), $connected || $alone ),
			array( __( 'Scan your pages', 'nice-rank-seo' ), $scanned ),
			array( __( 'Collect leads', 'nice-rank-seo' ), (bool) $capturing || $has_leads ),
			array( __( 'Tell search engines who you are', 'nice-rank-seo' ), '' !== NRSEO_Frontend::options()['org_name'] || (bool) NRSEO_Frontend::options()['person'] ),
		);
		$active    = count( $steps );
		foreach ( $steps as $i => $step ) {
			if ( ! $step[1] ) {
				$active = $i;
				break;
			}
		}
		NRSEO_UI::open( 'nice-rank-setup' );
		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'Setup', 'nice-rank-seo' ), __( 'Four steps to get this site in shape. You can come back to any of them later.', 'nice-rank-seo' ) );
		echo '<ol class="nrseo-steps">';
		foreach ( $steps as $i => $step ) {
			$is_active = $i === $active;
			echo wp_kses( '<li class="nrseo-step' . ( $step[1] ? ' is-done' : '' ) . ( $is_active ? ' is-active' : '' ) . '"><span class="nrseo-step-mark">' . ( $step[1] ? NRSEO_UI::icon( 'check', 14 ) : '' ) . '</span><div class="nrseo-step-main"><h2>' . esc_html( $step[0] ) . ( $step[1] ? ' <span class="screen-reader-text">' . esc_html__( '(done)', 'nice-rank-seo' ) . '</span>' : '' ) . '</h2><div class="nrseo-step-body">', nrseo_allowed_html() );
			if ( 0 === $i ) {
				self::step_connect( $connected );
			} elseif ( 1 === $i ) {
				echo '<p>' . esc_html__( 'The scan reads every published page and builds your task list. It changes nothing on the site.', 'nice-rank-seo' ) . '</p>';
				if ( $scanned ) {
					echo wp_kses( '<p class="nrseo-status is-good">' . NRSEO_UI::icon( 'check', 16 ) . esc_html( sprintf( /* translators: %s: number of pages */ __( '%s pages scanned.', 'nice-rank-seo' ), number_format_i18n( (int) ( $state['done'] ?? 0 ) ) ) ) . '</p>', nrseo_allowed_html() );
				}
				echo wp_kses( '<p><button type="button" class="nrseo-btn' . ( $scanned ? '' : ' nrseo-btn-primary' ) . '" id="nrseo-scan"' . ( ! empty( $state['running'] ) ? ' data-resume="1"' : '' ) . '>' . NRSEO_UI::icon( 'refresh', 16 ) . esc_html( $scanned ? __( 'Scan again', 'nice-rank-seo' ) : __( 'Scan', 'nice-rank-seo' ) ) . '</button> <span class="nrseo-muted" id="nrseo-scan-status" role="status"></span></p>', nrseo_allowed_html() );
			} elseif ( 2 === $i ) {
				if ( $capturing ) {
					/* translators: %s: list of form plugin names */
					echo wp_kses( '<p class="nrseo-status is-good">' . NRSEO_UI::icon( 'check', 16 ) . esc_html( sprintf( __( 'Leads are collected from %s.', 'nice-rank-seo' ), implode( ', ', $capturing ) ) ) . '</p>', nrseo_allowed_html() );
				} else {
					echo '<p>' . wp_kses( __( 'No supported form plugin is active. Add the <strong>Nice Rank form</strong> block to a page, or paste the shortcode <code>[nice_rank_form]</code>, and every submission becomes a lead.', 'nice-rank-seo' ), array( 'strong' => array(), 'code' => array() ) ) . '</p>';
				}
				echo wp_kses( '<p>' . self::button( __( 'Lead settings', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-settings&tab=leads' ) ) . '</p>', nrseo_allowed_html() );
			} else {
				echo wp_kses( '<p>' . esc_html__( 'Add your organisation’s name, logo and social profiles so search engines can connect them to this site.', 'nice-rank-seo' ) . '</p><p>' . self::button( __( 'Site representation', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-settings&tab=representation' ), '', ! $step[1] ) . '</p>', nrseo_allowed_html() );
			}
			echo '</div></div></li>';
		}
		echo '</ol>';
		if ( $active >= count( $steps ) ) {
			echo wp_kses( '<div class="nrseo-card-pad"><p class="nrseo-status is-good">' . NRSEO_UI::icon( 'check', 16 ) . esc_html__( 'Setup is complete.', 'nice-rank-seo' ) . '</p><p>' . self::button( __( 'Go to the dashboard', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank' ), '', true ) . '</p></div>', nrseo_allowed_html() );
		}
		echo '</section>';
		NRSEO_UI::close();
	}

	private static function step_connect( $connected ) {
		$conn = NRSEO_Connect::connection();
		if ( $connected ) {
			echo wp_kses( '<p class="nrseo-status is-good">' . NRSEO_UI::icon( 'check', 16 ) . esc_html( '' !== ( $conn['client_name'] ?? '' ) ? sprintf( /* translators: %s: client name */ __( 'Connected to %s.', 'nice-rank-seo' ), $conn['client_name'] ) : __( 'Connected.', 'nice-rank-seo' ) ) . '</p>', nrseo_allowed_html() );
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_disconnect">';
			wp_nonce_field( 'nrseo_disconnect' );
			echo '<button type="submit" class="nrseo-btn nrseo-confirm" data-confirm="' . esc_attr__( 'Disconnect this site from Nice Rank? Leads stay saved here but stop being sent.', 'nice-rank-seo' ) . '">' . esc_html__( 'Disconnect', 'nice-rank-seo' ) . '</button></form>';
			return;
		}
		$alone = nrseo_standalone();
		if ( $alone ) {
			echo wp_kses( '<p class="nrseo-status is-good">' . NRSEO_UI::icon( 'check', 16 ) . esc_html__( 'You’re using Nice Rank SEO on its own. Leads are saved on this site.', 'nice-rank-seo' ) . '</p><p>' . esc_html__( 'You can connect at any time. Leads saved so far are then sent to your Nice Rank contacts.', 'nice-rank-seo' ) . '</p>', nrseo_allowed_html() );
		}
		echo '<p>' . esc_html__( 'A window opens where you sign in to Nice Rank and choose the client this site belongs to. No WordPress password is shared, and Nice Rank cannot sign in to this site.', 'nice-rank-seo' ) . '</p>';
		echo wp_kses( '<p><button type="button" class="nrseo-btn' . ( $alone ? '' : ' nrseo-btn-primary' ) . '" id="nrseo-connect" data-url="' . esc_url( NRSEO_Connect::popup_url() ) . '">' . NRSEO_UI::icon( 'plug', 16 ) . esc_html( NRSEO_Connect::needs_reconnect() ? __( 'Reconnect to Nice Rank', 'nice-rank-seo' ) : __( 'Connect to Nice Rank', 'nice-rank-seo' ) ) . '</button></p>', nrseo_allowed_html() );
		echo '<p class="nrseo-inline-notice" id="nrseo-connect-notice" role="alert" hidden></p>';
		echo '<details class="nrseo-details nrseo-connect-code"><summary>' . esc_html__( 'Use a pairing code', 'nice-rank-seo' ) . '</summary><p>' . esc_html__( 'In Nice Rank, open Settings › Connections › WordPress and create a pairing code, then paste it here.', 'nice-rank-seo' ) . '</p>';
		echo '<form class="nrseo-inline-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_pair_code">';
		wp_nonce_field( 'nrseo_pair_code' );
		echo '<label class="screen-reader-text" for="nrseo-code">' . esc_html__( 'Pairing code', 'nice-rank-seo' ) . '</label><input type="text" class="nrseo-input" id="nrseo-code" name="nrseo_code" autocomplete="off" required><button type="submit" class="nrseo-btn">' . esc_html__( 'Connect', 'nice-rank-seo' ) . '</button></form></details>';
		if ( ! $alone && ! NRSEO_Connect::needs_reconnect() ) {
			echo '<div class="nrseo-alone"><p>' . esc_html__( 'No Nice Rank account? The SEO tools, the task list and lead capture all work without one.', 'nice-rank-seo' ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_set_standalone">';
			wp_nonce_field( 'nrseo_set_standalone' );
			echo '<button type="submit" class="nrseo-btn">' . esc_html__( 'Use without Nice Rank', 'nice-rank-seo' ) . '</button></form></div>';
		}
	}

	// ---- Settings ----

	public static function settings_tabs() {
		return array(
			'features'       => __( 'Site features', 'nice-rank-seo' ),
			'basics'         => __( 'Site basics', 'nice-rank-seo' ),
			'representation' => __( 'Site representation', 'nice-rank-seo' ),
			'content'        => __( 'Content types', 'nice-rank-seo' ),
			'leads'          => __( 'Leads', 'nice-rank-seo' ),
			'integrations'   => __( 'Integrations', 'nice-rank-seo' ),
			'import'         => __( 'Import', 'nice-rank-seo' ),
		);
	}

	public static function current_tab() {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		return isset( self::settings_tabs()[ $tab ] ) ? $tab : 'features';
	}

	private static function form_plugins() {
		return array(
			'cf7'         => array( 'Contact Form 7', defined( 'WPCF7_VERSION' ) ),
			'wpforms'     => array( 'WPForms', defined( 'WPFORMS_VERSION' ) ),
			'gravity'     => array( 'Gravity Forms', class_exists( 'GFForms' ) ),
			'elementor'   => array( 'Elementor Pro forms', defined( 'ELEMENTOR_PRO_VERSION' ) ),
			'fluent'      => array( 'Fluent Forms', defined( 'FLUENTFORM_VERSION' ) ),
			'woocommerce' => array( 'WooCommerce checkout', class_exists( 'WooCommerce' ) ),
		);
	}

	/** One switch row: icon, name, a line of explanation and the switch. */
	private static function feature( $name, $icon, $title, $text, $on, $note = '' ) {
		$id = 'nrseo-f-' . sanitize_html_class( $name );
		echo wp_kses( '<div class="nrseo-feature"><span class="nrseo-feature-icon">' . NRSEO_UI::icon( $icon, 22 ) . '</span><div class="nrseo-feature-text"><label for="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</label><p id="' . esc_attr( $id ) . '-d">' . esc_html( $text ) . ( '' !== $note ? ' <span class="nrseo-muted">' . esc_html( $note ) . '</span>' : '' ) . '</p></div><span class="nrseo-switch"><input type="checkbox" role="switch" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="1" aria-describedby="' . esc_attr( $id ) . '-d"' . checked( (bool) $on, true, false ) . '><span aria-hidden="true"></span></span></div>', nrseo_allowed_html() );
	}

	public static function set_row_open( $title, $text ) {
		echo '<div class="nrseo-set-row"><div class="nrseo-set-intro"><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $text ) . '</p></div><div class="nrseo-set-fields">';
	}

	public static function field( $name, $label, $value, $help = '', $placeholder = '', $type = 'text' ) {
		$id = 'nrseo-s-' . sanitize_html_class( $name );
		echo '<div class="nrseo-field"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label><input class="nrseo-input" type="' . esc_attr( $type ) . '" id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' ) . '>' . ( '' !== $help ? '<p class="nrseo-help">' . wp_kses( $help, array( 'code' => array() ) ) . '</p>' : '' ) . '</div>';
	}

	private static function image_field( $name, $label, $attachment_id, $help ) {
		$src = $attachment_id ? wp_get_attachment_image_url( (int) $attachment_id, 'medium' ) : '';
		echo '<div class="nrseo-field nrseo-image-field"><span class="nrseo-label">' . esc_html( $label ) . '</span><div class="nrseo-image-preview">' . ( $src ? '<img src="' . esc_url( $src ) . '" alt="">' : '' ) . '</div><input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( (int) $attachment_id ) . '"><p><button type="button" class="nrseo-btn nrseo-image-pick">' . esc_html( $src ? __( 'Replace image', 'nice-rank-seo' ) : __( 'Select image', 'nice-rank-seo' ) ) . '</button> <button type="button" class="nrseo-btn-link nrseo-image-remove"' . ( $src ? '' : ' hidden' ) . '>' . esc_html__( 'Remove image', 'nice-rank-seo' ) . '</button></p><p class="nrseo-help">' . esc_html( $help ) . '</p></div>';
	}

	public static function page_settings() {
		$tab  = self::current_tab();
		$tabs = self::settings_tabs();
		$o    = NRSEO_Frontend::options();
		$s    = nrseo_settings();
		NRSEO_UI::$subnav = array(
			'nice-rank-settings' => array( $tabs, $tab ),
		);
		NRSEO_UI::open( 'nice-rank-settings' );
		$other = NRSEO_Seo::provider_name();
		if ( '' !== $other && ! in_array( $tab, array( 'leads', 'import', 'integrations' ), true ) ) {
			/* translators: %s: SEO plugin name */
			NRSEO_UI::banner( 'warn', sprintf( __( '%s is active and writes this site’s titles, sharing tags and structured data. These settings take effect when it is switched off, so the two never print the same tags twice.', 'nice-rank-seo' ), $other ) );
		}
		$intro = array(
			'features'       => __( 'Choose which parts of Nice Rank SEO run on this site.', 'nice-rank-seo' ),
			'basics'         => __( 'The basics search engines show for your site.', 'nice-rank-seo' ),
			'representation' => __( 'Who this site belongs to. Search engines use it for their knowledge panel.', 'nice-rank-seo' ),
			'content'        => __( 'How search titles are built for each kind of content.', 'nice-rank-seo' ),
			'leads'          => __( 'Where leads are collected from and how long they stay on this site.', 'nice-rank-seo' ),
			'integrations'   => __( 'Connect Google Analytics, Tag Manager and the search engines’ site verification.', 'nice-rank-seo' ),
			'import'         => __( 'Bring over the titles, descriptions and settings another SEO plugin saved on this site.', 'nice-rank-seo' ),
		);
		echo '<section class="nrseo-card">';
		NRSEO_UI::head( $tabs[ $tab ], $intro[ $tab ] );
		if ( 'integrations' === $tab ) {
			NRSEO_Integrations::panel();
			echo '</section>';
			NRSEO_UI::close();
			return;
		}
		if ( 'import' === $tab ) {
			NRSEO_Import::panel();
			echo '</section>';
			NRSEO_UI::close();
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_save_settings"><input type="hidden" name="tab" value="' . esc_attr( $tab ) . '">';
		wp_nonce_field( 'nrseo_save_settings' );
		echo '<div class="nrseo-card-pad">';

		if ( 'features' === $tab ) {
			$f = $o['features'];
			echo '<h2 class="nrseo-group">' . esc_html__( 'Search appearance', 'nice-rank-seo' ) . '</h2>';
			self::feature( 'features[titles]', 'seo', __( 'Search titles and descriptions', 'nice-rank-seo' ), __( 'Writes each page’s title and description for search results, from your templates or what you type on the page.', 'nice-rank-seo' ), $f['titles'] );
			self::feature( 'features[schema]', 'tasks', __( 'Structured data', 'nice-rank-seo' ), __( 'Describes your site, organisation, pages and articles in the format search engines and AI assistants read.', 'nice-rank-seo' ), $f['schema'] );
			self::feature( 'features[sitemap]', 'dashboard', __( 'XML sitemap', 'nice-rank-seo' ), __( 'Keeps the WordPress sitemap on so search engines can find every page.', 'nice-rank-seo' ), $f['sitemap'], home_url( '/wp-sitemap.xml' ) );
			self::feature( 'features[llms]', 'info', __( 'llms.txt', 'nice-rank-seo' ), __( 'Publishes a plain list of your main pages for AI assistants.', 'nice-rank-seo' ), $f['llms'], home_url( '/llms.txt' ) );
			echo '<h2 class="nrseo-group">' . esc_html__( 'Tools', 'nice-rank-seo' ) . '</h2>';
			self::feature( 'features[redirects]', 'redirect', __( 'Redirects and missing pages', 'nice-rank-seo' ), __( 'Sends old addresses to new ones, adds a redirect when a page’s address changes, and lists addresses visitors asked for that don’t exist.', 'nice-rank-seo' ), $f['redirects'] );
			self::feature( 'features[local]', 'pin', __( 'Local SEO', 'nice-rank-seo' ), __( 'Gives search engines your business address, contact details and opening hours.', 'nice-rank-seo' ), $f['local'] );
			self::feature( 'features[robots]', 'robot', __( 'Robots.txt rules', 'nice-rank-seo' ), __( 'Your own crawler rules, AI crawler blocking and keeping search result pages out of crawling.', 'nice-rank-seo' ), $f['robots'] );
			echo '<h2 class="nrseo-group">' . esc_html__( 'Nice Rank', 'nice-rank-seo' ) . '</h2>';
			self::feature( 'features[drafts]', 'edit', __( 'Drafts from Nice Rank', 'nice-rank-seo' ), __( 'Articles approved in Nice Rank arrive here as WordPress drafts. This site fetches them; Nice Rank never signs in, and nothing is published until you publish it.', 'nice-rank-seo' ), $f['drafts'] );
			self::feature( 'features[social]', 'send', __( 'Social posts for new articles', 'nice-rank-seo' ), __( 'When a post goes live here, Nice Rank is told and prepares social posts about it in its scheduler. They are reviewed and scheduled in Nice Rank; nothing is posted to a social account from this site.', 'nice-rank-seo' ), $f['social'] );
			echo '<h2 class="nrseo-group">' . esc_html__( 'Social sharing', 'nice-rank-seo' ) . '</h2>';
			self::feature( 'features[open_graph]', 'send', __( 'Open Graph tags', 'nice-rank-seo' ), __( 'Gives Facebook, LinkedIn and messaging apps a title, description and image when a page is shared.', 'nice-rank-seo' ), $f['open_graph'] );
			self::feature( 'features[x_cards]', 'external', __( 'X cards', 'nice-rank-seo' ), __( 'Shows a preview with an image when a page is shared on X.', 'nice-rank-seo' ), $f['x_cards'] );
		} elseif ( 'basics' === $tab ) {
			self::set_row_open( __( 'Site info', 'nice-rank-seo' ), __( 'Used in search titles and structured data.', 'nice-rank-seo' ) );
			self::field( 'site_name', __( 'Website name', 'nice-rank-seo' ), $o['site_name'], '', get_bloginfo( 'name' ) );
			self::field( 'alt_name', __( 'Alternate website name', 'nice-rank-seo' ), $o['alt_name'], __( 'A short form or acronym of the name, if people use one.', 'nice-rank-seo' ) );
			echo '<fieldset class="nrseo-field"><legend class="nrseo-label">' . esc_html__( 'Title separator', 'nice-rank-seo' ) . '</legend><div class="nrseo-seps">';
			foreach ( NRSEO_Frontend::SEPARATORS as $i => $sep ) {
				echo '<label class="nrseo-sep"><input type="radio" name="separator" value="' . esc_attr( $sep ) . '"' . checked( $o['separator'], $sep, false ) . '><span>' . esc_html( $sep ) . '</span></label>';
			}
			/* translators: %s: example title */
			echo '</div><p class="nrseo-help">' . esc_html( sprintf( __( 'The mark between the page title and the site name, as in “%s”.', 'nice-rank-seo' ), NRSEO_Frontend::fill( 'About us %sep% %sitename%' ) ) ) . '</p></fieldset>';
			self::image_field( 'site_image', __( 'Sharing image (optional)', 'nice-rank-seo' ), $o['site_image'], __( 'The wide picture shown when a page with no image of its own is shared on Facebook, X or in a message. 1200 × 630 pixels works best. Leave it empty and your logo from Site representation is used.', 'nice-rank-seo' ) );
			echo '</div></div>';
		} elseif ( 'representation' === $tab ) {
			self::set_row_open( __( 'Organisation or person', 'nice-rank-seo' ), __( 'Choose whether this site represents a business or one person.', 'nice-rank-seo' ) );
			echo '<fieldset class="nrseo-field"><legend class="screen-reader-text">' . esc_html__( 'This site represents', 'nice-rank-seo' ) . '</legend>';
			echo '<label class="nrseo-radio"><input type="radio" name="represent" value="organization"' . checked( $o['represent'], 'organization', false ) . '> ' . esc_html__( 'Organisation', 'nice-rank-seo' ) . '</label><label class="nrseo-radio"><input type="radio" name="represent" value="person"' . checked( $o['represent'], 'person', false ) . '> ' . esc_html__( 'Person', 'nice-rank-seo' ) . '</label></fieldset></div></div>';
			self::set_row_open( __( 'Organisation', 'nice-rank-seo' ), __( 'Used when the site represents an organisation.', 'nice-rank-seo' ) );
			self::field( 'org_name', __( 'Organisation name', 'nice-rank-seo' ), $o['org_name'], '', NRSEO_Frontend::site_name() );
			self::image_field( 'org_logo', __( 'Organisation logo', 'nice-rank-seo' ), $o['org_logo'], __( 'A square image of at least 112 × 112 pixels. Search engines show it beside results about you, and it is also used when a page is shared unless you add a separate sharing image in Site basics.', 'nice-rank-seo' ) );
			echo '</div></div>';
			self::set_row_open( __( 'Person', 'nice-rank-seo' ), __( 'Used when the site represents a person.', 'nice-rank-seo' ) );
			echo '<div class="nrseo-field"><label for="nrseo-s-person">' . esc_html__( 'Person', 'nice-rank-seo' ) . '</label>';
			wp_dropdown_users(
				array(
					'name'             => 'person',
					'id'               => 'nrseo-s-person',
					'class'            => 'nrseo-input',
					'selected'         => (int) $o['person'],
					'show_option_none' => __( 'Choose a user', 'nice-rank-seo' ),
					'capability'       => array( 'edit_posts' ),
				)
			);
			echo '</div></div></div>';
			self::set_row_open( __( 'Other profiles', 'nice-rank-seo' ), __( 'Profiles elsewhere on the web that belong to this organisation or person.', 'nice-rank-seo' ) );
			foreach ( array(
				'facebook'  => 'Facebook',
				'x'         => 'X',
				'instagram' => 'Instagram',
				'linkedin'  => 'LinkedIn',
				'youtube'   => 'YouTube',
			) as $key => $label ) {
				self::field( 'profiles[' . $key . ']', $label, $o['profiles'][ $key ], '', 'https://', 'url' );
			}
			echo '</div></div>';
		} elseif ( 'content' === $tab ) {
			/* translators: 1-5: placeholder names such as %title%, each shown as code */
			$vars = sprintf( __( 'You can use %1$s, %2$s, %3$s, %4$s and %5$s.', 'nice-rank-seo' ), '<code>%title%</code>', '<code>%sitename%</code>', '<code>%tagline%</code>', '<code>%sep%</code>', '<code>%excerpt%</code>' );
			self::set_row_open( __( 'Homepage', 'nice-rank-seo' ), __( 'The title and description of your front page in search results.', 'nice-rank-seo' ) );
			self::field( 'home_title', __( 'Search title', 'nice-rank-seo' ), $o['home_title'], $vars );
			self::field( 'home_desc', __( 'Description', 'nice-rank-seo' ), $o['home_desc'], __( 'Leave empty to use the site tagline.', 'nice-rank-seo' ) );
			echo '</div></div>';
			foreach ( NRSEO_Seo::post_types() as $type ) {
				$obj = get_post_type_object( $type );
				if ( ! $obj ) {
					continue;
				}
				/* translators: %s: content type name, e.g. Posts */
				self::set_row_open( $obj->labels->name, sprintf( __( 'The search title used for %s that have none of their own.', 'nice-rank-seo' ), strtolower( $obj->labels->name ) ) );
				self::field( 'templates[' . $type . ']', __( 'Search title template', 'nice-rank-seo' ), $o['templates'][ $type ] ?? '', $vars, '%title% %sep% %sitename%' );
				echo '</div></div>';
			}
		} else {
			echo '<h2 class="nrseo-group">' . esc_html__( 'Collect leads from', 'nice-rank-seo' ) . '</h2>';
			foreach ( self::form_plugins() as $key => $form ) {
				self::feature( 'capture[' . $key . ']', 'woocommerce' === $key ? 'cart' : 'mail', $form[0], 'woocommerce' === $key ? __( 'Each order’s customer becomes a lead.', 'nice-rank-seo' ) : __( 'Every submission becomes a lead.', 'nice-rank-seo' ), ! empty( $s['capture'][ $key ] ), $form[1] ? '' : __( 'Not installed.', 'nice-rank-seo' ) );
			}
			echo '<p class="nrseo-help">' . wp_kses( __( 'No form plugin? Add the Nice Rank form block to a page, or the shortcode <code>[nice_rank_form]</code>.', 'nice-rank-seo' ), array( 'code' => array() ) ) . '</p>';
			echo '<h2 class="nrseo-group">' . esc_html__( 'Email', 'nice-rank-seo' ) . '</h2>';
			echo wp_kses( '<div class="nrseo-feature nrseo-feature-wide"><span class="nrseo-feature-icon">' . NRSEO_UI::icon( 'mail', 22 ) . '</span><div class="nrseo-feature-text"><label for="nrseo-notify">' . esc_html__( 'Email new leads to', 'nice-rank-seo' ) . '</label><p id="nrseo-notify-d">' . esc_html__( 'Sent for each lead from the Nice Rank form. Other form plugins send their own emails. Leave empty for no email.', 'nice-rank-seo' ) . '</p><input class="nrseo-input" type="email" id="nrseo-notify" name="notify_email" value="' . esc_attr( $s['notify_email'] ) . '" placeholder="name@example.com" aria-describedby="nrseo-notify-d"></div></div>', nrseo_allowed_html() );
			echo '<h2 class="nrseo-group">' . esc_html__( 'Privacy and data', 'nice-rank-seo' ) . '</h2>';
			self::feature( 'attribution', 'pin', __( 'Remember where leads come from', 'nice-rank-seo' ), __( 'Keeps each visitor’s first page and the site they came from in one cookie for 30 days. Switch it off if your cookie policy doesn’t allow it.', 'nice-rank-seo' ), ! empty( $s['attribution'] ) );
			echo wp_kses( '<div class="nrseo-feature"><span class="nrseo-feature-icon">' . NRSEO_UI::icon( 'calendar', 22 ) . '</span><div class="nrseo-feature-text"><label for="nrseo-retention">' . esc_html( nrseo_standalone() ? __( 'Keep leads on this site for', 'nice-rank-seo' ) : __( 'Keep sent leads on this site for', 'nice-rank-seo' ) ) . '</label><p>' . esc_html( nrseo_standalone() ? __( '0 keeps them. Older leads are deleted from this site for good, so export them first if you need them.', 'nice-rank-seo' ) : __( '0 keeps them. Leads that have not reached Nice Rank are never removed automatically.', 'nice-rank-seo' ) ) . '</p></div><span class="nrseo-days"><input class="nrseo-input" type="number" id="nrseo-retention" name="retention_days" min="0" max="3650" value="' . esc_attr( (int) $s['retention_days'] ) . '"> ' . esc_html__( 'days', 'nice-rank-seo' ) . '</span></div>', nrseo_allowed_html() );
		}

		echo '</div><footer class="nrseo-card-foot"><button type="submit" class="nrseo-btn nrseo-btn-primary">' . esc_html__( 'Save changes', 'nice-rank-seo' ) . '</button></footer></form></section>';
		NRSEO_UI::close();
	}

	public static function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_save_settings' );
		$tab  = isset( $_POST['tab'] ) ? sanitize_key( wp_unslash( $_POST['tab'] ) ) : '';
		$tab  = isset( self::settings_tabs()[ $tab ] ) ? $tab : 'features';
		$o    = NRSEO_Frontend::options();
		$text = function ( $key ) {
			return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		};
		if ( 'leads' === $tab ) {
			$capture = array();
			$posted  = isset( $_POST['capture'] ) ? (array) wp_unslash( $_POST['capture'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only keys are read.
			foreach ( array_keys( nrseo_settings()['capture'] ) as $key ) {
				$capture[ $key ] = empty( $posted[ $key ] ) ? 0 : 1;
			}
			update_option(
				'nrseo_settings',
				array(
					'capture'        => $capture,
					'retention_days' => isset( $_POST['retention_days'] ) ? min( 3650, absint( $_POST['retention_days'] ) ) : 0,
					'attribution'    => empty( $_POST['attribution'] ) ? 0 : 1,
					'standalone'     => empty( nrseo_settings()['standalone'] ) ? 0 : 1,
					'notify_email'   => isset( $_POST['notify_email'] ) && is_email( sanitize_email( wp_unslash( $_POST['notify_email'] ) ) ) ? sanitize_email( wp_unslash( $_POST['notify_email'] ) ) : '',
				)
			);
		} else {
			if ( 'features' === $tab ) {
				$posted = isset( $_POST['features'] ) ? (array) wp_unslash( $_POST['features'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- only keys are read.
				foreach ( array_keys( $o['features'] ) as $key ) {
					$o['features'][ $key ] = empty( $posted[ $key ] ) ? 0 : 1;
				}
			} elseif ( 'basics' === $tab ) {
				$o['site_name']  = $text( 'site_name' );
				$o['alt_name']   = $text( 'alt_name' );
				$sep             = isset( $_POST['separator'] ) ? wp_unslash( $_POST['separator'] ) : '-'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked against the allowed list.
				$o['separator']  = in_array( $sep, NRSEO_Frontend::SEPARATORS, true ) ? $sep : '-';
				$o['site_image'] = isset( $_POST['site_image'] ) ? absint( $_POST['site_image'] ) : 0;
			} elseif ( 'representation' === $tab ) {
				$o['represent'] = 'person' === $text( 'represent' ) ? 'person' : 'organization';
				$o['org_name']  = $text( 'org_name' );
				$o['org_logo']  = isset( $_POST['org_logo'] ) ? absint( $_POST['org_logo'] ) : 0;
				$o['person']    = isset( $_POST['person'] ) ? max( 0, (int) $_POST['person'] ) : 0;
				$posted         = isset( $_POST['profiles'] ) ? (array) wp_unslash( $_POST['profiles'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cleaned below.
				foreach ( array_keys( $o['profiles'] ) as $key ) {
					$url                   = isset( $posted[ $key ] ) ? esc_url_raw( trim( (string) $posted[ $key ] ) ) : '';
					$o['profiles'][ $key ] = 0 === strpos( $url, 'https://' ) && strlen( $url ) > 8 ? $url : '';
				}
			} else {
				$o['home_title'] = '' !== $text( 'home_title' ) ? $text( 'home_title' ) : NRSEO_Frontend::defaults()['home_title'];
				$o['home_desc']  = $text( 'home_desc' );
				$posted          = isset( $_POST['templates'] ) ? (array) wp_unslash( $_POST['templates'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is cleaned below.
				$o['templates']  = array();
				foreach ( NRSEO_Seo::post_types() as $type ) {
					$value = isset( $posted[ $type ] ) ? sanitize_text_field( (string) $posted[ $type ] ) : '';
					if ( '' !== $value ) {
						$o['templates'][ $type ] = $value;
					}
				}
			}
			update_option( 'nrseo_seo', $o );
		}
		set_transient( 'nrseo_notice_' . get_current_user_id(), array( 'success', __( 'Settings saved.', 'nice-rank-seo' ) ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-settings&tab=' . $tab ) );
		exit;
	}
}
