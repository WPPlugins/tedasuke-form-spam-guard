<?php
/**
 * Connects the spam check to MW WP Form.
 *
 * @package Tedasuke_Form_Spam_Guard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hooks into MW WP Form's validation and form output.
 *
 * How MW WP Form handles a submission, and why this class is shaped the way it is:
 *
 * 1. Every button press is a POST. MW WP Form validates it, then always
 *    redirects to the input, confirmation or completion page.
 * 2. When that page is displayed, MW WP Form runs the validation rules again
 *    on the data it kept in its session.
 *
 * A reCAPTCHA or Turnstile token can be verified only once. So the check runs
 * only for the POST itself, and its outcome is remembered for the rest of the
 * request. When the page is displayed afterwards, the check returns "no new
 * error" and MW WP Form shows the error it stored during the POST.
 */
class SPFMWF_Guard {

	/**
	 * Name of the validation rule, and the key the error is stored under.
	 */
	const KEY = 'spfmwf_check';

	/**
	 * Field names used by MW WP Form (MWF_Config::NAME . '-form-id' and MWF_Config::BACK_BUTTON).
	 */
	const FORM_ID_FIELD  = 'mw-wp-form-form-id';
	const BACK_BUTTON    = 'submitBack';
	const CONFIRM_BUTTON = 'submitConfirm';

	/**
	 * Singleton.
	 *
	 * @var SPFMWF_Guard|null
	 */
	private static $instance = null;

	/**
	 * Form keys that already have the rule attached.
	 *
	 * @var array<string,bool>
	 */
	private $attached = array();

	/**
	 * Outcome of the check per form ID, for the current request.
	 *
	 * @var array<int,string>
	 */
	private $results = array();

	/**
	 * Whether the form currently being processed or printed is protected.
	 *
	 * @var bool
	 */
	private $current_protected = false;

	/**
	 * Returns the single instance.
	 *
	 * @return SPFMWF_Guard
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Registers the hooks.
	 */
	public function register() {
		add_action( 'mwform_start_main_process', array( $this, 'attach_to_form' ) );
		add_filter( 'mwform_form_end_html', array( $this, 'form_end_html' ), 20 );
	}

	/**
	 * Attaches the check to one form.
	 *
	 * MW WP Form fires this action both when it starts handling a POST and
	 * right before it prints a form. Its classes are certain to be loaded at
	 * that point, which is why the rule class is only loaded here.
	 *
	 * @param string $form_key MW WP Form form key, e.g. "mw-wp-form-123".
	 */
	public function attach_to_form( $form_key ) {
		$form_key = (string) $form_key;

		/**
		 * Filters whether a form is protected.
		 *
		 * @param bool   $protect  Default true.
		 * @param string $form_key MW WP Form form key.
		 */
		$this->current_protected = class_exists( 'MW_WP_Form_Abstract_Validation_Rule' )
			&& (bool) apply_filters( 'spfmwf_protect_form', true, $form_key );

		if ( ! $this->current_protected || isset( $this->attached[ $form_key ] ) ) {
			return;
		}
		$this->attached[ $form_key ] = true;

		if ( ! class_exists( 'SPFMWF_Rule', false ) ) {
			require_once SPFMWF_DIR . 'includes/class-spfmwf-rule.php';
			new SPFMWF_Rule();
		}

		add_filter( 'mwform_validation_' . $form_key, array( $this, 'add_rule' ) );
		add_filter( 'mwform_post_content_' . $form_key, array( $this, 'append_error_tag' ), 99 );
	}

	/**
	 * Adds the rule to the form's validation.
	 *
	 * @param object $validation MW_WP_Form_Validation.
	 * @return object
	 */
	public function add_rule( $validation ) {
		if ( is_object( $validation ) && method_exists( $validation, 'set_rule' ) ) {
			$validation->set_rule( self::KEY, self::KEY );
		}
		return $validation;
	}

	/**
	 * Adds a place for the error message at the end of the form.
	 *
	 * @param string $content Form content.
	 * @return string
	 */
	public function append_error_tag( $content ) {
		return $content . "\n" . '<div class="spfmwf-error">[mwform_error keys="' . self::KEY . '"]</div>';
	}

	/**
	 * Runs the check. Called by the validation rule.
	 *
	 * @return string Empty when the submission may continue, otherwise the
	 *                message to show to the visitor.
	 */
	public function check() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- MW WP Form verifies its own CSRF token for this request.
		if ( empty( $_POST[ self::FORM_ID_FIELD ] ) ) {
			// Not a submission: the form is only being displayed.
			return '';
		}
		$post = wp_unslash( $_POST );
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! empty( $post[ self::BACK_BUTTON ] ) ) {
			// Going back to edit the form sends nothing, so there is nothing to protect.
			return '';
		}

		$form_id = absint( $post[ self::FORM_ID_FIELD ] );
		if ( ! isset( $this->results[ $form_id ] ) ) {
			$this->results[ $form_id ] = $this->evaluate( $post, $form_id );
		}
		return $this->results[ $form_id ];
	}

	/**
	 * Decides whether a submission is acceptable and keeps count.
	 *
	 * @param array $post    Unslashed POST data.
	 * @param int   $form_id MW WP Form post ID.
	 * @return string Empty when acceptable, otherwise the visitor-facing message.
	 */
	private function evaluate( array $post, $form_id ) {
		$provider = SPFMWF_Settings::effective_provider();

		if ( isset( $post['spfmwf_hp'] ) && '' !== $post['spfmwf_hp'] ) {
			// A field people cannot see was filled in.
			$result = array(
				'ok'        => false,
				'reason'    => 'honeypot',
				'api_error' => false,
			);
		} else {
			$result = SPFMWF_Verifier::verify( $provider, $post, $form_id );
		}

		if ( $result['api_error'] ) {
			SPFMWF_Settings::count( 'api_errors', $result['reason'] );
			if ( 'allow' === SPFMWF_Settings::get( 'on_api_error' ) ) {
				// The provider is down. Losing a real inquiry is worse than letting one spam through.
				$result['ok'] = true;
			}
		}

		if ( $result['ok'] ) {
			if ( empty( $post[ self::CONFIRM_BUTTON ] ) ) {
				// Count once per message sent, not once per screen. A submission let
				// through only because the provider could not be reached says
				// nothing about the secret key.
				SPFMWF_Settings::count( 'passed', $result['api_error'] ? 'api_error' : '' );
			}

			/**
			 * Fires when a submission passes the check.
			 *
			 * @param int    $form_id  MW WP Form post ID.
			 * @param string $provider Provider used.
			 */
			do_action( 'spfmwf_passed', $form_id, $provider );
			return '';
		}

		if ( in_array( $result['reason'], array( 'token_missing', 'ticket_missing' ), true )
			&& isset( $post['spfmwf_error'] ) && is_string( $post['spfmwf_error'] ) && '' !== $post['spfmwf_error'] ) {
			// The browser tried and failed to get proof, and said why. Keeping the
			// reason lets the site owner tell "a bot" from "my setup is broken".
			$result['reason'] = 'browser_' . sanitize_key( substr( $post['spfmwf_error'], 0, 60 ) );
		}

		SPFMWF_Settings::count( 'blocked', $result['reason'] );

		/**
		 * Fires when a submission is rejected.
		 *
		 * @param int    $form_id  MW WP Form post ID.
		 * @param string $provider Provider used.
		 * @param string $reason   Short reason code.
		 */
		do_action( 'spfmwf_blocked', $form_id, $provider, $result['reason'] );

		return SPFMWF_Settings::error_message();
	}

	/**
	 * Adds the fields the check needs to the end of the form, and loads the script.
	 *
	 * @param string $html HTML printed just before the closing form tag.
	 * @return string
	 */
	public function form_end_html( $html ) {
		if ( ! $this->current_protected ) {
			return $html;
		}

		$provider = SPFMWF_Settings::effective_provider();
		$this->enqueue( $provider );

		// Off-screen rather than display:none, which some bots know to skip.
		$html .= '<div class="spfmwf-hp" aria-hidden="true" style="position:absolute!important;left:-9999px!important;width:1px!important;height:1px!important;overflow:hidden!important;">'
			. '<label>' . esc_html__( 'Leave this field empty', 'tedasuke-form-spam-guard' )
			. ' <input type="text" name="spfmwf_hp" value="" tabindex="-1" autocomplete="off" /></label></div>';
		$html .= '<input type="hidden" name="spfmwf_token" value="" />';

		if ( 'turnstile' === $provider ) {
			$html .= '<div class="spfmwf-turnstile"></div>';
		}

		$html .= '<noscript><p class="spfmwf-noscript">'
			. esc_html__( 'Please turn on JavaScript to send this form.', 'tedasuke-form-spam-guard' )
			. '</p></noscript>';

		return $html;
	}

	/**
	 * Loads the front-end script, only on pages that actually print a form.
	 *
	 * @param string $provider Effective provider.
	 */
	private function enqueue( $provider ) {
		if ( wp_script_is( 'spfmwf-guard', 'enqueued' ) ) {
			return;
		}

		$footer_defer = array(
			'in_footer' => true,
			'strategy'  => 'defer',
		);

		$site_key = '';
		if ( 'recaptcha' === $provider ) {
			$site_key = (string) SPFMWF_Settings::get( 'recaptcha_site_key' );
			$url      = add_query_arg( 'render', rawurlencode( $site_key ), 'https://www.google.com/recaptcha/api.js' );
			// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Third-party API script; a version parameter must not be added.
			wp_enqueue_script( 'spfmwf-recaptcha', apply_filters( 'spfmwf_recaptcha_script_url', $url ), array(), null, $footer_defer );
		} elseif ( 'turnstile' === $provider ) {
			$site_key = (string) SPFMWF_Settings::get( 'turnstile_site_key' );
			// Turnstile is a service, and Cloudflare requires its script to be loaded from Cloudflare; it cannot be bundled (see "External services" in readme.txt). No version parameter may be added to it either.
			// phpcs:ignore PluginCheck.CodeAnalysis.EnqueuedResourceOffloading.OffloadedContent, WordPress.WP.EnqueuedResourceParameters.MissingVersion
			wp_enqueue_script( 'spfmwf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit', array(), null, $footer_defer );
		}

		wp_enqueue_script( 'spfmwf-guard', plugins_url( 'assets/js/guard.js', SPFMWF_FILE ), array(), SPFMWF_VERSION, $footer_defer );

		$config = array(
			'provider'     => $provider,
			'siteKey'      => $site_key,
			'action'       => SPFMWF_Verifier::ACTION,
			'ajaxUrl'      => admin_url( 'admin-ajax.php', 'relative' ),
			'ticketAction' => SPFMWF_Ticket::AJAX_ACTION,
			// The browser asks for a new ticket a little before the server would refuse the old one.
			'ticketTtl'    => SPFMWF_Ticket::MAX_AGE - 30 * MINUTE_IN_SECONDS,
			'ticketUses'   => SPFMWF_Ticket::MAX_USES - 4,
			'formIdField'  => self::FORM_ID_FIELD,
			'backButton'   => self::BACK_BUTTON,
		);
		wp_add_inline_script( 'spfmwf-guard', 'window.spfmwfConfig = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
