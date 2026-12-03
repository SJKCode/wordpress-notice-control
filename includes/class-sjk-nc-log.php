<?php
/**
 * Keeps a record of hidden notices so they can be reviewed later.
 *
 * Stored in the sjk_nc_log option (not autoloaded) as
 * key => array( source, text, hook, screen, first, last ).
 * Only the text is kept, never the HTML, so nothing from a notice runs
 * when the log is displayed.
 *
 * @package SJK_Notice_Control
 */

defined( 'ABSPATH' ) || exit;

/**
 * Hidden notice log.
 */
class SJK_NC_Log {

	const OPTION      = 'sjk_nc_log';
	const MAX_ENTRIES = 100;
	const MAX_AGE     = 30 * DAY_IN_SECONDS;
	const REFRESH     = 10 * MINUTE_IN_SECONDS;
	const TEXT_LENGTH = 600;

	/**
	 * Notices hidden during this request, waiting to be saved.
	 *
	 * @var array
	 */
	private static $pending = array();

	/**
	 * Records the output of a hidden notice callback.
	 *
	 * @param string $source_id Source ID.
	 * @param string $html      What the callback printed.
	 * @param string $hook      Hook it was attached to.
	 */
	public static function record( $source_id, $html, $hook ) {
		if ( '' === trim( (string) $html ) ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		// Don't log from the Notice Control screen itself, otherwise clearing the
		// log refills it on the very next page load.
		if ( $screen && 'settings_page_' . SJK_NC_Admin_Page::SLUG === $screen->id ) {
			return;
		}

		$text = self::to_text( $html );

		if ( '' === $text ) {
			// No readable text. Log it only if it shows something (an image banner,
			// say), not if it was just a script or style tag.
			if ( ! preg_match( '/<(img|iframe|svg|video|picture)\b/i', $html ) ) {
				return;
			}
			$text = __( '(No text: probably an image or banner.)', 'sjk-notice-control' );
			$key  = md5( $source_id . '|no-text|' . $hook );
		} else {
			// Digits change between page loads (counts, dates), so ignore them when
			// deciding whether two notices are the same one.
			$key = md5( $source_id . '|' . preg_replace( '/\d+/', '#', $text ) );
		}

		if ( empty( self::$pending ) ) {
			add_action( 'shutdown', array( __CLASS__, 'save' ) );
		}

		self::$pending[ $key ] = array(
			'source' => $source_id,
			'text'   => function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::TEXT_LENGTH ) : substr( $text, 0, self::TEXT_LENGTH ),
			'hook'   => $hook,
			'screen' => $screen ? $screen->id : '',
		);
	}

	/**
	 * How many notices were hidden during this request.
	 *
	 * @return int
	 */
	public static function hidden_this_request() {
		return count( self::$pending );
	}

	/**
	 * Saves pending entries at the end of the request.
	 *
	 * To avoid a database write on every dashboard page, an entry that is
	 * already logged is only touched again once it is ten minutes old.
	 */
	public static function save() {
		if ( empty( self::$pending ) ) {
			return;
		}

		$log     = self::all();
		$now     = time();
		$changed = false;

		foreach ( self::$pending as $key => $entry ) {
			if ( isset( $log[ $key ] ) ) {
				if ( $now - (int) $log[ $key ]['last'] < self::REFRESH ) {
					continue;
				}
				$log[ $key ]['last']   = $now;
				$log[ $key ]['text']   = $entry['text'];
				$log[ $key ]['screen'] = $entry['screen'];
			} else {
				$entry['first'] = $now;
				$entry['last']  = $now;
				$log[ $key ]    = $entry;
			}
			$changed = true;
		}

		self::$pending = array();

		if ( $changed ) {
			self::write( $log );
		}
	}

	/**
	 * All log entries, newest first, with old ones dropped.
	 *
	 * @return array
	 */
	public static function all() {
		$log = get_option( self::OPTION, array() );
		if ( ! is_array( $log ) ) {
			return array();
		}

		$cutoff = time() - self::MAX_AGE;
		foreach ( $log as $key => $entry ) {
			if ( ! is_array( $entry ) || empty( $entry['last'] ) || (int) $entry['last'] < $cutoff ) {
				unset( $log[ $key ] );
			}
		}

		uasort(
			$log,
			function ( $a, $b ) {
				return (int) $b['last'] - (int) $a['last'];
			}
		);

		return $log;
	}

	/**
	 * Number of logged notices per source.
	 *
	 * @return array Source ID => count.
	 */
	public static function counts() {
		$counts = array();
		foreach ( self::all() as $entry ) {
			$id            = $entry['source'];
			$counts[ $id ] = isset( $counts[ $id ] ) ? $counts[ $id ] + 1 : 1;
		}
		return $counts;
	}

	/**
	 * Removes entries for the given sources.
	 *
	 * @param string[] $source_ids Source IDs.
	 */
	public static function forget_sources( $source_ids ) {
		if ( empty( $source_ids ) ) {
			return;
		}
		$log = self::all();
		$before = count( $log );
		foreach ( $log as $key => $entry ) {
			if ( in_array( $entry['source'], $source_ids, true ) ) {
				unset( $log[ $key ] );
			}
		}
		if ( count( $log ) !== $before ) {
			self::write( $log );
		}
	}

	/**
	 * Deletes the whole log.
	 */
	public static function clear() {
		delete_option( self::OPTION );
	}

	/**
	 * Writes the log, keeping only the newest entries.
	 *
	 * @param array $log Entries, newest first.
	 */
	private static function write( $log ) {
		uasort(
			$log,
			function ( $a, $b ) {
				return (int) $b['last'] - (int) $a['last'];
			}
		);
		$log = array_slice( $log, 0, self::MAX_ENTRIES, true );
		update_option( self::OPTION, $log, false );
	}

	/**
	 * Plain text from notice HTML.
	 *
	 * @param string $html HTML.
	 * @return string
	 */
	private static function to_text( $html ) {
		$text = wp_strip_all_tags( $html );
		$text = html_entity_decode( $text, ENT_QUOTES, get_bloginfo( 'charset' ) );
		$text = preg_replace( '/\s+/u', ' ', $text );
		return trim( (string) $text );
	}
}
