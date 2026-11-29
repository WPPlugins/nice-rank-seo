<?php
/**
 * The welcome setup: a pop-up on the plugin's own screens that asks a new site for the information the plugin
 * needs, a few questions at a time. Each step is saved as it is finished, so it can be left and picked up later.
 *
 * It only ever appears on Nice Rank SEO's screens, to people who can manage the site, and "Finish later" closes it.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Welcome {

	const OPTION       = 'nrseo_welcome';
	const MAX_DISMISS  = 3;

	public static function init() {
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ), 20 );
		add_action( 'admin_footer', array( __CLASS__, 'render' ) );
		add_action( 'wp_ajax_nrseo_welcome', array( __CLASS__, 'ajax' ) );
		add_action( 'nrseo_after_banners', array( __CLASS__, 'resume_card' ) );
	}

	/** The steps, in order: key => [ short name, optional? ]. */
	public static function steps() {
		return array(
			'site'     => array( __( 'Your site', 'nice-rank-seo' ), false ),
			'org'      => array( __( 'Your organisation', 'nice-rank-seo' ), false ),
			'business' => array( __( 'Your business', 'nice-rank-seo' ), false ),
			'tracking' => array( __( 'Tracking', 'nice-rank-seo' ), true ),
			'connect'  => array( __( 'Nice Rank', 'nice-rank-seo' ), true ),
		);
	}

	/**
	 * Where this site is with the welcome setup. A site that was already set up before this existed starts as done.
	 *
	 * @return array { step: int, done: bool, dismissed: int }
	 */
	public static function state() {
		$s = get_option( self::OPTION );
		if ( ! is_array( $s ) ) {
			$existing = false !== get_option( 'nrseo_seo' ) || false !== get_option( 'nrseo_local' ) || NRSEO_Connect::is_connected() || ! empty( nrseo_settings()['standalone'] );
			$s        = array(
				'step'      => 0,
				'done'      => $existing ? 1 : 0,
				'dismissed' => 0,
			);
			update_option( self::OPTION, $s, false );
		}
		return array(
			'step'      => max( 0, min( count( self::steps() ), (int) ( $s['step'] ?? 0 ) ) ),
			'done'      => ! empty( $s['done'] ),
			'dismissed' => (int) ( $s['dismissed'] ?? 0 ),
		);
	}

	private static function on_plugin_screen() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- only read to decide which screen this is.
		return 0 === strpos( $page, 'nice-rank' ) ? $page : '';
	}

	/** True when the address asks for the setup to be opened, from the "Continue setup" button. */
	private static function asked_for() {
		return ! empty( $_GET['nrseo_welcome'] ); // phpcs:ignore WordPress.Security.NonceVerification -- only opens a pop-up; nothing is changed.
	}

	/** Whether the pop-up should open by itself on this screen. */
	public static function should_open() {
		if ( ! self::on_plugin_screen() || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		if ( self::asked_for() ) {
			return true;
		}
		$s = self::state();
		return ! $s['done'] && $s['dismissed'] < self::MAX_DISMISS;
	}

	public static function assets() {
		if ( ! self::should_open() ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'nrseo-welcome', NRSEO_URL . 'assets/welcome.css', array( 'nrseo-admin' ), NRSEO_VERSION );
		wp_enqueue_script( 'nrseo-welcome', NRSEO_URL . 'assets/welcome.js', array( 'nrseo-admin' ), NRSEO_VERSION, true );
		wp_localize_script(
			'nrseo-welcome',
			'nrseoWelcome',
			array(
				'ajax'  => admin_url( 'admin-ajax.php' ),
				'home'  => admin_url( 'admin.php?page=nice-rank' ),
				'nonce' => wp_create_nonce( 'nrseo_welcome' ),
				'start' => self::asked_for() && self::state()['done'] ? 0 : self::state()['step'],
				'intro' => ! self::asked_for() && 0 === self::state()['step'],
				'text'  => array(
					'saving' => __( 'Saving…', 'nice-rank-seo' ),
					'fail'   => __( 'Couldn’t save. Check your connection and try again.', 'nice-rank-seo' ),
				),
			)
		);
	}

	// ---- Saving ----

	private static function finish( $data ) {
		$s = self::state();
		update_option( self::OPTION, array_merge( $s, $data ), false );
	}

	public static function ajax() {
		check_ajax_referer( 'nrseo_welcome', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You don’t have permission to do that.', 'nice-rank-seo' ) ), 403 );
		}
		$do    = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$keys  = array_keys( self::steps() );
		$state = self::state();
		$post  = static function ( $key ) {
			return isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		};

		if ( 'later' === $do ) {
			self::finish( array( 'dismissed' => $state['dismissed'] + 1 ) );
			wp_send_json_success();
		}
		if ( 'done' === $do ) {
			self::finish(
				array(
					'done' => 1,
					'step' => count( $keys ),
				)
			);
			wp_send_json_success();
		}
		if ( 'standalone' === $do ) {
			$settings               = nrseo_settings();
			$settings['standalone'] = 1;
			if ( '' === $settings['notify_email'] ) {
				$settings['notify_email'] = sanitize_email( (string) get_option( 'admin_email' ) );
			}
			update_option( 'nrseo_settings', $settings );
			wp_send_json_success();
		}
		if ( 'save' !== $do ) {
			wp_send_json_error( array( 'message' => __( 'Nothing was changed.', 'nice-rank-seo' ) ) );
		}

		$step   = $post( 'step' );
		$errors = array();
		if ( 'site' === $step || 'org' === $step ) {
			$stored = get_option( 'nrseo_seo', array() );
			$stored = is_array( $stored ) ? $stored : array();
			if ( 'site' === $step ) {
				$stored['site_name'] = substr( $post( 'site_name' ), 0, 200 );
				$stored['alt_name']  = substr( $post( 'alt_name' ), 0, 200 );
				$stored['home_desc'] = substr( $post( 'home_desc' ), 0, 320 );
			} else {
				$logo                = isset( $_POST['org_logo'] ) ? absint( $_POST['org_logo'] ) : 0;
				$stored['org_name']  = substr( $post( 'org_name' ), 0, 200 );
				$stored['org_logo']  = $logo && wp_attachment_is_image( $logo ) ? $logo : 0;
				$profiles            = isset( $stored['profiles'] ) && is_array( $stored['profiles'] ) ? $stored['profiles'] : array();
				foreach ( array_keys( NRSEO_Frontend::defaults()['profiles'] ) as $key ) {
					$url = $post( 'profile_' . $key );
					if ( '' !== $url && ! preg_match( '#^https?://#i', $url ) ) {
						$url = 'https://' . $url;
					}
					$profiles[ $key ] = esc_url_raw( $url, array( 'http', 'https' ) );
				}
				$stored['profiles'] = $profiles;
			}
			update_option( 'nrseo_seo', $stored );
		} elseif ( 'business' === $step ) {
			$o       = NRSEO_Local::options();
			$type    = $post( 'type' );
			$country = strtoupper( preg_replace( '/[^A-Za-z]/', '', $post( 'country' ) ) );
			$o       = array_merge(
				$o,
				array(
					'type'     => isset( NRSEO_Local::types()[ $type ] ) ? $type : 'LocalBusiness',
					'phone'    => substr( $post( 'phone' ), 0, 40 ),
					'street'   => substr( $post( 'street' ), 0, 200 ),
					'city'     => substr( $post( 'city' ), 0, 100 ),
					'region'   => substr( $post( 'region' ), 0, 100 ),
					'postcode' => substr( $post( 'postcode' ), 0, 20 ),
					'country'  => 2 === strlen( $country ) ? $country : '',
				)
			);
			if ( '' !== $post( 'country' ) && '' === $o['country'] ) {
				$errors[] = __( 'The country should be two letters, such as US or AU.', 'nice-rank-seo' );
			}
			// Opening hours that were never set stay unset, so the hours table is not printed as "Closed" all week.
			$set = false;
			foreach ( $o['hours'] as $h ) {
				$set = $set || '' !== $h['state'];
			}
			if ( ! $set ) {
				unset( $o['hours'] );
			}
			update_option( NRSEO_Local::OPTION, $o, false );
		} elseif ( 'tracking' === $step ) {
			$current = NRSEO_Integrations::options();
			// These may arrive as a whole meta tag; clean() keeps only the code inside.
			$raw_google = isset( $_POST['google'] ) ? wp_unslash( $_POST['google'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- clean() reduces it to letters, digits, dashes and underscores.
			list( $values, $errors ) = NRSEO_Integrations::clean( $post( 'ga4' ), $post( 'gtm' ), $raw_google, $current['bing'] );
			update_option( NRSEO_Integrations::OPTION, array_merge( $current, $values ) );
		} elseif ( 'connect' !== $step ) {
			wp_send_json_error( array( 'message' => __( 'Nothing was changed.', 'nice-rank-seo' ) ) );
		}

		if ( $errors ) {
			wp_send_json_error( array( 'message' => implode( ' ', $errors ) ) );
		}
		$index = (int) array_search( $step, $keys, true ) + 1;
		self::finish( array( 'step' => max( $state['step'], $index ) ) );
		wp_send_json_success( array( 'step' => $index ) );
	}

	// ---- The "finish setting up" card on the Dashboard ----

	public static function resume_card( $current ) {
		if ( 'nice-rank' !== $current || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = self::state();
		$total = count( self::steps() );
		if ( $s['done'] ) {
			return;
		}
		echo '<section class="nrseo-card nrseo-resume" aria-label="' . esc_attr__( 'Finish setting up', 'nice-rank-seo' ) . '"><div class="nrseo-resume-text"><strong>';
		/* translators: 1: steps done, 2: all steps */
		echo esc_html( sprintf( __( 'Finish setting up Nice Rank SEO · %1$d of %2$d steps done', 'nice-rank-seo' ), $s['step'], $total ) );
		echo '</strong><span>' . esc_html__( 'A few more answers and search engines get the right name, logo and business details for this site.', 'nice-rank-seo' ) . '</span><div class="nrseo-wz-bar" aria-hidden="true">';
		for ( $i = 0; $i < $total; $i++ ) {
			echo '<i' . ( $i < $s['step'] ? ' class="is-done"' : '' ) . '></i>';
		}
		echo '</div></div><a class="nrseo-btn nrseo-btn-primary" href="' . esc_url( admin_url( 'admin.php?page=nice-rank&nrseo_welcome=1' ) ) . '">' . esc_html( $s['step'] ? __( 'Continue setup', 'nice-rank-seo' ) : __( 'Start setup', 'nice-rank-seo' ) ) . '</a></section>';
	}

	// ---- The pop-up ----

	private static function field( $name, $label, $value, $placeholder = '', $type = 'text', $help = '' ) {
		echo '<label class="nrseo-wz-field"><span>' . esc_html( $label ) . '</span><input type="' . esc_attr( $type ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"' . ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' ) . ' autocomplete="off">' . ( '' !== $help ? '<small>' . esc_html( $help ) . '</small>' : '' ) . '</label>';
	}

	/** Opens one step: its number, the progress bar, a heading and a line under it. */
	private static function step_open( $key, $index, $title, $intro ) {
		$steps = self::steps();
		$total = count( $steps );
		echo '<section class="nrseo-wz-step" data-step="' . esc_attr( $key ) . '" hidden><div class="nrseo-wz-top"><div class="nrseo-wz-row"><span class="nrseo-wz-count">';
		/* translators: 1: step number, 2: number of steps, 3: step name */
		echo esc_html( sprintf( __( 'Step %1$d of %2$d · %3$s', 'nice-rank-seo' ), $index + 1, $total, $steps[ $key ][0] ) );
		if ( $steps[ $key ][1] ) {
			echo ' <em>' . esc_html__( 'optional', 'nice-rank-seo' ) . '</em>';
		}
		echo '</span><button type="button" class="nrseo-wz-x" data-wz="later" aria-label="' . esc_attr__( 'Close and finish later', 'nice-rank-seo' ) . '">' . wp_kses( '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>', nrseo_allowed_html() ) . '</button></div><div class="nrseo-wz-bar" aria-hidden="true">';
		for ( $i = 0; $i < $total; $i++ ) {
			echo '<i' . ( $i <= $index ? ' class="is-done"' : '' ) . '></i>';
		}
		echo '</div><h2 class="nrseo-wz-title" tabindex="-1">' . esc_html( $title ) . '</h2><p class="nrseo-wz-intro">' . esc_html( $intro ) . '</p></div><div class="nrseo-wz-body">';
	}

	private static function step_close( $first, $last_label = '' ) {
		echo '</div><p class="nrseo-wz-error" role="alert" hidden></p><div class="nrseo-wz-foot"><button type="button" class="nrseo-wz-link" data-wz="later">' . esc_html__( 'Finish later', 'nice-rank-seo' ) . '</button><div class="nrseo-wz-actions"><button type="button" class="nrseo-btn" data-wz="back">' . esc_html__( 'Back', 'nice-rank-seo' ) . '</button><button type="button" class="nrseo-btn nrseo-btn-primary" data-wz="next">' . esc_html( '' !== $last_label ? $last_label : __( 'Save & continue', 'nice-rank-seo' ) ) . '</button></div></div></section>';
		unset( $first );
	}

	public static function render() {
		if ( ! self::should_open() ) {
			return;
		}
		$seo   = NRSEO_Frontend::options();
		$local = NRSEO_Local::options();
		$int   = NRSEO_Integrations::options();
		$steps = self::steps();
		$user  = wp_get_current_user();
		$name  = '' !== $user->first_name ? $user->first_name : $user->display_name;
		$site  = get_bloginfo( 'name' );
		$mark  = '<svg viewBox="190 200 1010 885" width="22" height="20" aria-hidden="true" focusable="false"><path fill="#1f4fd8" d="M210 370H505V488L655 370H920L1020 488V1085H765V576H612L465 693V1085H210Z"/><path fill="#3fd3f2" d="M865 228H1172L1095 537L952 373L995 328H762Z"/></svg>';
		$arrow = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';

		echo '<div class="nrseo-wz" id="nrseo-welcome" hidden><div class="nrseo-wz-scrim" aria-hidden="true"></div><div class="nrseo-wz-dialog" role="dialog" aria-modal="true" aria-labelledby="nrseo-wz-heading">';

		// Welcome.
		echo '<section class="nrseo-wz-step nrseo-wz-welcome" data-step="intro" hidden><div class="nrseo-wz-hero"><div class="nrseo-wz-brand"><span class="nrseo-wz-badge">' . wp_kses( $mark, nrseo_allowed_html() ) . '</span><span>' . esc_html__( 'Welcome to Nice Rank SEO', 'nice-rank-seo' ) . '</span></div><h1 id="nrseo-wz-heading" class="nrseo-wz-title" tabindex="-1">';
		/* translators: 1: the person's name, 2: the site's name */
		echo esc_html( sprintf( __( 'Hi %1$s, let’s get %2$s ready for search', 'nice-rank-seo' ), $name, $site ) );
		echo '</h1><p>' . esc_html__( 'Five short steps, about 3 minutes. You can stop any time and pick up where you left off.', 'nice-rank-seo' ) . '</p></div><div class="nrseo-wz-body"><div class="nrseo-wz-why">' . wp_kses( NRSEO_UI::icon( 'info', 22 ), nrseo_allowed_html() ) . '<div><strong>' . esc_html__( 'Why this matters', 'nice-rank-seo' ) . '</strong><span>' . esc_html__( 'Search engines and AI assistants show what a site tells them about itself. These answers become the name, logo, business details and descriptions they read, so the right things appear when people look for you.', 'nice-rank-seo' ) . '</span></div></div><ol class="nrseo-wz-tiles">';
		$n = 0;
		foreach ( $steps as $step ) {
			++$n;
			echo '<li><span class="nrseo-wz-num' . ( $step[1] ? ' is-optional' : '' ) . '">' . esc_html( $step[1] ? sprintf( /* translators: %d: step number */ __( '%d · optional', 'nice-rank-seo' ), $n ) : (string) $n ) . '</span><span>' . esc_html( $step[0] ) . '</span></li>';
		}
		echo '</ol><p class="nrseo-wz-note">' . wp_kses( '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>', nrseo_allowed_html() ) . esc_html__( 'Saved on this site as you go. Nothing is sent anywhere unless you connect to Nice Rank.', 'nice-rank-seo' ) . '</p></div><div class="nrseo-wz-foot"><button type="button" class="nrseo-wz-link" data-wz="later">' . esc_html__( 'I’ll do this later', 'nice-rank-seo' ) . '</button><button type="button" class="nrseo-btn nrseo-btn-primary nrseo-wz-big" data-wz="start">' . esc_html__( 'Let’s start', 'nice-rank-seo' ) . wp_kses( $arrow, nrseo_allowed_html() ) . '</button></div></section>';

		// 1. Your site.
		self::step_open( 'site', 0, __( 'Tell us about your site', 'nice-rank-seo' ), __( 'This is the name and summary search results start from.', 'nice-rank-seo' ) );
		echo '<div class="nrseo-wz-pair">';
		self::field( 'site_name', __( 'Site name', 'nice-rank-seo' ), $seo['site_name'], $site, 'text', __( 'The name shown in search results.', 'nice-rank-seo' ) );
		self::field( 'alt_name', __( 'Other name people use', 'nice-rank-seo' ), $seo['alt_name'], '', 'text', __( 'Optional. A short form or abbreviation.', 'nice-rank-seo' ) );
		echo '</div><label class="nrseo-wz-field"><span>' . esc_html__( 'What is this site about?', 'nice-rank-seo' ) . '</span><textarea name="home_desc" rows="3">' . esc_textarea( $seo['home_desc'] ) . '</textarea><small>' . esc_html__( 'One or two sentences, the way you’d say it to a new customer. Shown under your home page in search results.', 'nice-rank-seo' ) . '</small></label>';
		self::step_close( true );

		// 2. Your organisation.
		self::step_open( 'org', 1, __( 'Who is behind the site?', 'nice-rank-seo' ), __( 'Search engines use this for the panel that appears beside results about you.', 'nice-rank-seo' ) );
		self::field( 'org_name', __( 'Organisation name', 'nice-rank-seo' ), $seo['org_name'], $site );
		$src = $seo['org_logo'] ? wp_get_attachment_image_url( (int) $seo['org_logo'], 'medium' ) : '';
		echo '<div class="nrseo-wz-field nrseo-image-field"><span>' . esc_html__( 'Logo', 'nice-rank-seo' ) . '</span><div class="nrseo-wz-logo"><div class="nrseo-image-preview">' . ( $src ? '<img src="' . esc_url( $src ) . '" alt="">' : '' ) . '</div><input type="hidden" name="org_logo" value="' . esc_attr( (string) (int) $seo['org_logo'] ) . '"><button type="button" class="nrseo-btn nrseo-image-pick">' . esc_html( $src ? __( 'Replace image', 'nice-rank-seo' ) : __( 'Select image', 'nice-rank-seo' ) ) . '</button><button type="button" class="nrseo-btn-link nrseo-image-remove"' . ( $src ? '' : ' hidden' ) . '>' . esc_html__( 'Remove image', 'nice-rank-seo' ) . '</button></div><small>' . esc_html__( 'A square image works best.', 'nice-rank-seo' ) . '</small></div>';
		echo '<span class="nrseo-wz-label">' . esc_html__( 'Social profiles', 'nice-rank-seo' ) . '</span><div class="nrseo-wz-pair">';
		$labels = array(
			'facebook'  => 'Facebook',
			'x'         => 'X',
			'instagram' => 'Instagram',
			'linkedin'  => 'LinkedIn',
			'youtube'   => 'YouTube',
		);
		foreach ( $labels as $key => $label ) {
			self::field( 'profile_' . $key, $label, $seo['profiles'][ $key ], 'https://', 'url' );
		}
		echo '</div>';
		self::step_close( false );

		// 3. Your business.
		self::step_open( 'business', 2, __( 'Where can customers find you?', 'nice-rank-seo' ), __( 'For local results and maps. No place customers visit? Leave it empty and continue.', 'nice-rank-seo' ) );
		echo '<div class="nrseo-wz-pair"><label class="nrseo-wz-field"><span>' . esc_html__( 'Kind of business', 'nice-rank-seo' ) . '</span><select name="type">';
		foreach ( NRSEO_Local::types() as $type => $label ) {
			echo '<option value="' . esc_attr( $type ) . '"' . selected( $local['type'], $type, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label>';
		self::field( 'phone', __( 'Phone', 'nice-rank-seo' ), $local['phone'], '', 'tel' );
		echo '</div>';
		self::field( 'street', __( 'Street address', 'nice-rank-seo' ), $local['street'] );
		echo '<div class="nrseo-wz-pair">';
		self::field( 'city', __( 'Town or city', 'nice-rank-seo' ), $local['city'] );
		self::field( 'region', __( 'State or region', 'nice-rank-seo' ), $local['region'] );
		self::field( 'postcode', __( 'Postcode', 'nice-rank-seo' ), $local['postcode'] );
		self::field( 'country', __( 'Country', 'nice-rank-seo' ), $local['country'], 'US', 'text', __( 'Two letters.', 'nice-rank-seo' ) );
		echo '</div><p class="nrseo-wz-hint">' . esc_html__( 'Opening hours and your Google Business Profile link can be added later on the Local SEO screen.', 'nice-rank-seo' ) . '</p>';
		self::step_close( false );

		// 4. Tracking.
		self::step_open( 'tracking', 3, __( 'Measure your visitors', 'nice-rank-seo' ), __( 'Have a Google Analytics or Tag Manager id? Add it and the plugin places the tag for you. Skip this if you don’t.', 'nice-rank-seo' ) );
		if ( NRSEO_Integrations::site_kit_active() ) {
			echo '<p class="nrseo-wz-hint is-info">' . esc_html__( 'Site Kit by Google is active on this site. Where it already adds a tag, Nice Rank SEO leaves that tag to it.', 'nice-rank-seo' ) . '</p>';
		}
		echo '<div class="nrseo-wz-pair">';
		self::field( 'ga4', __( 'Google Analytics ID', 'nice-rank-seo' ), $int['ga4'], 'G-XXXXXXXXXX' );
		self::field( 'gtm', __( 'Tag Manager ID', 'nice-rank-seo' ), $int['gtm'], 'GTM-XXXXXXX' );
		echo '</div>';
		self::field( 'google', __( 'Google Search Console verification code', 'nice-rank-seo' ), $int['google'], '', 'text', __( 'Optional. Paste the code or the whole tag Google gave you.', 'nice-rank-seo' ) );
		self::step_close( false );

		// 5. Nice Rank.
		self::step_open( 'connect', 4, __( 'Connect to Nice Rank', 'nice-rank-seo' ), __( 'Optional. Everything so far works without it.', 'nice-rank-seo' ) );
		if ( NRSEO_Connect::is_connected() ) {
			echo '<p class="nrseo-wz-hint is-good">' . esc_html__( 'This site is already connected to Nice Rank.', 'nice-rank-seo' ) . '</p>';
		} else {
			echo '<ul class="nrseo-wz-list"><li>' . esc_html__( 'Leads from your forms go to your Nice Rank contacts.', 'nice-rank-seo' ) . '</li><li>' . esc_html__( 'Articles approved in Nice Rank arrive here as drafts for you to publish.', 'nice-rank-seo' ) . '</li><li>' . esc_html__( 'Each page shows its clicks and position in search.', 'nice-rank-seo' ) . '</li></ul>';
			echo '<div class="nrseo-wz-choice"><a class="nrseo-btn nrseo-btn-primary" data-wz="connect" href="' . esc_url( admin_url( 'admin.php?page=nice-rank-setup' ) ) . '">' . esc_html__( 'Connect to Nice Rank', 'nice-rank-seo' ) . '</a><button type="button" class="nrseo-btn" data-wz="standalone">' . esc_html__( 'Use without Nice Rank', 'nice-rank-seo' ) . '</button></div><p class="nrseo-wz-hint">' . esc_html__( 'Connecting never asks for a WordPress password. You can also decide later in Setup.', 'nice-rank-seo' ) . '</p>';
		}
		self::step_close( false, __( 'Finish', 'nice-rank-seo' ) );

		// Done.
		echo '<section class="nrseo-wz-step nrseo-wz-done" data-step="done" hidden><div class="nrseo-wz-check">' . wp_kses( '<svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>', nrseo_allowed_html() ) . '</div><h2 class="nrseo-wz-title" tabindex="-1">';
		/* translators: %s: the person's name */
		echo esc_html( sprintf( __( 'You’re all set, %s', 'nice-rank-seo' ), $name ) );
		echo '</h2><p class="nrseo-wz-intro">' . esc_html__( 'Nice Rank SEO now has what it needs. Everything you entered is in Settings, and you can change it there any time.', 'nice-rank-seo' ) . '</p><span class="nrseo-wz-caps">' . esc_html__( 'Good next steps', 'nice-rank-seo' ) . '</span><div class="nrseo-wz-next">';
		$next = array(
			array( 'seo', __( 'Scan your pages', 'nice-rank-seo' ), __( 'Finds missing titles, thin pages and images without alt text.', 'nice-rank-seo' ), 'admin.php?page=nice-rank-seo' ),
		);
		if ( NRSEO_Import::found() ) {
			$next[] = array( 'download', __( 'Bring over your old SEO plugin’s work', 'nice-rank-seo' ), __( 'Copies the titles, descriptions and keyphrases it saved.', 'nice-rank-seo' ), 'admin.php?page=nice-rank-settings&tab=import' );
		}
		$next[] = array( 'clock', __( 'Add your opening hours', 'nice-rank-seo' ), __( 'So they can show in local results.', 'nice-rank-seo' ), 'admin.php?page=nice-rank-local' );
		foreach ( $next as $card ) {
			echo '<a href="' . esc_url( admin_url( $card[3] ) ) . '" data-wz="done-link"><span class="nrseo-wz-ico">' . wp_kses( NRSEO_UI::icon( $card[0], 18 ), nrseo_allowed_html() ) . '</span><span class="nrseo-wz-next-text"><strong>' . esc_html( $card[1] ) . '</strong><span>' . esc_html( $card[2] ) . '</span></span>' . wp_kses( NRSEO_UI::icon( 'chevron', 16 ), nrseo_allowed_html() ) . '</a>';
		}
		echo '</div><div class="nrseo-wz-foot is-centre"><button type="button" class="nrseo-btn nrseo-btn-primary nrseo-wz-big" data-wz="close">' . esc_html__( 'Go to the dashboard', 'nice-rank-seo' ) . wp_kses( $arrow, nrseo_allowed_html() ) . '</button></div></section>';

		echo '</div></div>';
	}
}
