<?php
/**
 * Asks the selected provider whether a submission is acceptable.
 *
 * @package Tedasuke_Form_Spam_Guard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Verifies a submission with the built-in check, reCAPTCHA v3 or Turnstile.
 */
class SPFMWF_Verifier {

	const RECAPTCHA_URL = 'https://www.google.com/recaptcha/api/siteverify';
	// phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Not an offloaded asset: this is the Turnstile API endpoint a token is verified against (see "External services" in readme.txt).
	const TURNSTILE_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

	/**
	 * The action name sent to reCAPTCHA v3 and checked on the way back.
	 */
	const ACTION = 'mwform_submit';

	/**
	 * Longest token that is sent to the provider (64 KB).
	 *
	 * Real tokens are much shorter: Turnstile documents at most 2,048
	 * characters, and reCAPTCHA tokens vary in size but have been reported at
	 * around 12,000. The limit only keeps a visitor from making this site upload
	 * megabytes to the provider, which could time out and then count as "could
	 * not be reached".
	 */
	const MAX_TOKEN_LENGTH = 65536;

	/**
	 * Verifies one submission.
	 *
	 * @param string $provider builtin|recaptcha|turnstile.
	 * @param array  $post     Unslashed POST data.
	 * @param int    $form_id  MW WP Form post ID.
	 * @return array {
	 *     @type bool   $ok        Whether the submission may go through.
	 *     @type string $reason    Short reason code when not ok.
	 *     @type bool   $api_error True when the provider could not be reached,
	 *                             as opposed to the provider saying "no".
	 * }
	 */
	public static function verify( $provider, array $post, $form_id ) {
		$token = self::field( $post, 'spfmwf_token' );
		if ( 'turnstile' === $provider && '' === $token ) {
			$token = self::field( $post, 'cf-turnstile-response' );
		}
		if ( strlen( $token ) > self::MAX_TOKEN_LENGTH ) {
			return self::result( false, 'token_too_long' );
		}

		if ( 'recaptcha' === $provider ) {
			return self::recaptcha( $token );
		}
		if ( 'turnstile' === $provider ) {
			return self::turnstile( $token );
		}

		$reason = SPFMWF_Ticket::verify( $token, $form_id );
		return self::result( '' === $reason, $reason );
	}

	/**
	 * Tells whether a rejection reason means the provider refused the secret key.
	 *
	 * @param string $reason Reason code, e.g. "turnstile_invalid-input-secret".
	 * @return bool
	 */
	public static function is_key_error( $reason ) {
		return (bool) preg_match( '/^(recaptcha|turnstile)_(invalid|missing)-input-secret$/', (string) $reason );
	}

	/**
	 * Reads one text field from the POST data.
	 *
	 * @param array  $post Unslashed POST data.
	 * @param string $name Field name.
	 * @return string Trimmed value, or an empty string when missing or not text.
	 */
	private static function field( array $post, $name ) {
		return isset( $post[ $name ] ) && is_string( $post[ $name ] ) ? trim( $post[ $name ] ) : '';
	}

	/**
	 * Google reCAPTCHA v3.
	 *
	 * @param string $token Token from grecaptcha.execute().
	 * @return array
	 */
	private static function recaptcha( $token ) {
		if ( '' === $token ) {
			return self::result( false, 'token_missing' );
		}

		$body = self::ask(
			apply_filters( 'spfmwf_recaptcha_verify_url', self::RECAPTCHA_URL ),
			SPFMWF_Settings::get( 'recaptcha_secret_key' ),
			$token
		);
		if ( is_string( $body ) ) {
			return self::result( false, $body, true );
		}

		if ( empty( $body['success'] ) ) {
			return self::result( false, 'recaptcha_' . self::first_error( $body ) );
		}
		if ( isset( $body['action'] ) && self::ACTION !== $body['action'] ) {
			// The token was made for some other page or purpose.
			return self::result( false, 'recaptcha_wrong_action' );
		}
		if ( ! isset( $body['score'] ) || (float) $body['score'] < (float) SPFMWF_Settings::get( 'recaptcha_threshold' ) ) {
			return self::result( false, 'recaptcha_low_score' );
		}
		return self::result( true );
	}

	/**
	 * Cloudflare Turnstile.
	 *
	 * @param string $token Token from the Turnstile widget.
	 * @return array
	 */
	private static function turnstile( $token ) {
		if ( '' === $token ) {
			return self::result( false, 'token_missing' );
		}

		$body = self::ask(
			apply_filters( 'spfmwf_turnstile_verify_url', self::TURNSTILE_URL ),
			SPFMWF_Settings::get( 'turnstile_secret_key' ),
			$token
		);
		if ( is_string( $body ) ) {
			return self::result( false, $body, true );
		}

		if ( empty( $body['success'] ) ) {
			return self::result( false, 'turnstile_' . self::first_error( $body ) );
		}
		return self::result( true );
	}

	/**
	 * Tells whether the provider accepts the saved secret key.
	 *
	 * A wrong key locks every visitor out of the form, so the settings screen
	 * checks it right after saving. The provider is asked to verify a token that
	 * is certainly invalid. Turnstile then tells a wrong secret from a wrong
	 * token. Google gives the same "invalid-input-response" for a made-up token
	 * whether the secret is right or wrong, so for reCAPTCHA this can find a
	 * wrong key only if Google says so, and never confirms a right one.
	 *
	 * @param string $provider recaptcha|turnstile.
	 * @return string valid|invalid|unknown.
	 */
	public static function secret_status( $provider ) {
		$url = ( 'recaptcha' === $provider )
			? apply_filters( 'spfmwf_recaptcha_verify_url', self::RECAPTCHA_URL )
			: apply_filters( 'spfmwf_turnstile_verify_url', self::TURNSTILE_URL );

		$body = self::ask( $url, SPFMWF_Settings::get( $provider . '_secret_key' ), 'spfmwf-key-check' );
		if ( is_string( $body ) ) {
			return 'unknown';
		}

		$codes = ( isset( $body['error-codes'] ) && is_array( $body['error-codes'] ) ) ? $body['error-codes'] : array();
		if ( in_array( 'invalid-input-secret', $codes, true ) || in_array( 'missing-input-secret', $codes, true ) ) {
			return 'invalid';
		}
		return ( 'turnstile' === $provider ) ? 'valid' : 'unknown';
	}

	/**
	 * Sends the verification request.
	 *
	 * @param string $url    Verification endpoint.
	 * @param string $secret Secret key.
	 * @param string $token  Token to verify.
	 * @return array|string Decoded answer (yes or no), or an error description
	 *                      when the provider could not be reached, was having
	 *                      trouble of its own, or answered nonsense.
	 */
	private static function ask( $url, $secret, $token ) {
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => 8,
				'body'    => array(
					'secret'   => $secret,
					'response' => $token,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return 'api_unreachable: ' . $response->get_error_message();
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! array_key_exists( 'success', $body ) ) {
			return 'api_bad_response: HTTP ' . $code;
		}

		// Turnstile answers a wrong secret key with HTTP 400 and a normal "no".
		// That is an answer, not a failure to reach Turnstile; counting it as one
		// would let every submission through by default and hide the wrong key.
		$no_with_4xx = $code >= 400 && $code < 500 && 408 !== $code && 429 !== $code && empty( $body['success'] );
		if ( ( $code < 200 || $code >= 300 ) && ! $no_with_4xx ) {
			return 'api_bad_response: HTTP ' . $code;
		}

		$codes = ( isset( $body['error-codes'] ) && is_array( $body['error-codes'] ) ) ? $body['error-codes'] : array();
		if ( empty( $body['success'] ) && in_array( 'internal-error', $codes, true ) ) {
			// "Something went wrong on our side, try again" is the provider's own trouble.
			return 'api_bad_response: internal-error, HTTP ' . $code;
		}
		return $body;
	}

	/**
	 * Picks the first error code out of a provider response.
	 *
	 * @param array $body Decoded response.
	 * @return string
	 */
	private static function first_error( array $body ) {
		if ( ! empty( $body['error-codes'] ) && is_array( $body['error-codes'] ) ) {
			return sanitize_key( (string) reset( $body['error-codes'] ) );
		}
		return 'rejected';
	}

	/**
	 * Builds a result array.
	 *
	 * @param bool   $ok        Whether the submission may go through.
	 * @param string $reason    Reason code.
	 * @param bool   $api_error Whether the provider itself failed.
	 * @return array
	 */
	private static function result( $ok, $reason = '', $api_error = false ) {
		return array(
			'ok'        => (bool) $ok,
			'reason'    => (string) $reason,
			'api_error' => (bool) $api_error,
		);
	}
}
