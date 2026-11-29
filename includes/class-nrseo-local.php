<?php
/**
 * Local SEO: one business location with its address, contact details and opening hours. It is described to
 * search engines as structured data and can be shown on a page with shortcodes or the business details block.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Local {

	const OPTION = 'nrseo_local';

	public static function init() {
		add_filter( 'nrseo_schema_graph', array( __CLASS__, 'schema' ) );
		add_action( 'admin_post_nrseo_save_local', array( __CLASS__, 'save' ) );
		add_action( 'wp_ajax_nrseo_gbp_fetch', array( __CLASS__, 'ajax_profile' ) );
		add_shortcode( 'nice_rank_address', array( __CLASS__, 'address_html' ) );
		add_shortcode( 'nice_rank_hours', array( __CLASS__, 'hours_html' ) );
		add_shortcode( 'nice_rank_map', array( __CLASS__, 'map_html' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ), 11 );
	}

	public static function enabled() {
		return NRSEO_Frontend::on( 'local' );
	}

	/** Business kinds search engines know: schema.org type => label. */
	public static function types() {
		return array(
			'LocalBusiness'               => __( 'Local business (general)', 'nice-rank-seo' ),
			'ProfessionalService'         => __( 'Professional service', 'nice-rank-seo' ),
			'Dentist'                     => __( 'Dentist', 'nice-rank-seo' ),
			'Physician'                   => __( 'Doctor', 'nice-rank-seo' ),
			'MedicalClinic'               => __( 'Medical clinic', 'nice-rank-seo' ),
			'VeterinaryCare'              => __( 'Vet', 'nice-rank-seo' ),
			'LegalService'                => __( 'Law firm', 'nice-rank-seo' ),
			'AccountingService'           => __( 'Accountant', 'nice-rank-seo' ),
			'FinancialService'            => __( 'Financial service', 'nice-rank-seo' ),
			'InsuranceAgency'             => __( 'Insurance agency', 'nice-rank-seo' ),
			'RealEstateAgent'             => __( 'Real estate agent', 'nice-rank-seo' ),
			'HomeAndConstructionBusiness' => __( 'Home and construction', 'nice-rank-seo' ),
			'GeneralContractor'           => __( 'General contractor', 'nice-rank-seo' ),
			'Plumber'                     => __( 'Plumber', 'nice-rank-seo' ),
			'Electrician'                 => __( 'Electrician', 'nice-rank-seo' ),
			'RoofingContractor'           => __( 'Roofer', 'nice-rank-seo' ),
			'HVACBusiness'                => __( 'Heating and cooling', 'nice-rank-seo' ),
			'AutoRepair'                  => __( 'Car repair', 'nice-rank-seo' ),
			'AutoDealer'                  => __( 'Car dealer', 'nice-rank-seo' ),
			'Restaurant'                  => __( 'Restaurant', 'nice-rank-seo' ),
			'CafeOrCoffeeShop'            => __( 'Café', 'nice-rank-seo' ),
			'Bakery'                      => __( 'Bakery', 'nice-rank-seo' ),
			'BarOrPub'                    => __( 'Bar or pub', 'nice-rank-seo' ),
			'Store'                       => __( 'Shop', 'nice-rank-seo' ),
			'HairSalon'                   => __( 'Hair salon', 'nice-rank-seo' ),
			'BeautySalon'                 => __( 'Beauty salon', 'nice-rank-seo' ),
			'DaySpa'                      => __( 'Spa', 'nice-rank-seo' ),
			'HealthClub'                  => __( 'Gym', 'nice-rank-seo' ),
			'LodgingBusiness'             => __( 'Hotel or lodging', 'nice-rank-seo' ),
			'ChildCare'                   => __( 'Child care', 'nice-rank-seo' ),
			'TravelAgency'                => __( 'Travel agency', 'nice-rank-seo' ),
		);
	}

	/** Days in schema.org spelling => label, Monday first. */
	public static function days() {
		return array(
			'Monday'    => __( 'Monday', 'nice-rank-seo' ),
			'Tuesday'   => __( 'Tuesday', 'nice-rank-seo' ),
			'Wednesday' => __( 'Wednesday', 'nice-rank-seo' ),
			'Thursday'  => __( 'Thursday', 'nice-rank-seo' ),
			'Friday'    => __( 'Friday', 'nice-rank-seo' ),
			'Saturday'  => __( 'Saturday', 'nice-rank-seo' ),
			'Sunday'    => __( 'Sunday', 'nice-rank-seo' ),
		);
	}

	public static function options() {
		$o    = get_option( self::OPTION, array() );
		$o    = is_array( $o ) ? $o : array();
		$text = array( 'name', 'type', 'street', 'city', 'region', 'postcode', 'country', 'phone', 'email', 'price', 'lat', 'lng', 'gbp_url' );
		$out  = array();
		foreach ( $text as $key ) {
			$out[ $key ] = isset( $o[ $key ] ) ? (string) $o[ $key ] : '';
		}
		if ( ! isset( self::types()[ $out['type'] ] ) ) {
			$out['type'] = 'LocalBusiness';
		}
		$out['hours'] = array();
		foreach ( array_keys( self::days() ) as $day ) {
			$h                     = isset( $o['hours'][ $day ] ) && is_array( $o['hours'][ $day ] ) ? $o['hours'][ $day ] : array();
			$state                 = isset( $h['state'] ) && in_array( $h['state'], array( 'open', 'closed', 'all' ), true ) ? $h['state'] : ( isset( $o['hours'] ) ? 'closed' : '' );
			$out['hours'][ $day ] = array(
				'state' => $state,
				'open'  => isset( $h['open'] ) && preg_match( '/^\d{2}:\d{2}$/', $h['open'] ) ? $h['open'] : '09:00',
				'close' => isset( $h['close'] ) && preg_match( '/^\d{2}:\d{2}$/', $h['close'] ) ? $h['close'] : '17:00',
			);
		}
		return $out;
	}

	public static function name() {
		$o = self::options();
		if ( '' !== $o['name'] ) {
			return $o['name'];
		}
		$org = NRSEO_Frontend::options()['org_name'];
		return '' !== $org ? $org : NRSEO_Frontend::site_name();
	}

	/** Enough is filled in to describe a place: a street and a town. */
	public static function ready() {
		$o = self::options();
		return '' !== $o['street'] && '' !== $o['city'];
	}

	private static function has_hours( $o ) {
		foreach ( $o['hours'] as $h ) {
			if ( '' !== $h['state'] ) {
				return true;
			}
		}
		return false;
	}

	/** Adds the business to the structured data on every page. */
	public static function schema( $graph ) {
		if ( ! self::enabled() || ! self::ready() ) {
			return $graph;
		}
		$o    = self::options();
		$home = home_url( '/' );
		$node = array(
			'@type'   => $o['type'],
			'@id'     => $home . '#localbusiness',
			'name'    => self::name(),
			'url'     => $home,
			'address' => array_filter(
				array(
					'@type'           => 'PostalAddress',
					'streetAddress'   => $o['street'],
					'addressLocality' => $o['city'],
					'addressRegion'   => $o['region'],
					'postalCode'      => $o['postcode'],
					'addressCountry'  => $o['country'],
				)
			),
		);
		foreach ( array( 'telephone' => 'phone', 'email' => 'email', 'priceRange' => 'price' ) as $prop => $key ) {
			if ( '' !== $o[ $key ] ) {
				$node[ $prop ] = $o[ $key ];
			}
		}
		if ( '' !== $o['lat'] && '' !== $o['lng'] ) {
			$node['geo'] = array(
				'@type'     => 'GeoCoordinates',
				'latitude'  => (float) $o['lat'],
				'longitude' => (float) $o['lng'],
			);
		}
		$logo = NRSEO_Frontend::options()['org_logo'];
		$src  = $logo ? wp_get_attachment_image_url( (int) $logo, 'full' ) : '';
		if ( $src ) {
			$node['image'] = $src;
		}
		if ( '' !== $o['gbp_url'] ) {
			// Tells search engines the Google listing is this same business.
			$node['hasMap'] = $o['gbp_url'];
			$node['sameAs'] = array( $o['gbp_url'] );
		}
		// Days with the same hours are listed together.
		$groups = array();
		foreach ( $o['hours'] as $day => $h ) {
			if ( 'open' === $h['state'] || 'all' === $h['state'] ) {
				$span              = 'all' === $h['state'] ? '00:00-23:59' : $h['open'] . '-' . $h['close'];
				$groups[ $span ][] = $day;
			}
		}
		foreach ( $groups as $span => $days ) {
			list( $opens, $closes )              = explode( '-', $span );
			$node['openingHoursSpecification'][] = array(
				'@type'     => 'OpeningHoursSpecification',
				'dayOfWeek' => $days,
				'opens'     => $opens,
				'closes'    => $closes,
			);
		}
		$graph[] = $node;
		return $graph;
	}

	// ---- On the page ----

	private static function address_lines( $o ) {
		return array_values( array_filter( array( $o['street'], trim( $o['city'] . ( '' !== $o['region'] ? ', ' . $o['region'] : '' ) . ' ' . $o['postcode'] ), $o['country'] ) ) );
	}

	public static function address_html() {
		if ( ! self::ready() ) {
			return '';
		}
		$o    = self::options();
		$html = '<address class="nrseo-business-address"><strong>' . esc_html( self::name() ) . '</strong><br>' . implode( '<br>', array_map( 'esc_html', self::address_lines( $o ) ) );
		if ( '' !== $o['phone'] ) {
			$html .= '<br><a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $o['phone'] ) ) . '">' . esc_html( $o['phone'] ) . '</a>';
		}
		if ( '' !== $o['email'] ) {
			$html .= '<br><a href="mailto:' . esc_attr( antispambot( $o['email'] ) ) . '">' . esc_html( antispambot( $o['email'] ) ) . '</a>';
		}
		return $html . '</address>';
	}

	private static function clock( $time ) {
		return date_i18n( get_option( 'time_format' ), strtotime( '2000-01-01 ' . $time ) );
	}

	public static function hours_html() {
		$o = self::options();
		if ( ! self::has_hours( $o ) ) {
			return '';
		}
		$html = '<table class="nrseo-business-hours"><tbody>';
		$days = self::days();
		foreach ( $o['hours'] as $day => $h ) {
			$text = 'all' === $h['state'] ? __( 'Open 24 hours', 'nice-rank-seo' ) : ( 'open' === $h['state'] ? self::clock( $h['open'] ) . ' – ' . self::clock( $h['close'] ) : __( 'Closed', 'nice-rank-seo' ) );
			$html .= '<tr><th scope="row" style="text-align:left;padding-right:1.5em;font-weight:inherit">' . esc_html( $days[ $day ] ) . '</th><td>' . esc_html( $text ) . '</td></tr>';
		}
		return $html . '</tbody></table>';
	}

	public static function map_html( $atts = array() ) {
		if ( ! self::ready() ) {
			return '';
		}
		$o      = self::options();
		$atts   = shortcode_atts( array( 'height' => 320 ), (array) $atts, 'nice_rank_map' );
		$height = max( 160, min( 800, (int) $atts['height'] ) );
		$place  = '' !== $o['lat'] && '' !== $o['lng'] ? $o['lat'] . ',' . $o['lng'] : self::name() . ', ' . implode( ', ', self::address_lines( $o ) );
		/* translators: %s: business name */
		return '<iframe class="nrseo-business-map" title="' . esc_attr( sprintf( __( 'Map showing %s', 'nice-rank-seo' ), self::name() ) ) . '" src="' . esc_url( 'https://www.google.com/maps?q=' . rawurlencode( $place ) . '&output=embed' ) . '" width="100%" height="' . (int) $height . '" style="border:0;max-width:100%" loading="lazy" referrerpolicy="no-referrer-when-downgrade" allowfullscreen></iframe>';
	}

	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		register_block_type(
			'nice-rank/business',
			array(
				'api_version'     => 2,
				'title'           => 'Nice Rank business details',
				'category'        => 'widgets',
				'icon'            => 'location',
				'editor_script'   => 'nrseo-block',
				'attributes'      => array(
					'show' => array(
						'type'    => 'string',
						'default' => 'all',
					),
				),
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	public static function render_block( $atts ) {
		$show  = isset( $atts['show'] ) ? (string) $atts['show'] : 'all';
		$parts = array(
			'address' => self::address_html(),
			'hours'   => self::hours_html(),
			'map'     => self::map_html(),
		);
		$html  = 'all' === $show ? implode( '', $parts ) : ( $parts[ $show ] ?? '' );
		return '' !== $html ? '<div class="nrseo-business">' . $html . '</div>' : '';
	}

	// ---- Filling the form from Google Business Profile ----

	/** Why Nice Rank could not hand over business details, in plain words. */
	private static function profile_reason( $reason ) {
		$map = array(
			'google_not_connected' => __( 'Google Business Profile is not connected in Nice Rank. Connect it there in Settings › Connections, then try again.', 'nice-rank-seo' ),
			'no_location'          => __( 'Nice Rank has no Google Business Profile location for this client yet.', 'nice-rank-seo' ),
			'local_not_included'   => __( 'Local SEO is not part of this Nice Rank plan.', 'nice-rank-seo' ),
		);
		return $map[ $reason ] ?? __( 'Nice Rank had no business details to send.', 'nice-rank-seo' );
	}

	/**
	 * Asks Nice Rank for the business details it holds from Google Business Profile and returns them, cleaned,
	 * for the form to show. Nothing is saved here: the person checks the form and presses Save.
	 */
	public static function ajax_profile() {
		check_ajax_referer( 'nrseo_admin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You don’t have permission to do that.', 'nice-rank-seo' ) ), 403 );
		}
		if ( ! NRSEO_Connect::is_connected() ) {
			wp_send_json_error( array( 'message' => __( 'Connect this site to Nice Rank first. Nice Rank reads your Google Business Profile for you.', 'nice-rank-seo' ) ) );
		}
		$reply = NRSEO_Api::request( 'GET', '/api/public/wp/business' );
		if ( is_wp_error( $reply ) ) {
			$data = (array) $reply->get_error_data();
			// An app that does not have this address yet answers "not found".
			wp_send_json_error( array( 'message' => 404 === (int) ( $data['status'] ?? 0 ) ? __( 'Nice Rank can’t send business details to this site yet.', 'nice-rank-seo' ) : $reply->get_error_message() ) );
		}
		$b = isset( $reply['business'] ) && is_array( $reply['business'] ) ? $reply['business'] : null;
		if ( ! $b ) {
			wp_send_json_error( array( 'message' => self::profile_reason( sanitize_key( (string) ( $reply['reason'] ?? '' ) ) ) ) );
		}
		$text  = static function ( $key, $max ) use ( $b ) {
			return substr( sanitize_text_field( (string) ( $b[ $key ] ?? '' ) ), 0, $max );
		};
		$coord = static function ( $value, $limit ) {
			return is_numeric( $value ) && abs( (float) $value ) <= $limit ? (string) round( (float) $value, 6 ) : '';
		};
		$type    = $text( 'schema_type', 60 );
		$country = strtoupper( preg_replace( '/[^A-Za-z]/', '', $text( 'country', 10 ) ) );
		$email   = sanitize_email( (string) ( $b['email'] ?? '' ) );
		$out     = array(
			'name'     => $text( 'name', 200 ),
			'type'     => isset( self::types()[ $type ] ) ? $type : '',
			'phone'    => $text( 'phone', 40 ),
			'email'    => is_email( $email ) ? $email : '',
			'street'   => $text( 'street', 200 ),
			'city'     => $text( 'city', 100 ),
			'region'   => $text( 'region', 100 ),
			'postcode' => $text( 'postcode', 20 ),
			'country'  => 2 === strlen( $country ) ? $country : '',
			'lat'      => $coord( $b['lat'] ?? '', 90 ),
			'lng'      => $coord( $b['lng'] ?? '', 180 ),
			'gbp_url'  => self::profile_url( (string) ( $b['maps_url'] ?? '' ) ),
			'hours'    => array(),
		);
		foreach ( array_keys( self::days() ) as $day ) {
			$h = isset( $b['hours'][ $day ] ) && is_array( $b['hours'][ $day ] ) ? $b['hours'][ $day ] : null;
			if ( ! $h ) {
				continue;
			}
			$state = isset( $h['state'] ) && in_array( $h['state'], array( 'open', 'closed', 'all' ), true ) ? $h['state'] : 'closed';
			$out['hours'][ $day ] = array(
				'state' => $state,
				'open'  => isset( $h['open'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $h['open'] ) ? $h['open'] : '09:00',
				'close' => isset( $h['close'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $h['close'] ) ? $h['close'] : '17:00',
			);
		}
		wp_send_json_success( $out );
	}

	/** A link to the business on Google: an https address on a Google host, or ''. */
	private static function profile_url( $raw ) {
		$url  = esc_url_raw( trim( $raw ), array( 'https' ) );
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		foreach ( array( 'google.com', 'goo.gl', 'g.page', 'g.co' ) as $domain ) {
			if ( $host === $domain || substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) {
				return substr( $url, 0, 500 );
			}
		}
		return '';
	}

	// ---- The screen ----

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You don’t have permission to do that.', 'nice-rank-seo' ) );
		}
		check_admin_referer( 'nrseo_save_local' );
		$post = static function ( $key ) {
			return isset( $_POST[ $key ] ) ? trim( sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		};
		$coord = static function ( $value, $limit ) {
			return is_numeric( $value ) && abs( (float) $value ) <= $limit ? (string) round( (float) $value, 6 ) : '';
		};
		$type    = $post( 'type' );
		$country = strtoupper( preg_replace( '/[^A-Za-z]/', '', $post( 'country' ) ) );
		$email   = sanitize_email( $post( 'email' ) );
		$o       = array(
			'name'     => substr( $post( 'name' ), 0, 200 ),
			'type'     => isset( self::types()[ $type ] ) ? $type : 'LocalBusiness',
			'street'   => substr( $post( 'street' ), 0, 200 ),
			'city'     => substr( $post( 'city' ), 0, 100 ),
			'region'   => substr( $post( 'region' ), 0, 100 ),
			'postcode' => substr( $post( 'postcode' ), 0, 20 ),
			'country'  => 2 === strlen( $country ) ? $country : '',
			'phone'    => substr( $post( 'phone' ), 0, 40 ),
			'email'    => is_email( $email ) ? $email : '',
			'price'    => substr( $post( 'price' ), 0, 20 ),
			'lat'      => $coord( $post( 'lat' ), 90 ),
			'lng'      => $coord( $post( 'lng' ), 180 ),
			'gbp_url'  => self::profile_url( isset( $_POST['gbp_url'] ) ? sanitize_text_field( wp_unslash( $_POST['gbp_url'] ) ) : '' ),
			'hours'    => array(),
		);
		// Both halves of a map position or neither.
		if ( '' === $o['lat'] || '' === $o['lng'] ) {
			$o['lat'] = '';
			$o['lng'] = '';
		}
		$hours = isset( $_POST['hours'] ) ? (array) wp_unslash( $_POST['hours'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- each value is checked against a fixed pattern.
		foreach ( array_keys( self::days() ) as $day ) {
			$h     = isset( $hours[ $day ] ) && is_array( $hours[ $day ] ) ? $hours[ $day ] : array();
			$state = isset( $h['state'] ) && in_array( $h['state'], array( 'open', 'closed', 'all' ), true ) ? $h['state'] : 'closed';
			$open  = isset( $h['open'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $h['open'] ) ? $h['open'] : '09:00';
			$close = isset( $h['close'] ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $h['close'] ) ? $h['close'] : '17:00';
			$o['hours'][ $day ] = array(
				'state' => $state,
				'open'  => $open,
				'close' => $close,
			);
		}
		update_option( self::OPTION, $o, false );
		set_transient( 'nrseo_notice_' . get_current_user_id(), array( 'success', __( 'Business details saved.', 'nice-rank-seo' ) ), 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=nice-rank-local' ) );
		exit;
	}

	public static function page() {
		$o = self::options();
		NRSEO_UI::open( 'nice-rank-local' );
		if ( ! self::enabled() ) {
			NRSEO_UI::banner( 'warn', __( 'Local SEO is switched off, so search engines are not given these details.', 'nice-rank-seo' ), admin_url( 'admin.php?page=nice-rank-settings' ), __( 'Switch it on in Settings', 'nice-rank-seo' ) );
		} elseif ( ! NRSEO_Frontend::active() || ! NRSEO_Frontend::on( 'schema' ) ) {
			NRSEO_UI::banner( 'warn', __( 'Structured data from Nice Rank SEO is not running on this site, so search engines are not given these details. The shortcodes and the block still work.', 'nice-rank-seo' ) );
		}
		echo '<section class="nrseo-card">';
		NRSEO_UI::head( __( 'Local SEO', 'nice-rank-seo' ), __( 'Your business address, contact details and opening hours, in the form Google reads for local results and its business panel.', 'nice-rank-seo' ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="nrseo_save_local">';
		wp_nonce_field( 'nrseo_save_local' );
		echo '<div class="nrseo-card-pad">';

		NRSEO_Admin::set_row_open( __( 'Google Business Profile', 'nice-rank-seo' ), __( 'Link your listing on Google, and fill this form from it so the two say the same thing.', 'nice-rank-seo' ) );
		NRSEO_Admin::field( 'gbp_url', __( 'Link to your Google Business Profile', 'nice-rank-seo' ), $o['gbp_url'], __( 'In Google Maps, open your business and press Share to copy the link. Search engines are told this is the same business.', 'nice-rank-seo' ), 'https://www.google.com/maps/place/…', 'url' );
		$connected = NRSEO_Connect::is_connected();
		echo wp_kses( '<p class="nrseo-fill"><button type="button" class="nrseo-btn" id="nrseo-gbp-fill"' . ( $connected ? '' : ' disabled' ) . '>' . NRSEO_UI::icon( 'refresh', 16 ) . esc_html__( 'Scan and fill from Google', 'nice-rank-seo' ) . '</button> <span class="nrseo-muted" id="nrseo-gbp-status" role="status"></span></p>', nrseo_allowed_html() );
		echo '<p class="nrseo-help">' . esc_html( $connected ? __( 'Nice Rank reads your Google Business Profile and fills the fields below. Nothing is saved until you press Save changes.', 'nice-rank-seo' ) : __( 'Filling from Google needs this site connected to Nice Rank, which reads your Google Business Profile for you. Without it, enter the details below by hand.', 'nice-rank-seo' ) ) . '</p>';
		echo '</div></div>';

		NRSEO_Admin::set_row_open( __( 'Business', 'nice-rank-seo' ), __( 'Who you are and how to reach you.', 'nice-rank-seo' ) );
		NRSEO_Admin::field( 'name', __( 'Business name', 'nice-rank-seo' ), $o['name'], '', self::name() );
		echo '<div class="nrseo-field"><label for="nrseo-l-type">' . esc_html__( 'Kind of business', 'nice-rank-seo' ) . '</label><select class="nrseo-input" id="nrseo-l-type" name="type">';
		foreach ( self::types() as $type => $label ) {
			echo '<option value="' . esc_attr( $type ) . '"' . selected( $o['type'], $type, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></div><div class="nrseo-pair">';
		NRSEO_Admin::field( 'phone', __( 'Phone', 'nice-rank-seo' ), $o['phone'], '', '', 'tel' );
		NRSEO_Admin::field( 'email', __( 'Email', 'nice-rank-seo' ), $o['email'], '', '', 'email' );
		echo '</div>';
		NRSEO_Admin::field( 'price', __( 'Price range', 'nice-rank-seo' ), $o['price'], __( 'Optional. For example <code>$$</code> or <code>$50–$200</code>.', 'nice-rank-seo' ) );
		echo '</div></div>';

		NRSEO_Admin::set_row_open( __( 'Address', 'nice-rank-seo' ), __( 'Where customers find you. A street and a town are needed before search engines are told anything.', 'nice-rank-seo' ) );
		NRSEO_Admin::field( 'street', __( 'Street address', 'nice-rank-seo' ), $o['street'] );
		echo '<div class="nrseo-pair">';
		NRSEO_Admin::field( 'city', __( 'Town or city', 'nice-rank-seo' ), $o['city'] );
		NRSEO_Admin::field( 'region', __( 'State or region', 'nice-rank-seo' ), $o['region'] );
		echo '</div><div class="nrseo-pair">';
		NRSEO_Admin::field( 'postcode', __( 'Postcode', 'nice-rank-seo' ), $o['postcode'] );
		NRSEO_Admin::field( 'country', __( 'Country', 'nice-rank-seo' ), $o['country'], __( 'Two letters, such as <code>US</code>, <code>AU</code> or <code>PH</code>.', 'nice-rank-seo' ) );
		echo '</div><div class="nrseo-pair">';
		NRSEO_Admin::field( 'lat', __( 'Latitude', 'nice-rank-seo' ), $o['lat'], __( 'Optional. Pins the exact spot on the map.', 'nice-rank-seo' ), '14.5995' );
		NRSEO_Admin::field( 'lng', __( 'Longitude', 'nice-rank-seo' ), $o['lng'], '', '120.9842' );
		echo '</div></div></div>';

		NRSEO_Admin::set_row_open( __( 'Opening hours', 'nice-rank-seo' ), __( 'When you are open. Times use the 24-hour clock here and are shown to visitors in your site’s time format.', 'nice-rank-seo' ) );
		echo '<div class="nrseo-hours">';
		foreach ( self::days() as $day => $label ) {
			$h     = $o['hours'][ $day ];
			$state = '' === $h['state'] ? 'closed' : $h['state'];
			$name  = 'hours[' . $day . ']';
			echo '<div class="nrseo-hours-row" data-state="' . esc_attr( $state ) . '"><span class="nrseo-hours-day" id="nrseo-h-' . esc_attr( $day ) . '">' . esc_html( $label ) . '</span><select class="nrseo-input nrseo-hours-state" name="' . esc_attr( $name ) . '[state]" aria-labelledby="nrseo-h-' . esc_attr( $day ) . '"><option value="open"' . selected( $state, 'open', false ) . '>' . esc_html__( 'Open', 'nice-rank-seo' ) . '</option><option value="closed"' . selected( $state, 'closed', false ) . '>' . esc_html__( 'Closed', 'nice-rank-seo' ) . '</option><option value="all"' . selected( $state, 'all', false ) . '>' . esc_html__( 'Open 24 hours', 'nice-rank-seo' ) . '</option></select><span class="nrseo-hours-times"><input class="nrseo-input" type="time" name="' . esc_attr( $name ) . '[open]" value="' . esc_attr( $h['open'] ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: day */ __( '%s opens at', 'nice-rank-seo' ), $label ) ) . '"><span aria-hidden="true">–</span><input class="nrseo-input" type="time" name="' . esc_attr( $name ) . '[close]" value="' . esc_attr( $h['close'] ) . '" aria-label="' . esc_attr( sprintf( /* translators: %s: day */ __( '%s closes at', 'nice-rank-seo' ), $label ) ) . '"></span></div>';
		}
		echo '</div></div></div>';

		NRSEO_Admin::set_row_open( __( 'Show it on your site', 'nice-rank-seo' ), __( 'Add the “Nice Rank business details” block to a page, or paste one of these shortcodes.', 'nice-rank-seo' ) );
		echo '<ul class="nrseo-codes"><li><code>[nice_rank_address]</code> ' . esc_html__( 'Name, address, phone and email', 'nice-rank-seo' ) . '</li><li><code>[nice_rank_hours]</code> ' . esc_html__( 'Opening hours', 'nice-rank-seo' ) . '</li><li><code>[nice_rank_map]</code> ' . esc_html__( 'A Google map of the address. It loads from Google when a visitor opens the page.', 'nice-rank-seo' ) . '</li></ul></div></div>';

		echo '</div><footer class="nrseo-card-foot"><button type="submit" class="nrseo-btn nrseo-btn-primary">' . esc_html__( 'Save changes', 'nice-rank-seo' ) . '</button></footer></form></section>';
		NRSEO_UI::close();
	}
}
