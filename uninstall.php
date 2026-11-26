<?php
/**
 * Removes the plugin's settings on uninstall. FAQ posts and categories are kept
 * on purpose, so deleting the plugin by mistake never loses written content.
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'bfaq_settings' );
