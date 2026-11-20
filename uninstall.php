<?php
/**
 * Removes everything this plugin stored when it is deleted.
 *
 * @package Tedasuke_Form_Spam_Guard
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'spfmwf_settings' );
delete_option( 'spfmwf_stats' );
