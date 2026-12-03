<?php
/**
 * Intercepts notice callbacks just before WordPress prints them.
 *
 * WordPress fires in_admin_header, then admin_notices (or the network or user
 * versions), then all_admin_notices. Late on in_admin_header, every callback
 * on those hooks is checked. Callbacks from hidden sources are swapped for a
 * wrapper that still runs them, so any side effects still happen, but catches
 * what they print and sends it to the log instead of the screen.
 *
 * @package SJK_Notice_Control
 */

defined( 'ABSPATH' ) || exit;

/**
 * Notice interception.
 */
class SJK_NC_Filter {

	/**
	 * Hooks that print notices.
	 *
	 * @var string[]
	 */
	const HOOKS = array( 'admin_notices', 'network_admin_notices', 'user_admin_notices', 'all_admin_notices' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'in_admin_header', array( __CLASS__, 'wrap_callbacks' ), PHP_INT_MAX );
	}

	/**
	 * Swaps hidden callbacks for capturing wrappers.
	 */
	public static function wrap_callbacks() {
		global $wp_filter;

		if ( ! SJK_NC_Settings::applies_to_current_user() ) {
			return;
		}

		foreach ( self::HOOKS as $hook ) {
			if ( empty( $wp_filter[ $hook ] ) || ! ( $wp_filter[ $hook ] instanceof WP_Hook ) ) {
				continue;
			}

			// Work on a copy so changes don't affect this loop.
			$by_priority = $wp_filter[ $hook ]->callbacks;

			foreach ( $by_priority as $priority => $items ) {
				foreach ( $items as $item ) {
					$callback  = $item['function'];
					$source_id = SJK_NC_Sources::id_for_callback( $callback );

					if ( SJK_NC_Settings::is_shown( $source_id ) ) {
						continue;
					}

					remove_action( $hook, $callback, $priority );
					add_action( $hook, self::wrapper( $callback, $source_id, $hook ), $priority, $item['accepted_args'] );
				}
			}
		}
	}

	/**
	 * Builds a wrapper that runs a callback and captures its output.
	 *
	 * @param callable $callback  Original callback.
	 * @param string   $source_id Source ID.
	 * @param string   $hook      Hook name.
	 * @return Closure
	 */
	private static function wrapper( $callback, $source_id, $hook ) {
		return static function () use ( $callback, $source_id, $hook ) {
			$args  = func_get_args();
			$level = ob_get_level();
			$html  = '';

			ob_start();
			try {
				call_user_func_array( $callback, $args );
			} finally {
				// Close our buffer and any the callback left open.
				while ( ob_get_level() > $level ) {
					$html = ob_get_clean() . $html;
				}
			}

			SJK_NC_Log::record( $source_id, $html, $hook );
		};
	}
}
