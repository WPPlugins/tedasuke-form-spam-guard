<?php
/**
 * Plugin Name:       Tedasuke Form Spam Guard
 * Description:       Adds spam protection to forms made with MW WP Form: a built-in check that needs no account, Google reCAPTCHA v3, or Cloudflare Turnstile.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            tedasuke
 * Author URI:        https://profiles.wordpress.org/tedasuke/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       tedasuke-form-spam-guard
 * Requires Plugins:  mw-wp-form
 *
 * @package Tedasuke_Form_Spam_Guard
 */

defined( 'ABSPATH' ) || exit;

define( 'SPFMWF_VERSION', '0.1.0' );
define( 'SPFMWF_FILE', __FILE__ );
define( 'SPFMWF_DIR', plugin_dir_path( __FILE__ ) );

require_once SPFMWF_DIR . 'includes/class-spfmwf-settings.php';
require_once SPFMWF_DIR . 'includes/class-spfmwf-ticket.php';
require_once SPFMWF_DIR . 'includes/class-spfmwf-verifier.php';
require_once SPFMWF_DIR . 'includes/class-spfmwf-guard.php';
require_once SPFMWF_DIR . 'includes/class-spfmwf-admin.php';

/**
 * Starts the plugin.
 *
 * Nothing here touches MW WP Form classes. They are only referenced later,
 * from hooks that MW WP Form itself fires, so this plugin cannot cause a
 * fatal error when MW WP Form is missing or loads in a different order.
 */
function spfmwf_boot() {
	SPFMWF_Ticket::register();
	SPFMWF_Guard::instance()->register();

	if ( is_admin() ) {
		SPFMWF_Admin::register();
	}
}
add_action( 'plugins_loaded', 'spfmwf_boot', 20 );

// Translations are not bundled. They come from translate.wordpress.org as
// language packs, which WordPress loads by itself, so this plugin does not
// call load_plugin_textdomain().
