<?php
/**
 * Settings and counters.
 *
 * @package Tedasuke_Form_Spam_Guard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, validates and stores the plugin options.
 */
class SPFMWF_Settings {

	const OPTION = 'spfmwf_settings';
	const STATS  = 'spfmwf_stats';

	const PROVIDERS = array( 'builtin', 'recaptcha', 'turnstile' );

	/**
	 * Default values. A fresh install protects forms with the built-in check,
	 * which needs no keys, so the plugin is useful the moment it is activated.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'provider'             => 'builtin',
			'recaptcha_site_key'   => '',
			'recaptcha_secret_key' => '',
			'recaptcha_threshold'  => 0.5,
			'turnstile_site_key'   => '',
			'turnstile_secret_key' => '',
			'min_seconds'          => 3,
			'on_api_error'         => 'allow',
			'message'              => '',
		);
	}

	/**
	 * Returns every setting, with defaults filled in.
	 *
	 * @return array
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		return array_merge( self::defaults(), array_intersect_key( $saved, self::defaults() ) );
	}

	/**
	 * Returns one setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * The provider that is actually used.
	 *
	 * If reCAPTCHA or Turnstile is selected but its keys are missing, forms
	 * would otherwise be unprotected (or every submission would be rejected).
	 * Falling back to the built-in check keeps the form both usable and guarded.
	 *
	 * @return string
	 */
	public static function effective_provider() {
		$all      = self::all();
		$provider = $all['provider'];

		if ( 'builtin' === $provider ) {
			return 'builtin';
		}
		if ( '' === $all[ $provider . '_site_key' ] || '' === $all[ $provider . '_secret_key' ] ) {
			return 'builtin';
		}
		return $provider;
	}

	/**
	 * Sanitizes values coming from the settings screen.
	 *
	 * @param mixed $input Raw input.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$out = self::all();
		if ( ! is_array( $input ) ) {
			return $out;
		}

		if ( isset( $input['provider'] ) && in_array( $input['provider'], self::PROVIDERS, true ) ) {
			$out['provider'] = $input['provider'];
		}

		foreach ( array( 'recaptcha_site_key', 'recaptcha_secret_key', 'turnstile_site_key', 'turnstile_secret_key' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				// Keys are plain ASCII tokens. Anything else is a paste mistake.
				$out[ $key ] = preg_replace( '/[^A-Za-z0-9_\-.]/', '', (string) $input[ $key ] );
			}
		}

		if ( isset( $input['recaptcha_threshold'] ) ) {
			$out['recaptcha_threshold'] = min( 1.0, max( 0.0, round( (float) $input['recaptcha_threshold'], 1 ) ) );
		}
		if ( isset( $input['min_seconds'] ) ) {
			$out['min_seconds'] = min( 30, max( 0, (int) $input['min_seconds'] ) );
		}
		if ( isset( $input['on_api_error'] ) ) {
			$out['on_api_error'] = ( 'block' === $input['on_api_error'] ) ? 'block' : 'allow';
		}
		if ( isset( $input['message'] ) ) {
			$out['message'] = sanitize_text_field( (string) $input['message'] );
		}

		return $out;
	}

	/**
	 * The message shown to a visitor whose submission was rejected.
	 *
	 * @return string
	 */
	public static function error_message() {
		$custom = self::get( 'message' );
		if ( is_string( $custom ) && '' !== $custom ) {
			return $custom;
		}
		return __( 'We could not confirm that this submission was made by a person. Please try sending it again.', 'tedasuke-form-spam-guard' );
	}

	/**
	 * Returns the counters shown on the settings screen.
	 *
	 * @return array
	 */
	public static function stats() {
		$stats = get_option( self::STATS, array() );
		if ( ! is_array( $stats ) ) {
			$stats = array();
		}
		return array_merge(
			array(
				'passed'         => 0,
				'blocked'        => 0,
				'api_errors'     => 0,
				'last_blocked'   => 0,
				'last_reason'    => '',
				'last_api_error' => '',
				'key_rejected'   => '',
				'since'          => 0,
			),
			$stats
		);
	}

	/**
	 * Forgets that the provider refused the secret key, once the settings change.
	 */
	public static function forget_key_rejection() {
		$stats = self::stats();
		if ( '' !== $stats['key_rejected'] ) {
			$stats['key_rejected'] = '';
			update_option( self::STATS, $stats, false );
		}
	}

	/**
	 * Adds one to a counter.
	 *
	 * @param string $counter passed|blocked|api_errors.
	 * @param string $detail  Reason code for a rejection, the error for an API failure,
	 *                        or "api_error" for a submission let through because
	 *                        the provider could not be reached.
	 */
	public static function count( $counter, $detail = '' ) {
		$stats = self::stats();
		if ( ! $stats['since'] ) {
			$stats['since'] = time();
		}
		if ( isset( $stats[ $counter ] ) ) {
			++$stats[ $counter ];
		}
		if ( 'blocked' === $counter ) {
			$stats['last_blocked'] = time();
			$stats['last_reason']  = substr( (string) $detail, 0, 80 );
			if ( SPFMWF_Verifier::is_key_error( $detail ) ) {
				// Every submission is being rejected until the key is fixed. Remembered
				// so that the dashboard can say so (see SPFMWF_Admin::key_notice()).
				$stats['key_rejected'] = (string) $detail;
			}
		}
		if ( 'passed' === $counter && 'api_error' !== $detail ) {
			$stats['key_rejected'] = '';
		}
		if ( 'api_errors' === $counter ) {
			$stats['last_api_error'] = substr( (string) $detail, 0, 200 );
		}
		update_option( self::STATS, $stats, false );
	}
}
