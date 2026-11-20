<?php
/**
 * Built-in check: a signed, time-stamped ticket that only a browser running
 * JavaScript can obtain. No account or outside service is involved.
 *
 * @package Tedasuke_Form_Spam_Guard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Issues and verifies tickets.
 *
 * A ticket is "<issued>.<random>.<signature>". The signature covers the time,
 * the random part and the form ID, so a ticket cannot be forged, altered or
 * moved to another form.
 */
class SPFMWF_Ticket {

	const AJAX_ACTION = 'spfmwf_ticket';

	/**
	 * A ticket stays valid for two hours, long enough to fill in a long form
	 * and read the confirmation screen.
	 */
	const MAX_AGE = 2 * HOUR_IN_SECONDS;

	/**
	 * One ticket is used for the confirm step, the final send and a few
	 * corrections in between. Past this it is being replayed.
	 */
	const MAX_USES = 10;

	/**
	 * Registers the endpoint that hands out tickets.
	 *
	 * admin-ajax is used instead of the REST API on purpose: many sites turn
	 * the REST API off for visitors, and a visitor who cannot get a ticket
	 * could never send the form.
	 */
	public static function register() {
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_issue' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( __CLASS__, 'ajax_issue' ) );
	}

	/**
	 * Handles the ticket request.
	 */
	public static function ajax_issue() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Public endpoint for logged-out visitors; a nonce would be cached with the page and expire.
		$form_id = isset( $_POST['form_id'] ) ? absint( wp_unslash( $_POST['form_id'] ) ) : 0;

		nocache_headers();
		wp_send_json_success(
			array(
				'ticket' => self::issue( $form_id ),
				'wait'   => (int) SPFMWF_Settings::get( 'min_seconds' ),
			)
		);
	}

	/**
	 * Creates a ticket for a form.
	 *
	 * @param int      $form_id MW WP Form post ID.
	 * @param int|null $issued  Issue time. Only tests pass this.
	 * @return string
	 */
	public static function issue( $form_id, $issued = null ) {
		$issued = ( null === $issued ) ? time() : (int) $issued;
		$random = bin2hex( random_bytes( 8 ) );
		return $issued . '.' . $random . '.' . self::sign( $issued, $random, (int) $form_id );
	}

	/**
	 * Checks a ticket.
	 *
	 * @param string $ticket  Ticket sent with the form.
	 * @param int    $form_id MW WP Form post ID.
	 * @return string Empty when valid, otherwise a short reason code.
	 */
	public static function verify( $ticket, $form_id ) {
		if ( ! is_string( $ticket ) || '' === $ticket ) {
			return 'ticket_missing';
		}

		$parts = explode( '.', $ticket );
		if ( 3 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! ctype_xdigit( $parts[1] ) ) {
			return 'ticket_malformed';
		}

		list( $issued, $random, $signature ) = $parts;
		$issued                              = (int) $issued;

		if ( ! hash_equals( self::sign( $issued, $random, (int) $form_id ), $signature ) ) {
			return 'ticket_invalid';
		}

		$age = time() - $issued;
		if ( $age > self::MAX_AGE ) {
			return 'ticket_expired';
		}
		if ( $age < (int) SPFMWF_Settings::get( 'min_seconds' ) ) {
			// A person needs a few seconds to fill in a form. A script does not.
			return 'too_fast';
		}

		$key  = 'spfmwf_t_' . md5( $ticket );
		$uses = (int) get_transient( $key );
		if ( $uses >= self::MAX_USES ) {
			return 'ticket_overused';
		}
		set_transient( $key, $uses + 1, self::MAX_AGE );

		return '';
	}

	/**
	 * Signs the ticket contents with a secret only this site knows.
	 *
	 * @param int    $issued  Issue time.
	 * @param string $random  Random part.
	 * @param int    $form_id Form ID.
	 * @return string
	 */
	private static function sign( $issued, $random, $form_id ) {
		return hash_hmac( 'sha256', $issued . '|' . $random . '|' . $form_id, wp_salt( 'nonce' ) );
	}
}
