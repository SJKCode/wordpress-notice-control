<?php
/**
 * Stores and reads the allowlist and options.
 *
 * Saved option (sjk_nc_settings):
 *   default   'hide' or 'show': what happens to a source with no saved choice
 *   scope     'everyone' or 'non_admins'
 *   decisions array of source ID => true (show) or false (hide)
 *
 * @package SJK_Notice_Control
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage and the "should this be shown?" decision.
 */
class SJK_NC_Settings {

	const OPTION = 'sjk_nc_settings';
	const GROUP  = 'sjk_nc';

	/**
	 * Per-request cache.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
		add_action( 'add_option_' . self::OPTION, array( __CLASS__, 'flush' ) );
	}

	/**
	 * Registers the option with the Settings API.
	 */
	public static function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);
	}

	/**
	 * Default settings.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'default'   => 'hide',
			'scope'     => 'everyone',
			'decisions' => array(),
		);
	}

	/**
	 * Current settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = wp_parse_args( is_array( $saved ) ? $saved : array(), self::defaults() );
			if ( ! is_array( self::$cache['decisions'] ) ) {
				self::$cache['decisions'] = array();
			}
		}
		return self::$cache;
	}

	/**
	 * Clears the per-request cache after a save.
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * The allowlist from wp-config.php, if one is set.
	 *
	 * Define SJK_NOTICE_CONTROL_ALLOW as an array (or comma-separated string) of
	 * source IDs. Bare slugs are treated as plugins, so 'wordfence' means
	 * 'plugin:wordfence'.
	 *
	 * @return string[]|null Null when not locked.
	 */
	public static function locked_list() {
		if ( ! defined( 'SJK_NOTICE_CONTROL_ALLOW' ) ) {
			return null;
		}

		$raw = SJK_NOTICE_CONTROL_ALLOW;
		if ( is_string( $raw ) ) {
			$raw = explode( ',', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$list = array();
		foreach ( $raw as $item ) {
			$item = trim( (string) $item );
			if ( '' === $item ) {
				continue;
			}
			if ( 'core' !== $item && 'other' !== $item && false === strpos( $item, ':' ) ) {
				$item = 'plugin:' . $item;
			}
			$list[] = $item;
		}
		return $list;
	}

	/**
	 * Whether notices from a source should be shown.
	 *
	 * @param string $id Source ID.
	 * @return bool
	 */
	public static function is_shown( $id ) {
		if ( 'core' === $id ) {
			return true;
		}

		$locked = self::locked_list();
		if ( null !== $locked ) {
			$shown = in_array( $id, $locked, true );
		} else {
			$settings = self::get();
			if ( array_key_exists( $id, $settings['decisions'] ) ) {
				$shown = (bool) $settings['decisions'][ $id ];
			} elseif ( 'other' === $id ) {
				// Unidentified notices stay visible until someone chooses otherwise.
				$shown = true;
			} else {
				$shown = ( 'show' === $settings['default'] );
			}
		}

		/**
		 * Filters whether notices from a source are shown.
		 *
		 * @param bool   $shown Whether the notices are shown.
		 * @param string $id    Source ID, e.g. plugin:wordfence.
		 */
		return (bool) apply_filters( 'sjk_nc_show_notices', $shown, $id );
	}

	/**
	 * Whether a source has a saved choice yet.
	 *
	 * @param string $id Source ID.
	 * @return bool
	 */
	public static function has_decision( $id ) {
		$settings = self::get();
		return array_key_exists( $id, $settings['decisions'] );
	}

	/**
	 * Whether hiding applies to the current user.
	 *
	 * @return bool
	 */
	public static function applies_to_current_user() {
		$settings = self::get();
		$applies  = ! ( 'non_admins' === $settings['scope'] && current_user_can( 'manage_options' ) );

		/**
		 * Filters whether notice hiding applies to the current user.
		 *
		 * @param bool $applies Whether notices are filtered for this user.
		 */
		return (bool) apply_filters( 'sjk_nc_applies_to_user', $applies );
	}

	/**
	 * Cleans the submitted form.
	 *
	 * The form sends "known" (every source ID listed on the page) and "show"
	 * (the ticked ones). Unticked boxes aren't submitted, so "known" is how we
	 * tell an unticked box from a source that wasn't on the page.
	 *
	 * WordPress can run this twice on the first save, the second time on
	 * already-cleaned data, so that case is handled too.
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input = is_array( $input ) ? $input : array();
		$old   = self::get();
		$out   = self::defaults();

		// A field missing from the form (hidden in locked mode) keeps its saved value.
		$out['default'] = isset( $input['default'] ) ? ( 'show' === $input['default'] ? 'show' : 'hide' ) : $old['default'];
		$out['scope']   = isset( $input['scope'] ) ? ( 'non_admins' === $input['scope'] ? 'non_admins' : 'everyone' ) : $old['scope'];

		if ( isset( $input['known'] ) ) {
			$valid = array_keys( SJK_NC_Sources::all() );
			$known = array_map( 'sanitize_text_field', (array) $input['known'] );
			$show  = isset( $input['show'] ) ? array_map( 'sanitize_text_field', (array) $input['show'] ) : array();

			// Only keep sources that still exist, which also tidies up deleted plugins.
			foreach ( $known as $id ) {
				if ( 'core' === $id || ! in_array( $id, $valid, true ) ) {
					continue;
				}
				$out['decisions'][ $id ] = in_array( $id, $show, true );
			}

			// Notices from sources now shown will appear normally, so drop their log entries.
			SJK_NC_Log::forget_sources( array_keys( array_filter( $out['decisions'] ) ) );
		} elseif ( isset( $input['decisions'] ) && is_array( $input['decisions'] ) ) {
			// Already cleaned (second pass on first save).
			foreach ( $input['decisions'] as $id => $value ) {
				$out['decisions'][ sanitize_text_field( $id ) ] = (bool) $value;
			}
		} else {
			// Tickboxes weren't on the form (locked by wp-config.php): keep what was saved.
			$out['decisions'] = $old['decisions'];
		}

		return $out;
	}
}
