<?php
/**
 * Works out where a notice came from, and lists every source on the site.
 *
 * Source IDs:
 *   core              WordPress itself (always shown)
 *   plugin:<folder>   a normal plugin, e.g. plugin:wordfence
 *   plugin:<file.php> a single-file plugin, e.g. plugin:hello.php
 *   mu:<name>         a must-use plugin file or folder
 *   theme:<folder>    the active theme or its parent
 *   other             anything that can't be traced to one of the above
 *
 * @package SJK_Notice_Control
 */

defined( 'ABSPATH' ) || exit;

/**
 * Callback and file to source mapping.
 */
class SJK_NC_Sources {

	/**
	 * Cache of file path to source ID.
	 *
	 * @var array
	 */
	private static $file_cache = array();

	/**
	 * Cache of the full source list.
	 *
	 * @var array|null
	 */
	private static $all = null;

	/**
	 * Returns the source ID for a hook callback.
	 *
	 * @param callable $callback Callback as stored by WP_Hook.
	 * @return string
	 */
	public static function id_for_callback( $callback ) {
		return self::id_for_file( self::file_for_callback( $callback ) );
	}

	/**
	 * Finds the file a callback was defined in.
	 *
	 * For object methods the object's own class file is used rather than the
	 * file of the method, because a plugin's class often extends a library class
	 * and the plugin is the better answer.
	 *
	 * @param callable $callback Callback.
	 * @return string Normalised path, or an empty string when unknown.
	 */
	public static function file_for_callback( $callback ) {
		$file = false;

		try {
			if ( $callback instanceof Closure ) {
				$file = ( new ReflectionFunction( $callback ) )->getFileName();
			} elseif ( is_string( $callback ) ) {
				if ( false !== strpos( $callback, '::' ) ) {
					list( $class ) = explode( '::', $callback, 2 );
					$file          = ( new ReflectionClass( $class ) )->getFileName();
				} else {
					$file = ( new ReflectionFunction( $callback ) )->getFileName();
				}
			} elseif ( is_array( $callback ) && isset( $callback[0] ) ) {
				$file = ( new ReflectionClass( $callback[0] ) )->getFileName();
			} elseif ( is_object( $callback ) ) {
				$file = ( new ReflectionClass( $callback ) )->getFileName();
			}
		} catch ( ReflectionException $e ) {
			$file = false;
		}

		return $file ? wp_normalize_path( $file ) : '';
	}

	/**
	 * Maps a file path to a source ID.
	 *
	 * @param string $file Normalised file path.
	 * @return string
	 */
	public static function id_for_file( $file ) {
		if ( '' === $file ) {
			return 'other';
		}
		if ( isset( self::$file_cache[ $file ] ) ) {
			return self::$file_cache[ $file ];
		}

		$id = self::resolve_file( self::unresolve_symlinks( $file ) );

		self::$file_cache[ $file ] = $id;
		return $id;
	}

	/**
	 * Turns a symlinked plugin's real path back into its path inside the
	 * plugins folder, the same way plugin_basename() does.
	 *
	 * @param string $file Normalised file path.
	 * @return string
	 */
	private static function unresolve_symlinks( $file ) {
		global $wp_plugin_paths;

		if ( empty( $wp_plugin_paths ) || ! is_array( $wp_plugin_paths ) ) {
			return $file;
		}

		$paths = $wp_plugin_paths;
		arsort( $paths );
		foreach ( $paths as $dir => $realdir ) {
			if ( 0 === strpos( $file, $realdir . '/' ) ) {
				return $dir . substr( $file, strlen( $realdir ) );
			}
		}
		return $file;
	}

	/**
	 * Works out the source ID for a path.
	 *
	 * @param string $file Normalised file path.
	 * @return string
	 */
	private static function resolve_file( $file ) {
		foreach ( self::dir_variants( WPMU_PLUGIN_DIR ) as $dir ) {
			$rel = self::relative_to( $file, $dir );
			if ( null !== $rel ) {
				return 'mu:' . self::first_segment( $rel );
			}
		}

		foreach ( self::dir_variants( WP_PLUGIN_DIR ) as $dir ) {
			$rel = self::relative_to( $file, $dir );
			if ( null !== $rel ) {
				return 'plugin:' . self::first_segment( $rel );
			}
		}

		$theme_dirs = array_unique( array( get_stylesheet_directory(), get_template_directory() ) );
		foreach ( $theme_dirs as $theme_dir ) {
			foreach ( self::dir_variants( $theme_dir ) as $dir ) {
				if ( null !== self::relative_to( $file, $dir ) ) {
					return 'theme:' . basename( $dir );
				}
			}
		}

		// Core is wp-admin and wp-includes only. Files in the WordPress root
		// (wp-config.php and friends) can hold anyone's code, so they're "other".
		foreach ( self::dir_variants( ABSPATH ) as $root ) {
			$rel = self::relative_to( $file, $root );
			if ( null !== $rel && ( 0 === strpos( $rel, 'wp-admin/' ) || 0 === strpos( $rel, WPINC . '/' ) ) ) {
				return 'core';
			}
		}

		return 'other';
	}

	/**
	 * Returns a folder path as given and as resolved, without trailing slashes.
	 *
	 * @param string $dir Folder path.
	 * @return string[]
	 */
	private static function dir_variants( $dir ) {
		$variants = array( untrailingslashit( wp_normalize_path( $dir ) ) );
		$real     = realpath( $dir );
		if ( $real ) {
			$variants[] = untrailingslashit( wp_normalize_path( $real ) );
		}
		return array_unique( $variants );
	}

	/**
	 * Returns the part of $file inside $dir, or null if it isn't inside.
	 *
	 * @param string $file File path.
	 * @param string $dir  Folder path without a trailing slash.
	 * @return string|null
	 */
	private static function relative_to( $file, $dir ) {
		$prefix = $dir . '/';
		if ( 0 === strpos( $file, $prefix ) ) {
			return substr( $file, strlen( $prefix ) );
		}
		return null;
	}

	/**
	 * First folder of a relative path, or the file name when there is no folder.
	 *
	 * @param string $rel Relative path.
	 * @return string
	 */
	private static function first_segment( $rel ) {
		$parts = explode( '/', $rel );
		return $parts[0];
	}

	/**
	 * Lists every source that can show notices on this site.
	 *
	 * Each item: id, label, type (core, plugin, mu, theme, other), status.
	 *
	 * @return array[]
	 */
	public static function all() {
		if ( null !== self::$all ) {
			return self::$all;
		}

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$sources = array();

		$sources['core'] = array(
			'id'     => 'core',
			'label'  => __( 'WordPress', 'sjk-notice-control' ),
			'type'   => 'core',
			'status' => __( 'Always shown', 'sjk-notice-control' ),
		);

		// Normal plugins, active ones first.
		$own     = plugin_basename( SJK_NC_FILE );
		$plugins = array();
		foreach ( get_plugins() as $file => $data ) {
			if ( $file === $own ) {
				continue;
			}
			$id     = 'plugin:' . self::first_segment( $file );
			$active = is_plugin_active( $file ) || ( is_multisite() && is_plugin_active_for_network( $file ) );
			$label  = ! empty( $data['Name'] ) ? $data['Name'] : $file;

			if ( isset( $plugins[ $id ] ) ) {
				// Two plugin files in one folder share one source.
				$plugins[ $id ]['label'] .= ', ' . $label;
				$plugins[ $id ]['active'] = $plugins[ $id ]['active'] || $active;
				continue;
			}
			$plugins[ $id ] = array(
				'id'     => $id,
				'label'  => $label,
				'type'   => 'plugin',
				'active' => $active,
			);
		}
		uasort(
			$plugins,
			function ( $a, $b ) {
				if ( $a['active'] !== $b['active'] ) {
					return $a['active'] ? -1 : 1;
				}
				return strcasecmp( $a['label'], $b['label'] );
			}
		);
		foreach ( $plugins as $id => $plugin ) {
			$plugin['status'] = $plugin['active'] ? __( 'Active plugin', 'sjk-notice-control' ) : __( 'Inactive plugin', 'sjk-notice-control' );
			unset( $plugin['active'] );
			$sources[ $id ] = $plugin;
		}

		// Must-use plugins: top-level files and folders.
		if ( is_dir( WPMU_PLUGIN_DIR ) ) {
			$mu_names = array();
			foreach ( get_mu_plugins() as $file => $data ) {
				$mu_names[ $file ] = ! empty( $data['Name'] ) ? $data['Name'] : $file;
			}
			$entries = scandir( WPMU_PLUGIN_DIR );
			foreach ( (array) $entries as $entry ) {
				if ( '.' === $entry[0] ) {
					continue;
				}
				$path   = WPMU_PLUGIN_DIR . '/' . $entry;
				$is_php = is_file( $path ) && '.php' === substr( $entry, -4 );
				if ( ! $is_php && ! is_dir( $path ) ) {
					continue;
				}
				$id             = 'mu:' . $entry;
				$sources[ $id ] = array(
					'id'     => $id,
					'label'  => isset( $mu_names[ $entry ] ) ? $mu_names[ $entry ] : $entry,
					'type'   => 'mu',
					'status' => __( 'Must-use plugin', 'sjk-notice-control' ),
				);
			}
		}

		// Active theme and its parent.
		$theme = wp_get_theme();
		$id    = 'theme:' . $theme->get_stylesheet();

		$sources[ $id ] = array(
			'id'     => $id,
			'label'  => $theme->get( 'Name' ),
			'type'   => 'theme',
			'status' => __( 'Active theme', 'sjk-notice-control' ),
		);
		if ( $theme->parent() ) {
			$parent         = $theme->parent();
			$id             = 'theme:' . $parent->get_stylesheet();
			$sources[ $id ] = array(
				'id'     => $id,
				'label'  => $parent->get( 'Name' ),
				'type'   => 'theme',
				'status' => __( 'Parent theme', 'sjk-notice-control' ),
			);
		}

		$sources['other'] = array(
			'id'     => 'other',
			'label'  => __( 'Unidentified', 'sjk-notice-control' ),
			'type'   => 'other',
			'status' => __( 'Drop-ins, shared libraries and anything that can\'t be traced', 'sjk-notice-control' ),
		);

		self::$all = $sources;
		return $sources;
	}

	/**
	 * Human label for a source ID, falling back to the ID itself.
	 *
	 * @param string $id Source ID.
	 * @return string
	 */
	public static function label( $id ) {
		$all = self::all();
		return isset( $all[ $id ] ) ? $all[ $id ]['label'] : $id;
	}
}
