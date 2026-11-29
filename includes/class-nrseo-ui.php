<?php
/**
 * Shared pieces of the Nice Rank screens: the frame with its own menu, icons, the logo and small charts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_UI {

	/** Page slug => [ tabs (key => label), current tab ]: a second level shown under that page's menu item. */
	public static $subnav = array();

	/** Line icons, drawn with the current text colour. */
	public static function icon( $name, $size = 20 ) {
		$paths = array(
			'dashboard' => '<path d="M21 12a9 9 0 1 1-9-9v9z"/><path d="M15 3.6A9 9 0 0 1 20.4 9H15z"/>',
			'tasks'     => '<rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 3h6v3H9z"/><path d="m9 13 2 2 4-4"/>',
			'leads'     => '<path d="M3 13h5l1.5 3h5L16 13h5"/><path d="M5.5 5h13L21 13v6H3v-6z"/>',
			'seo'       => '<circle cx="11" cy="11" r="6"/><path d="m20 20-4.6-4.6"/>',
			'settings'  => '<path d="M4 6h8M16 6h4M4 12h2M10 12h10M4 18h10M18 18h2"/><circle cx="14" cy="6" r="2"/><circle cx="8" cy="12" r="2"/><circle cx="16" cy="18" r="2"/>',
			'setup'     => '<path d="M5 21V4h11l-1.5 4 1.5 4H5"/>',
			'check'     => '<path d="m5 12.5 4.5 4.5L19 7"/>',
			'chevron'   => '<path d="m9 6 6 6-6 6"/>',
			'clock'     => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
			'external'  => '<path d="M14 5h5v5M19 5l-8 8M11 7H6v11h11v-5"/>',
			'mail'      => '<rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/>',
			'cart'      => '<path d="M3 4h2l2.5 11h10L20 7H6.5"/><circle cx="9" cy="19" r="1.5"/><circle cx="17" cy="19" r="1.5"/>',
			'pin'       => '<path d="M12 21s7-6.2 7-11a7 7 0 0 0-14 0c0 4.800 7 11 7 11z"/><circle cx="12" cy="10" r="2.500"/>',
			'calendar'  => '<rect x="4" y="5" width="16" height="16" rx="2"/><path d="M8 3v4M16 3v4M4 10h16"/>',
			'plug'      => '<path d="M9 3v5M15 3v5M6 8h12v3a6 6 0 0 1-12 0zM12 17v4"/>',
			'alert'     => '<path d="M12 4 2.500 20h19z"/><path d="M12 10v4M12 17v.5"/>',
			'info'      => '<circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 7.500v.5"/>',
			'edit'      => '<path d="m4 20 1-4L16 5l3 3L8 19z"/>',
			'download'  => '<path d="M12 4v11M7 11l5 5 5-5M5 20h14"/>',
			'refresh'   => '<path d="M20 11a8 8 0 0 0-14.500-4M4 4v4h4M4 13a8 8 0 0 0 14.500 4M20 20v-4h-4"/>',
			'send'      => '<path d="M4 12 20 4l-6 16-3-7z"/>',
			'redirect'  => '<path d="M4 6v5a3 3 0 0 0 3 3h12"/><path d="m15 10 4 4-4 4"/>',
			'robot'     => '<rect x="5" y="9" width="14" height="10" rx="2"/><path d="M12 5v4M9.5 13.5v1M14.5 13.5v1M3 13v3M21 13v3"/><circle cx="12" cy="4" r="1"/>',
		);
		return '<svg class="nrseo-icon nrseo-icon-' . sanitize_html_class( $name ) . '" width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ( $paths[ $name ] ?? '' ) . '</svg>';
	}

	public static function logo() {
		return '<span class="nrseo-logo" role="img" aria-label="Nice Rank"><svg viewBox="190 200 1010 885" aria-hidden="true" focusable="false"><path class="nrseo-logo-blue" d="M210 370H505V488L655 370H920L1020 488V1085H765V576H612L465 693V1085H210Z"/><path class="nrseo-logo-cyan" d="M865 228H1172L1095 537L952 373L995 328H762Z"/></svg><span class="nrseo-logo-text" aria-hidden="true"><span class="nrseo-logo-name">Nice Rank</span><span class="nrseo-logo-tag">SEO</span></span></span>';
	}

	/**
	 * Every screen: [ label, icon, capability, menu ]. Each screen is listed in one menu only:
	 * 'wp' is the WordPress sidebar, 'inner' is the Nice Rank menu beside the page.
	 */
	public static function pages() {
		return array(
			'nice-rank'          => array( __( 'Dashboard', 'nice-rank-seo' ), 'dashboard', 'edit_posts', 'wp' ),
			'nice-rank-tasks'    => array( __( 'Task list', 'nice-rank-seo' ), 'tasks', 'edit_posts', 'inner' ),
			'nice-rank-leads'    => array( __( 'Leads', 'nice-rank-seo' ), 'leads', 'manage_options', 'wp' ),
			'nice-rank-seo'      => array( __( 'SEO pages', 'nice-rank-seo' ), 'seo', 'edit_posts', 'inner' ),
			'nice-rank-redirects' => array( __( 'Redirects', 'nice-rank-seo' ), 'redirect', 'manage_options', 'inner' ),
			'nice-rank-local'    => array( __( 'Local SEO', 'nice-rank-seo' ), 'pin', 'manage_options', 'inner' ),
			'nice-rank-robots'   => array( __( 'Robots.txt', 'nice-rank-seo' ), 'robot', 'manage_options', 'inner' ),
			'nice-rank-setup'    => array( __( 'Setup', 'nice-rank-seo' ), 'setup', 'manage_options', 'inner' ),
			'nice-rank-settings' => array( __( 'Settings', 'nice-rank-seo' ), 'settings', 'manage_options', 'wp' ),
		);
	}

	/**
	 * Opens the frame: the Nice Rank menu on the left and the main column.
	 *
	 * @param string $current Page slug.
	 * @param bool   $rail    Whether a right-hand column follows (close it with rail_open / close).
	 */
	public static function open( $current, $rail = false ) {
		echo wp_kses( '<div class="nrseo-app"><aside class="nrseo-nav">' . self::logo() . '<nav aria-label="Nice Rank"><ul>', nrseo_allowed_html() );
		foreach ( self::pages() as $slug => $page ) {
			if ( ! current_user_can( $page[2] ) ) {
				continue;
			}
			$has_tabs = $slug === $current && isset( self::$subnav[ $slug ] );
			// A screen that lives in the WordPress sidebar appears here only while it is open and has tabs to show.
			if ( 'inner' !== $page[3] && ! $has_tabs ) {
				continue;
			}
			if ( 'inner' === $page[3] ) {
				echo wp_kses( '<li><a href="' . esc_url( admin_url( 'admin.php?page=' . $slug ) ) . '"' . ( $slug === $current ? ' class="is-current" aria-current="page"' : '' ) . '>' . self::icon( $page[1] ) . '<span>' . esc_html( $page[0] ) . '</span></a>', nrseo_allowed_html() );
			} else {
				// Only its tabs are listed, under a plain heading; the screen itself is in the WordPress sidebar.
				echo '<li class="nrseo-nav-tabs"><span class="nrseo-nav-heading">' . esc_html( $page[0] ) . '</span>';
			}
			if ( $has_tabs ) {
				echo '<ul class="nrseo-subnav">';
				foreach ( self::$subnav[ $slug ][0] as $tab => $label ) {
					echo '<li><a href="' . esc_url( admin_url( 'admin.php?page=' . $slug . '&tab=' . $tab ) ) . '"' . ( $tab === self::$subnav[ $slug ][1] ? ' class="is-current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a></li>';
				}
				echo '</ul>';
			}
			echo '</li>';
		}
		echo '</ul></nav></aside><div class="nrseo-body' . ( $rail ? ' has-rail' : '' ) . '"><main class="nrseo-main">';
		self::banners();
		/** Fires under the banners on each Nice Rank SEO screen. $current is the screen's page slug. */
		do_action( 'nrseo_after_banners', $current );
	}

	public static function rail_open() {
		echo '</main><aside class="nrseo-rail">';
	}

	public static function close( $rail = false ) {
		echo ( $rail ? '</aside>' : '</main>' ) . '</div></div>';
	}

	/** Messages that matter on every screen. */
	private static function banners() {
		$own = get_transient( 'nrseo_notice_' . get_current_user_id() );
		if ( is_array( $own ) ) {
			delete_transient( 'nrseo_notice_' . get_current_user_id() );
			self::banner( 'success' === $own[0] ? 'good' : ( 'error' === $own[0] ? 'bad' : 'warn' ), $own[1] );
		}
		if ( NRSEO_Connect::needs_reconnect() ) {
			self::banner( 'bad', __( 'This site needs reconnecting to Nice Rank. Leads are being saved here and will be sent once it is reconnected.', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-setup' ), __( 'Reconnect', 'nice-rank-seo' ) );
		}
		if ( '0' === (string) get_option( 'blog_public' ) ) {
			self::banner( 'warn', __( 'Search engines are asked not to index this site, so its pages can’t rank.', 'nice-rank-seo' ), current_user_can( 'manage_options' ) ? admin_url( 'options-reading.php' ) : '', __( 'Change it in Settings › Reading', 'nice-rank-seo' ) );
		}
	}

	public static function banner( $tone, $text, $url = '', $link_text = '' ) {
		echo wp_kses( '<div class="nrseo-banner nrseo-banner-' . esc_attr( $tone ) . '" role="' . ( 'good' === $tone ? 'status' : 'alert' ) . '">' . self::icon( 'good' === $tone ? 'check' : 'alert' ) . '<p>' . esc_html( $text ) . ( $url ? ' <a href="' . esc_url( $url ) . '">' . esc_html( $link_text ) . '</a>' : '' ) . '</p></div>', nrseo_allowed_html() );
	}

	/** A card heading block: page title (h1) or section title (h2), an optional line under it and optional buttons. */
	public static function head( $title, $text = '', $actions = '', $level = 1 ) {
		$tag = 1 === $level ? 'h1' : 'h2';
		echo wp_kses( '<header class="nrseo-head"><div><' . $tag . '>' . esc_html( $title ) . '</' . $tag . '>' . ( '' !== $text ? '<p>' . esc_html( $text ) . '</p>' : '' ) . '</div>' . ( '' !== $actions ? '<div class="nrseo-actions">' . $actions . '</div>' : '' ) . '</header>', nrseo_allowed_html() );
	}

	public static function minutes( $m ) {
		$m = (int) $m;
		if ( $m < 60 ) {
			return $m . 'm';
		}
		return floor( $m / 60 ) . 'h' . ( $m % 60 ? ' ' . ( $m % 60 ) . 'm' : '' );
	}

	/** Change against the period before, as "+12%" in green or "-8%" in red. Empty when there is nothing to compare. */
	public static function delta( $now, $before ) {
		if ( $before <= 0 ) {
			return '';
		}
		$pct = ( $now - $before ) / $before * 100;
		return '<span class="nrseo-delta ' . ( $pct >= 0 ? 'is-up' : 'is-down' ) . '">' . esc_html( ( $pct >= 0 ? '+' : '' ) . number_format_i18n( $pct, 1 ) . '%' ) . '</span>';
	}

	/**
	 * An area chart of one number per day.
	 *
	 * @param array  $series date (Y-m-d) => count, oldest first.
	 * @param string $label  What the numbers are, for screen readers and point tooltips.
	 */
	public static function chart( array $series, $label ) {
		$w     = 1000;
		$h     = 240;
		$left  = 36;
		$right = 12;
		$top   = 12;
		$base  = $h - 30;
		$n     = count( $series );
		$max   = max( 4, (int) ( ceil( max( $series ) / 4 ) * 4 ) );
		$step  = $n > 1 ? ( $w - $left - $right ) / ( $n - 1 ) : 0;
		$svg   = '<svg class="nrseo-chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . esc_attr( $label ) . '">';
		for ( $i = 0; $i <= 4; $i++ ) {
			$y    = $base - ( $base - $top ) * $i / 4;
			$svg .= '<line class="nrseo-grid" x1="' . $left . '" x2="' . ( $w - $right ) . '" y1="' . $y . '" y2="' . $y . '"/><text class="nrseo-axis" x="' . ( $left - 8 ) . '" y="' . ( $y + 4 ) . '" text-anchor="end">' . (int) ( $max * $i / 4 ) . '</text>';
		}
		$points = array();
		$dots   = '';
		$i      = 0;
		foreach ( $series as $date => $value ) {
			$x        = round( $left + $step * $i, 1 );
			$y        = round( $base - ( $base - $top ) * $value / $max, 1 );
			$points[] = $x . ',' . $y;
			$pretty   = wp_date( 'M j', strtotime( $date . ' 12:00:00' ) );
			$dots    .= '<circle class="nrseo-dot" cx="' . $x . '" cy="' . $y . '" r="4"><title>' . esc_html( $pretty . ': ' . number_format_i18n( $value ) ) . '</title></circle>';
			if ( 0 === $i % 4 ) {
				$svg .= '<text class="nrseo-axis" x="' . $x . '" y="' . ( $h - 8 ) . '" text-anchor="middle">' . esc_html( $pretty ) . '</text>';
			}
			++$i;
		}
		if ( $points ) {
			$svg .= '<polygon class="nrseo-area" points="' . $left . ',' . $base . ' ' . implode( ' ', $points ) . ' ' . round( $left + $step * ( $n - 1 ), 1 ) . ',' . $base . '"/><polyline class="nrseo-line" points="' . implode( ' ', $points ) . '"/>' . $dots;
		}
		return $svg . '</svg>';
	}
}
