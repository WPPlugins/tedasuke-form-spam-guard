<?php
/**
 * The validation rule registered with MW WP Form.
 *
 * This file extends a class that belongs to MW WP Form, so it must only be
 * loaded after MW WP Form. SPFMWF_Guard::attach_to_form() takes care of that.
 *
 * @package Tedasuke_Form_Spam_Guard
 */

defined( 'ABSPATH' ) || exit;

/**
 * Validation rule "spfmwf_check".
 */
class SPFMWF_Rule extends MW_WP_Form_Abstract_Validation_Rule {

	/**
	 * Rule name. MW WP Form requires this to be set.
	 *
	 * @var string
	 */
	protected $name = SPFMWF_Guard::KEY;

	/**
	 * Runs the rule.
	 *
	 * @param string $name    Field name the rule is attached to.
	 * @param array  $options Rule options (unused).
	 * @return string Error message, or an empty string when valid.
	 */
	public function rule( $name, array $options = array() ) {
		return SPFMWF_Guard::instance()->check();
	}

	/**
	 * Prints the rule's checkbox in MW WP Form's per-field validation box.
	 *
	 * Intentionally prints nothing: this rule applies to the whole form and is
	 * configured on the plugin's own settings screen.
	 *
	 * @param string $key   Field key.
	 * @param array  $value Saved values.
	 */
	public function admin( $key, $value ) {
	}
}
