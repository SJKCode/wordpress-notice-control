<?php
/**
 * Removes the plugin's data when it is deleted from the Plugins screen.
 *
 * @package SJK_Notice_Control
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $sjk_nc_site_id ) {
		switch_to_blog( $sjk_nc_site_id );
		delete_option( 'sjk_nc_settings' );
		delete_option( 'sjk_nc_log' );
		restore_current_blog();
	}
} else {
	delete_option( 'sjk_nc_settings' );
	delete_option( 'sjk_nc_log' );
}
