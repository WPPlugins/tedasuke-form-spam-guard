<?php
/**
 * Settings screen.
 *
 * @package Tedasuke_Form_Spam_Guard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds "Settings > Form Spam Guard".
 */
class SPFMWF_Admin {

	const PAGE  = 'spfmwf';
	const GROUP = 'spfmwf';

	/**
	 * Registers the hooks.
	 */
	public static function register() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SPFMWF_FILE ), array( __CLASS__, 'action_links' ) );
		add_action( 'admin_notices', array( __CLASS__, 'key_notice' ) );
		add_action( 'add_option_' . SPFMWF_Settings::OPTION, array( 'SPFMWF_Settings', 'forget_key_rejection' ) );
		add_action( 'update_option_' . SPFMWF_Settings::OPTION, array( 'SPFMWF_Settings', 'forget_key_rejection' ) );
	}

	/**
	 * Names of the methods, as shown on the settings screen.
	 *
	 * @return array<string,string>
	 */
	private static function labels() {
		return array(
			'builtin'   => __( 'Built-in check (no account needed)', 'tedasuke-form-spam-guard' ),
			'recaptcha' => __( 'Google reCAPTCHA v3', 'tedasuke-form-spam-guard' ),
			'turnstile' => __( 'Cloudflare Turnstile', 'tedasuke-form-spam-guard' ),
		);
	}

	/**
	 * Warns while submissions are being rejected because Google or Cloudflare
	 * refused the secret key.
	 *
	 * After an automatic update nobody reads the readme or opens the settings
	 * screen, so the Dashboard and the Plugins screen say it too. The warning
	 * goes away by itself once the settings are saved again or a submission
	 * passes.
	 */
	public static function key_notice() {
		if ( ! current_user_can( 'manage_options' ) || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! in_array( $screen->id, array( 'dashboard', 'plugins', 'settings_page_' . self::PAGE ), true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag that WordPress adds to the URL after saving.
		if ( 'settings_page_' . self::PAGE === $screen->id && ! empty( $_GET['settings-updated'] ) ) {
			// Right after saving, the screen checks the key itself (after_save_notices()).
			return;
		}

		$stats    = SPFMWF_Settings::stats();
		$provider = strtok( (string) $stats['key_rejected'], '_' );
		$labels   = self::labels();
		if ( '' === $stats['key_rejected'] || ! isset( $labels[ $provider ] ) ) {
			return;
		}

		printf(
			'<div class="notice notice-error"><p><strong>%1$s:</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'Tedasuke Form Spam Guard', 'tedasuke-form-spam-guard' ),
			sprintf(
				/* translators: %s: service name, e.g. Google reCAPTCHA v3. */
				esc_html__( '%s did not accept the secret key. Until this is fixed, no visitor can send your forms. Please check that the key was copied correctly.', 'tedasuke-form-spam-guard' ),
				esc_html( $labels[ $provider ] )
			),
			esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ),
			esc_html__( 'Settings', 'tedasuke-form-spam-guard' )
		);
	}

	/**
	 * Adds the menu item.
	 */
	public static function menu() {
		add_options_page(
			__( 'Tedasuke Form Spam Guard', 'tedasuke-form-spam-guard' ),
			__( 'Form Spam Guard', 'tedasuke-form-spam-guard' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Registers the option so WordPress saves and sanitizes it.
	 */
	public static function settings() {
		register_setting(
			self::GROUP,
			SPFMWF_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'SPFMWF_Settings', 'sanitize' ),
				'default'           => SPFMWF_Settings::defaults(),
			)
		);
	}

	/**
	 * Adds a "Settings" link on the Plugins screen.
	 *
	 * @param array $links Existing links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'tedasuke-form-spam-guard' ) . '</a>' );
		return $links;
	}

	/**
	 * Prints one text input.
	 *
	 * @param string $key   Setting name.
	 * @param array  $all   All settings.
	 * @param string $type  Input type.
	 * @param string $class CSS class.
	 */
	private static function input( $key, array $all, $type = 'text', $class = 'regular-text' ) {
		printf(
			'<input type="%1$s" id="spfmwf_%2$s" name="%3$s[%2$s]" value="%4$s" class="%5$s" autocomplete="off" spellcheck="false" />',
			esc_attr( $type ),
			esc_attr( $key ),
			esc_attr( SPFMWF_Settings::OPTION ),
			esc_attr( (string) $all[ $key ] ),
			esc_attr( $class )
		);
	}

	/**
	 * Prints what the site owner should know right after saving.
	 *
	 * @param string $effective Provider in use.
	 * @param array  $labels    Provider labels.
	 */
	private static function after_save_notices( $effective, array $labels ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag that WordPress adds to the URL after saving.
		if ( empty( $_GET['settings-updated'] ) ) {
			return;
		}

		if ( 'builtin' !== $effective ) {
			$status = SPFMWF_Verifier::secret_status( $effective );
			if ( 'invalid' === $status ) {
				printf(
					'<div class="notice notice-error inline"><p><strong>%s</strong></p></div>',
					sprintf(
						/* translators: %s: service name, e.g. Google reCAPTCHA v3. */
						esc_html__( '%s did not accept the secret key. Until this is fixed, no visitor can send your forms. Please check that the key was copied correctly.', 'tedasuke-form-spam-guard' ),
						esc_html( $labels[ $effective ] )
					)
				);
			} elseif ( 'valid' === $status ) {
				// Saving the same values again does not run the update_option hook,
				// so the key is known to be right only from this check.
				SPFMWF_Settings::forget_key_rejection();
				printf(
					'<div class="notice notice-success inline"><p>%s</p></div>',
					sprintf(
						/* translators: %s: service name, e.g. Google reCAPTCHA v3. */
						esc_html__( '%s accepted the secret key. The site key cannot be checked from here.', 'tedasuke-form-spam-guard' ),
						esc_html( $labels[ $effective ] )
					)
				);
			}
		}

		printf(
			'<div class="notice notice-info inline"><p>%s</p></div>',
			esc_html__( 'Please send a test message from your own form now, to make sure it still arrives.', 'tedasuke-form-spam-guard' )
		);
	}

	/**
	 * Prints the settings screen.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$all       = SPFMWF_Settings::all();
		$effective = SPFMWF_Settings::effective_provider();
		$stats     = SPFMWF_Settings::stats();
		$name      = SPFMWF_Settings::OPTION;
		$labels    = self::labels();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Tedasuke Form Spam Guard', 'tedasuke-form-spam-guard' ); ?></h1>

			<?php if ( ! class_exists( 'MW_WP_Form' ) && ! class_exists( 'MWF_Config' ) ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'MW WP Form is not active. This plugin does nothing until MW WP Form is activated.', 'tedasuke-form-spam-guard' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $effective !== $all['provider'] ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'The keys for the selected method are not filled in yet, so forms are currently protected by the built-in check.', 'tedasuke-form-spam-guard' ); ?></p></div>
			<?php endif; ?>

			<?php self::after_save_notices( $effective, $labels ); ?>

			<p><?php esc_html_e( 'Every form made with MW WP Form is protected automatically. You do not need to edit your forms.', 'tedasuke-form-spam-guard' ); ?></p>

			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Method', 'tedasuke-form-spam-guard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Protect forms with', 'tedasuke-form-spam-guard' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Protect forms with', 'tedasuke-form-spam-guard' ); ?></legend>
								<?php foreach ( $labels as $value => $label ) : ?>
									<label>
										<input type="radio" name="<?php echo esc_attr( $name ); ?>[provider]" value="<?php echo esc_attr( $value ); ?>" <?php checked( $all['provider'], $value ); ?> />
										<?php echo esc_html( $label ); ?>
									</label><br />
								<?php endforeach; ?>
							</fieldset>
							<p class="description"><?php esc_html_e( 'The built-in check works right away. reCAPTCHA and Turnstile need keys from Google or Cloudflare, entered below.', 'tedasuke-form-spam-guard' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Built-in check', 'tedasuke-form-spam-guard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="spfmwf_min_seconds"><?php esc_html_e( 'Minimum time before sending', 'tedasuke-form-spam-guard' ); ?></label></th>
						<td>
							<?php self::input( 'min_seconds', $all, 'number', 'small-text' ); ?>
							<?php esc_html_e( 'seconds', 'tedasuke-form-spam-guard' ); ?>
							<p class="description"><?php esc_html_e( 'Submissions made faster than this after the visitor first touches the form are rejected. Visitors are not shown an error for being fast: the form simply waits.', 'tedasuke-form-spam-guard' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Google reCAPTCHA v3', 'tedasuke-form-spam-guard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="spfmwf_recaptcha_site_key"><?php esc_html_e( 'Site key', 'tedasuke-form-spam-guard' ); ?></label></th>
						<td><?php self::input( 'recaptcha_site_key', $all ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="spfmwf_recaptcha_secret_key"><?php esc_html_e( 'Secret key', 'tedasuke-form-spam-guard' ); ?></label></th>
						<td><?php self::input( 'recaptcha_secret_key', $all, 'password' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="spfmwf_recaptcha_threshold"><?php esc_html_e( 'Score threshold', 'tedasuke-form-spam-guard' ); ?></label></th>
						<td>
							<input type="number" id="spfmwf_recaptcha_threshold" name="<?php echo esc_attr( $name ); ?>[recaptcha_threshold]" value="<?php echo esc_attr( (string) $all['recaptcha_threshold'] ); ?>" min="0" max="1" step="0.1" class="small-text" />
							<p class="description"><?php esc_html_e( 'From 0.0 to 1.0. Submissions scoring below this are rejected. 0.5 is the usual starting point; lower it if real visitors are being rejected.', 'tedasuke-form-spam-guard' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Cloudflare Turnstile', 'tedasuke-form-spam-guard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="spfmwf_turnstile_site_key"><?php esc_html_e( 'Site key', 'tedasuke-form-spam-guard' ); ?></label></th>
						<td><?php self::input( 'turnstile_site_key', $all ); ?></td>
					</tr>
					<tr>
						<th scope="row"><label for="spfmwf_turnstile_secret_key"><?php esc_html_e( 'Secret key', 'tedasuke-form-spam-guard' ); ?></label></th>
						<td><?php self::input( 'turnstile_secret_key', $all, 'password' ); ?></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Behavior', 'tedasuke-form-spam-guard' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'If Google or Cloudflare cannot be reached', 'tedasuke-form-spam-guard' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'If Google or Cloudflare cannot be reached', 'tedasuke-form-spam-guard' ); ?></legend>
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[on_api_error]" value="allow" <?php checked( $all['on_api_error'], 'allow' ); ?> /> <?php esc_html_e( 'Let the submission through (recommended: no inquiry is lost)', 'tedasuke-form-spam-guard' ); ?></label><br />
								<label><input type="radio" name="<?php echo esc_attr( $name ); ?>[on_api_error]" value="block" <?php checked( $all['on_api_error'], 'block' ); ?> /> <?php esc_html_e( 'Reject the submission', 'tedasuke-form-spam-guard' ); ?></label>
							</fieldset>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="spfmwf_message"><?php esc_html_e( 'Message for rejected submissions', 'tedasuke-form-spam-guard' ); ?></label></th>
						<td>
							<?php self::input( 'message', $all, 'text', 'large-text' ); ?>
							<p class="description">
								<?php
								printf(
									/* translators: %s: the default message. */
									esc_html__( 'Leave empty to use the default: "%s"', 'tedasuke-form-spam-guard' ),
									esc_html__( 'We could not confirm that this submission was made by a person. Please try sending it again.', 'tedasuke-form-spam-guard' )
								);
								?>
							</p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Activity', 'tedasuke-form-spam-guard' ); ?></h2>
			<table class="widefat striped" style="max-width:520px">
				<tbody>
					<tr>
						<th scope="row"><?php esc_html_e( 'Method in use', 'tedasuke-form-spam-guard' ); ?></th>
						<td><?php echo esc_html( $labels[ $effective ] ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Messages sent', 'tedasuke-form-spam-guard' ); ?></th>
						<td><?php echo esc_html( number_format_i18n( (int) $stats['passed'] ) ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Submissions rejected', 'tedasuke-form-spam-guard' ); ?></th>
						<td>
							<?php echo esc_html( number_format_i18n( (int) $stats['blocked'] ) ); ?>
							<?php if ( $stats['last_blocked'] ) : ?>
								<?php
								printf(
									/* translators: %s: date and time. */
									esc_html__( '(last: %s)', 'tedasuke-form-spam-guard' ),
									esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $stats['last_blocked'] ) )
								);
								?>
							<?php endif; ?>
						</td>
					</tr>
					<?php if ( '' !== $stats['last_reason'] ) : ?>
						<tr>
							<th scope="row"><?php esc_html_e( 'Reason for the last rejection', 'tedasuke-form-spam-guard' ); ?></th>
							<td>
								<code><?php echo esc_html( $stats['last_reason'] ); ?></code>
								<p class="description"><?php esc_html_e( 'A reason starting with "browser_" means the visitor\'s browser could not complete the check. If real visitors report this, look at that reason first.', 'tedasuke-form-spam-guard' ); ?></p>
							</td>
						</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Times Google or Cloudflare could not be reached', 'tedasuke-form-spam-guard' ); ?></th>
						<td>
							<?php echo esc_html( number_format_i18n( (int) $stats['api_errors'] ) ); ?>
							<?php if ( '' !== $stats['last_api_error'] ) : ?>
								<br /><code><?php echo esc_html( $stats['last_api_error'] ); ?></code>
							<?php endif; ?>
						</td>
					</tr>
				</tbody>
			</table>
			<?php if ( $stats['since'] ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: date. */
						esc_html__( 'Counted since %s.', 'tedasuke-form-spam-guard' ),
						esc_html( wp_date( get_option( 'date_format' ), (int) $stats['since'] ) )
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}
}
