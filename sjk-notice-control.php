<?php
/**
 * Plugin Name:       Notice Control
 * Plugin URI:        https://stevejking.com
 * Description:       Hides admin notices from plugins and themes (upgrade nags, banners, review requests) unless you allow them. Hidden notices are logged on the settings page, so nothing important disappears for good.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Steve J King
 * Author URI:        https://stevejking.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sjk-notice-control
 *
 * @package SJK_Notice_Control
 */

defined( 'ABSPATH' ) || exit;

define( 'SJK_NC_VERSION', '1.0.0' );
define( 'SJK_NC_FILE', __FILE__ );
define( 'SJK_NC_DIR', __DIR__ );

// Notices only exist in the dashboard, so nothing loads on the public site.
if ( is_admin() ) {
	require_once SJK_NC_DIR . '/includes/class-sjk-nc-sources.php';
	require_once SJK_NC_DIR . '/includes/class-sjk-nc-settings.php';
	require_once SJK_NC_DIR . '/includes/class-sjk-nc-log.php';
	require_once SJK_NC_DIR . '/includes/class-sjk-nc-filter.php';
	require_once SJK_NC_DIR . '/includes/class-sjk-nc-admin-page.php';

	SJK_NC_Settings::init();
	SJK_NC_Filter::init();
	SJK_NC_Admin_Page::init();
}
