<?php
/**
 * Captures leads from form plugins and from the built-in [nice_rank_form] form.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NRSEO_Capture {

	public static function init() {
		$on = nrseo_settings()['capture'];
		if ( ! empty( $on['cf7'] ) ) {
			add_action( 'wpcf7_submit', array( __CLASS__, 'on_cf7' ), 10, 2 );
		}
		if ( ! empty( $on['wpforms'] ) ) {
			add_action( 'wpforms_process_complete', array( __CLASS__, 'on_wpforms' ), 10, 4 );
		}
		if ( ! empty( $on['gravity'] ) ) {
			add_action( 'gform_after_submission', array( __CLASS__, 'on_gravity' ), 10, 2 );
		}
		if ( ! empty( $on['elementor'] ) ) {
			add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'on_elementor' ), 10, 2 );
		}
		if ( ! empty( $on['fluent'] ) ) {
			add_action( 'fluentform/submission_inserted', array( __CLASS__, 'on_fluent' ), 10, 3 );
		}
		if ( ! empty( $on['woocommerce'] ) ) {
			add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_woo_order' ), 10, 1 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_woo_order' ), 10, 1 );
		}
		add_shortcode( 'nice_rank_form', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_post_nopriv_nrseo_form', array( __CLASS__, 'handle_own_form' ) );
		add_action( 'admin_post_nrseo_form', array( __CLASS__, 'handle_own_form' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_attribution' ) );
	}

	// ---- Shared helpers ----

	public static function enqueue_attribution() {
		if ( ! empty( nrseo_settings()['attribution'] ) ) {
			wp_enqueue_script( 'nrseo-attribution', NRSEO_URL . 'assets/attribution.js', array(), NRSEO_VERSION, true );
		}
	}

	/** First page visited, where the visitor came from and UTM tags, from the nrseo_attr cookie. */
	private static function attribution() {
		$out = array(
			'landing_url' => '',
			'referrer'    => '',
			'utm'         => array(),
		);
		if ( empty( $_COOKIE['nrseo_attr'] ) ) {
			return $out;
		}
		$raw = json_decode( rawurldecode( wp_unslash( $_COOKIE['nrseo_attr'] ) ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( ! is_array( $raw ) ) {
			return $out;
		}
		$out['landing_url'] = isset( $raw['l'] ) ? esc_url_raw( (string) $raw['l'] ) : '';
		$out['referrer']    = isset( $raw['r'] ) ? esc_url_raw( (string) $raw['r'] ) : '';
		if ( isset( $raw['u'] ) && is_array( $raw['u'] ) ) {
			foreach ( $raw['u'] as $k => $v ) {
				if ( preg_match( '/^utm_[a-z_]{1,30}$/', (string) $k ) ) {
					$out['utm'][ $k ] = sanitize_text_field( (string) $v );
				}
			}
		}
		return $out;
	}

	/** The page the form was on. Form plugins submit by AJAX, so the referer is the page. */
	private static function page_url() {
		$ref = wp_get_raw_referer();
		if ( $ref ) {
			return esc_url_raw( $ref );
		}
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		return $uri ? home_url( $uri ) : '';
	}

	private static function flat( $value ) {
		if ( is_array( $value ) ) {
			$parts = array();
			array_walk_recursive(
				$value,
				function ( $v ) use ( &$parts ) {
					if ( is_scalar( $v ) && '' !== trim( (string) $v ) ) {
						$parts[] = trim( (string) $v );
					}
				}
			);
			return implode( ', ', $parts );
		}
		return is_scalar( $value ) ? trim( (string) $value ) : '';
	}

	/**
	 * Works out which fields are the name, email, phone, message and marketing opt-in.
	 *
	 * @param array $items List of [ key, label, type, value ]. For an opt-in box, 'label' is the wording shown.
	 */
	public static function map_fields( array $items ) {
		$out   = array(
			'name'         => '',
			'email'        => '',
			'phone'        => '',
			'message'      => '',
			'email_opt_in' => false,
			'consent_text' => '',
			'fields'       => array(),
		);
		$first = '';
		$last  = '';
		$skip  = array( 'password', 'hidden', 'captcha', 'recaptcha', 'hcaptcha', 'turnstile', 'file', 'fileupload', 'file-upload', 'upload', 'submit', 'html', 'section', 'page', 'divider', 'honeypot', 'creditcard', 'credit-card', 'payment' );
		foreach ( $items as $it ) {
			$key   = strtolower( (string) ( $it['key'] ?? '' ) );
			$label = trim( wp_strip_all_tags( (string) ( $it['label'] ?? '' ) ) );
			$type  = strtolower( (string) ( $it['type'] ?? '' ) );
			$value = self::flat( $it['value'] ?? '' );
			if ( in_array( $type, $skip, true ) || 0 === strpos( $key, '_' ) || false !== strpos( $key, 'recaptcha' ) || false !== strpos( $key, 'nonce' ) ) {
				continue;
			}
			$hay = $key . ' ' . strtolower( $label );
			if ( in_array( $type, array( 'checkbox', 'acceptance', 'consent', 'gdpr-checkbox', 'gdpr', 'terms' ), true ) && preg_match( '/opt.?in|subscri|newsletter|marketing|updates|offers|promotion/', $hay ) ) {
				if ( '' !== $value && ! in_array( strtolower( $value ), array( '0', 'no', 'off', 'false' ), true ) ) {
					$out['email_opt_in'] = true;
					$out['consent_text'] = $label;
				}
				continue;
			}
			if ( '' === $value ) {
				continue;
			}
			if ( '' === $out['email'] && ( 'email' === $type || is_email( $value ) ) ) {
				$out['email'] = $value;
			} elseif ( '' === $out['phone'] && ( in_array( $type, array( 'tel', 'phone' ), true ) || preg_match( '/phone|\btel\b|mobile|\bcell/', $hay ) ) && strlen( preg_replace( '/\D/', '', $value ) ) >= 7 ) {
				$out['phone'] = $value;
			} elseif ( preg_match( '/first|fname|given/', $hay ) && '' === $first ) {
				$first = $value;
			} elseif ( preg_match( '/last|lname|surname|family/', $hay ) && '' === $last ) {
				$last = $value;
			} elseif ( '' === $out['name'] && ( 'name' === $type || preg_match( '/\bname\b|your.?name|full.?name/', $hay ) ) && ! preg_match( '/company|business|user/', $hay ) ) {
				$out['name'] = $value;
			} elseif ( '' === $out['message'] && ( 'textarea' === $type || preg_match( '/message|comment|question|details|enquiry|inquiry/', $hay ) ) ) {
				$out['message'] = $value;
			}
			$out['fields'][ '' !== $label ? $label : $key ] = $value;
		}
		if ( '' === $out['name'] ) {
			$out['name'] = trim( $first . ' ' . $last );
		}
		return $out;
	}

	private static function humanize( $key ) {
		return ucfirst( trim( str_replace( array( '-', '_' ), ' ', (string) $key ) ) );
	}

	private static function save( $source, $form_id, $form_name, array $items ) {
		$lead = array_merge(
			self::map_fields( $items ),
			self::attribution(),
			array(
				'source'    => $source,
				'form_id'   => $form_id,
				'form_name' => $form_name,
				'page_url'  => self::page_url(),
			)
		);
		/** Return false to skip saving a lead. */
		$lead = apply_filters( 'nrseo_lead_before_save', $lead, $source, $items );
		return is_array( $lead ) ? NRSEO_Leads::add( $lead ) : false;
	}

	// ---- Form plugins. Every handler is wrapped so a fault here can never break a visitor's submission. ----

	public static function on_cf7( $form, $result ) {
		try {
			if ( ! is_array( $result ) || ! in_array( $result['status'] ?? '', array( 'mail_sent', 'mail_failed' ), true ) || ! class_exists( 'WPCF7_Submission' ) ) {
				return;
			}
			$submission = WPCF7_Submission::get_instance();
			if ( ! $submission ) {
				return;
			}
			$posted = (array) $submission->get_posted_data();
			$items  = array();
			foreach ( (array) $form->scan_form_tags() as $tag ) {
				if ( empty( $tag->name ) ) {
					continue;
				}
				$is_box  = in_array( $tag->basetype, array( 'acceptance', 'checkbox' ), true );
				$wording = $is_box ? trim( wp_strip_all_tags( (string) $tag->content ) ) : '';
				if ( $is_box && '' === $wording && ! empty( $tag->labels ) ) {
					$wording = implode( ', ', (array) $tag->labels );
				}
				$items[] = array(
					'key'   => $tag->name,
					'label' => '' !== $wording ? $wording : self::humanize( $tag->name ),
					'type'  => $tag->basetype,
					'value' => $posted[ $tag->name ] ?? '',
				);
			}
			self::save( 'cf7', (string) $form->id(), (string) $form->title(), $items );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public static function on_wpforms( $fields, $entry, $form_data, $entry_id ) {
		try {
			$items = array();
			foreach ( (array) $fields as $f ) {
				$items[] = array(
					'key'   => 'field_' . ( $f['id'] ?? '' ),
					'label' => $f['name'] ?? '',
					'type'  => $f['type'] ?? '',
					'value' => $f['value'] ?? '',
				);
			}
			self::save( 'wpforms', (string) ( $form_data['id'] ?? '' ), (string) ( $form_data['settings']['form_title'] ?? '' ), $items );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public static function on_gravity( $entry, $form ) {
		try {
			if ( 'spam' === ( $entry['status'] ?? '' ) ) {
				return;
			}
			$items = array();
			foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
				$is_consent = 'consent' === $field->type;
				$items[]    = array(
					'key'   => 'field_' . $field->id,
					'label' => $is_consent && ! empty( $field->checkboxLabel ) ? $field->checkboxLabel : $field->label, // phpcs:ignore WordPress.NamingConventions.ValidVariableName
					'type'  => $field->type,
					'value' => $is_consent ? ( $entry[ $field->id . '.1' ] ?? '' ) : $field->get_value_export( $entry, $field->id, true ),
				);
			}
			self::save( 'gravity', (string) ( $form['id'] ?? '' ), (string) ( $form['title'] ?? '' ), $items );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public static function on_elementor( $record, $handler ) {
		try {
			$items = array();
			foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
				$items[] = array(
					'key'   => (string) $id,
					'label' => $f['title'] ?? '',
					'type'  => $f['type'] ?? '',
					'value' => $f['value'] ?? '',
				);
			}
			self::save( 'elementor', (string) $record->get_form_settings( 'form_id' ), (string) $record->get_form_settings( 'form_name' ), $items );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public static function on_fluent( $entry_id, $form_data, $form ) {
		try {
			$items = array();
			foreach ( (array) $form_data as $key => $value ) {
				if ( is_array( $value ) && array_keys( $value ) !== range( 0, count( $value ) - 1 ) ) {
					// A grouped field such as names: first_name, last_name.
					foreach ( $value as $sub => $v ) {
						$items[] = array(
							'key'   => (string) $sub,
							'label' => self::humanize( $sub ),
							'type'  => '',
							'value' => $v,
						);
					}
					continue;
				}
				$is_box  = (bool) preg_match( '/gdpr|terms|consent|checkbox|subscri|newsletter/', (string) $key );
				$items[] = array(
					'key'   => (string) $key,
					'label' => self::humanize( $key ),
					'type'  => $is_box ? 'checkbox' : '',
					'value' => $value,
				);
			}
			self::save( 'fluent', (string) ( is_object( $form ) ? $form->id : '' ), (string) ( is_object( $form ) ? $form->title : '' ), $items );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public static function on_woo_order( $order ) {
		try {
			$order = is_object( $order ) ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order ) : null );
			if ( ! $order || $order->get_meta( '_nrseo_captured' ) ) {
				return;
			}
			$order->update_meta_data( '_nrseo_captured', 1 );
			$order->save_meta_data();
			$lead = array_merge(
				self::attribution(),
				array(
					'source'    => 'woocommerce',
					'form_id'   => 'checkout',
					'form_name' => __( 'Checkout', 'nice-rank-seo' ),
					'name'      => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
					'email'     => $order->get_billing_email(),
					'phone'     => $order->get_billing_phone(),
					'fields'    => array( __( 'Order', 'nice-rank-seo' ) => '#' . $order->get_order_number() ),
					'page_url'  => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : '',
				)
			);
			NRSEO_Leads::add( $lead );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	// ---- Built-in form: [nice_rank_form title="" button="Send" consent="Send me news and offers by email"] ----

	private static function sign_time( $ts ) {
		return $ts . '.' . substr( wp_hash( 'nrseo_form|' . $ts ), 0, 20 );
	}

	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'title'   => '',
				'button'  => __( 'Send', 'nice-rank-seo' ),
				'consent' => '',
				'thanks'  => __( 'Thanks, we got it. We’ll be in touch soon.', 'nice-rank-seo' ),
				'name'    => __( 'Contact form', 'nice-rank-seo' ),
			),
			(array) $atts,
			'nice_rank_form'
		);
		wp_enqueue_style( 'nrseo-form', NRSEO_URL . 'assets/form.css', array(), NRSEO_VERSION );
		$sent  = isset( $_GET['nrseo_sent'] ) ? sanitize_key( wp_unslash( $_GET['nrseo_sent'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$html  = '<div class="nrseo-form-wrap" id="nrseo-form">';
		$html .= '' !== $atts['title'] ? '<h3 class="nrseo-form-title">' . esc_html( $atts['title'] ) . '</h3>' : '';
		if ( '1' === $sent ) {
			return $html . '<p class="nrseo-form-thanks" role="status">' . esc_html( $atts['thanks'] ) . '</p></div>';
		}
		if ( 'error' === $sent ) {
			$html .= '<p class="nrseo-form-error" role="alert">' . esc_html__( 'Add an email address or a phone number so we can reply.', 'nice-rank-seo' ) . '</p>';
		} elseif ( 'wait' === $sent ) {
			$html .= '<p class="nrseo-form-error" role="alert">' . esc_html__( 'That didn’t go through. Wait a moment and try again.', 'nice-rank-seo' ) . '</p>';
		}
		$html .= '<form class="nrseo-form" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		$html .= '<input type="hidden" name="action" value="nrseo_form">';
		$html .= '<input type="hidden" name="nrseo_ts" value="' . esc_attr( self::sign_time( time() ) ) . '">';
		$html .= '<input type="hidden" name="nrseo_form_name" value="' . esc_attr( $atts['name'] ) . '">';
		$html .= '<input type="hidden" name="nrseo_consent_text" value="' . esc_attr( $atts['consent'] ) . '">';
		$html .= '<p class="nrseo-hp" aria-hidden="true"><label>' . esc_html__( 'Leave this empty', 'nice-rank-seo' ) . '<input type="text" name="nrseo_website" tabindex="-1" autocomplete="off"></label></p>';
		$html .= '<p><label>' . esc_html__( 'Name', 'nice-rank-seo' ) . '<input type="text" name="nrseo_name" autocomplete="name" maxlength="200"></label></p>';
		$html .= '<p><label>' . esc_html__( 'Email', 'nice-rank-seo' ) . '<input type="email" name="nrseo_email" autocomplete="email" maxlength="190"></label></p>';
		$html .= '<p><label>' . esc_html__( 'Phone', 'nice-rank-seo' ) . '<input type="tel" name="nrseo_phone" autocomplete="tel" maxlength="40"></label></p>';
		$html .= '<p><label>' . esc_html__( 'Message', 'nice-rank-seo' ) . '<textarea name="nrseo_message" rows="4" maxlength="5000"></textarea></label></p>';
		if ( '' !== $atts['consent'] ) {
			$html .= '<p class="nrseo-form-consent"><label><input type="checkbox" name="nrseo_opt_in" value="1"> ' . esc_html( $atts['consent'] ) . '</label></p>';
		}
		$html .= '<p><button type="submit">' . esc_html( $atts['button'] ) . '</button></p></form></div>';
		return $html;
	}

	public static function handle_own_form() {
		$back = wp_get_referer();
		$back = $back ? remove_query_arg( 'nrseo_sent', $back ) : home_url( '/' );
		$done = function ( $state ) use ( $back ) {
			wp_safe_redirect( add_query_arg( 'nrseo_sent', $state, $back ) . '#nrseo-form' );
			exit;
		};
		// Bots: the hidden field is filled, or the form came back faster than a person types, or the time stamp is not ours.
		// phpcs:disable WordPress.Security.NonceVerification -- public form; protected by the signed time stamp, honeypot and rate limit.
		$ts_raw = isset( $_POST['nrseo_ts'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_ts'] ) ) : '';
		$ts     = (int) $ts_raw;
		if ( ! empty( $_POST['nrseo_website'] ) || ! hash_equals( self::sign_time( $ts ), $ts_raw ) || time() - $ts < 2 || time() - $ts > 7 * DAY_IN_SECONDS ) {
			$done( '1' ); // Look successful to a bot; save nothing.
		}
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$key = 'nrseo_rl_' . substr( wp_hash( 'nrseo_ip|' . $ip ), 0, 24 );
		$n   = (int) get_transient( $key );
		if ( $n >= 5 ) {
			$done( 'wait' );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		$consent = isset( $_POST['nrseo_consent_text'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_consent_text'] ) ) : '';
		$opt_in  = ! empty( $_POST['nrseo_opt_in'] ) && '' !== $consent;
		$message = isset( $_POST['nrseo_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['nrseo_message'] ) ) : '';
		$lead    = array_merge(
			self::attribution(),
			array(
				'source'       => 'nice_rank',
				'form_id'      => 'shortcode',
				'form_name'    => isset( $_POST['nrseo_form_name'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_form_name'] ) ) : '',
				'name'         => isset( $_POST['nrseo_name'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_name'] ) ) : '',
				'email'        => isset( $_POST['nrseo_email'] ) ? sanitize_email( wp_unslash( $_POST['nrseo_email'] ) ) : '',
				'phone'        => isset( $_POST['nrseo_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['nrseo_phone'] ) ) : '',
				'message'      => $message,
				'fields'       => '' !== $message ? array( __( 'Message', 'nice-rank-seo' ) => $message ) : array(),
				'page_url'     => $back,
				'email_opt_in' => $opt_in,
				'consent_text' => $opt_in ? $consent : '',
			)
		);
		// phpcs:enable
		$done( NRSEO_Leads::add( $lead ) ? '1' : 'error' );
	}

	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script( 'nrseo-block', NRSEO_URL . 'assets/block.js', array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render' ), NRSEO_VERSION, true );
		register_block_type(
			'nice-rank/form',
			array(
				'api_version'     => 2,
				'title'           => 'Nice Rank form',
				'category'        => 'widgets',
				'icon'            => 'feedback',
				'editor_script'   => 'nrseo-block',
				'attributes'      => array(
					'title'   => array(
						'type'    => 'string',
						'default' => '',
					),
					'button'  => array(
						'type'    => 'string',
						'default' => '',
					),
					'consent' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
				'render_callback' => function ( $attrs ) {
					return self::shortcode( array_filter( (array) $attrs, 'strlen' ) );
				},
			)
		);
	}
}
