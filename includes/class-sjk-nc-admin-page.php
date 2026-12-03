<?php
/**
 * Settings → Notice Control.
 *
 * @package SJK_Notice_Control
 */

defined( 'ABSPATH' ) || exit;

/**
 * The settings screen, its menu entry and the footer counter.
 */
class SJK_NC_Admin_Page {

	const SLUG = 'sjk-notice-control';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_sjk_nc_clear_log', array( __CLASS__, 'clear_log' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SJK_NC_FILE ), array( __CLASS__, 'action_links' ) );
		add_filter( 'admin_footer_text', array( __CLASS__, 'footer_text' ), PHP_INT_MAX );
	}

	/**
	 * URL of the settings page.
	 *
	 * @param string $fragment Optional #fragment without the hash.
	 * @return string
	 */
	public static function url( $fragment = '' ) {
		$url = admin_url( 'options-general.php?page=' . self::SLUG );
		return $fragment ? $url . '#' . $fragment : $url;
	}

	/**
	 * Adds the page under Settings.
	 */
	public static function menu() {
		add_options_page(
			__( 'Notice Control', 'sjk-notice-control' ),
			__( 'Notice Control', 'sjk-notice-control' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Adds a Settings link on the Plugins screen.
	 *
	 * @param string[] $links Links.
	 * @return string[]
	 */
	public static function action_links( $links ) {
		array_unshift(
			$links,
			sprintf( '<a href="%s">%s</a>', esc_url( self::url() ), esc_html__( 'Settings', 'sjk-notice-control' ) )
		);
		return $links;
	}

	/**
	 * Says in the footer how many notices were hidden on this page.
	 *
	 * @param string $text Footer text.
	 * @return string
	 */
	public static function footer_text( $text ) {
		$count = SJK_NC_Log::hidden_this_request();
		if ( ! $count || ! current_user_can( 'manage_options' ) ) {
			return $text;
		}

		$note = sprintf(
			/* translators: %d: number of notices. */
			_n( '%d notice hidden on this page.', '%d notices hidden on this page.', $count, 'sjk-notice-control' ),
			$count
		);

		return trim( $text . ' <span class="sjk-nc-footer">' . esc_html( $note ) . ' <a href="' . esc_url( self::url( 'sjk-nc-hidden' ) ) . '">' . esc_html__( 'Review', 'sjk-notice-control' ) . '</a></span>' );
	}

	/**
	 * Handles the "Clear log" button.
	 */
	public static function clear_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'sjk-notice-control' ), 403 );
		}
		check_admin_referer( 'sjk_nc_clear_log' );
		SJK_NC_Log::clear();
		wp_safe_redirect( add_query_arg( 'sjk-nc-cleared', '1', self::url( 'sjk-nc-hidden' ) ) );
		exit;
	}

	/**
	 * Renders the page.
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = SJK_NC_Settings::get();
		$sources  = SJK_NC_Sources::all();
		$counts   = SJK_NC_Log::counts();
		$log      = SJK_NC_Log::all();
		$locked   = SJK_NC_Settings::locked_list();
		?>
		<div class="wrap sjk-nc">
			<h1><?php esc_html_e( 'Notice Control', 'sjk-notice-control' ); ?></h1>
			<hr class="wp-header-end">

			<style>
				.sjk-nc .sjk-nc-sources { max-width: 960px; }
				.sjk-nc .sjk-nc-sources .check-column { width: 4em; padding-left: 12px; }
				.sjk-nc .sjk-nc-badge { display: inline-block; margin-left: 6px; padding: 0 6px; border-radius: 3px; background: #dba617; color: #fff; font-size: 11px; line-height: 18px; vertical-align: middle; }
				.sjk-nc .sjk-nc-id { color: #646970; font-family: Consolas, Monaco, monospace; font-size: 12px; }
				.sjk-nc .sjk-nc-log { max-width: 960px; }
				.sjk-nc .sjk-nc-log td.sjk-nc-text { white-space: pre-wrap; }
				.sjk-nc .sjk-nc-muted { color: #646970; }
			</style>

			<p>
				<?php esc_html_e( 'Untick a source to hide its admin notices: upgrade nags, banners, review requests and the rest. Hidden notices aren\'t thrown away. Their text is listed under Hidden notices at the bottom of this page for 30 days, so you can still spot a warning that matters. WordPress\'s own notices are always shown.', 'sjk-notice-control' ); ?>
			</p>

			<?php if ( null !== $locked ) : ?>
				<div class="notice notice-info inline">
					<p>
						<?php
						printf(
							/* translators: %s: constant name. */
							esc_html__( 'The list below is set by %s in wp-config.php, so the tickboxes can\'t be changed here.', 'sjk-notice-control' ),
							'<code>SJK_NOTICE_CONTROL_ALLOW</code>'
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( SJK_NC_Settings::GROUP ); ?>

				<h2><?php esc_html_e( 'Sources', 'sjk-notice-control' ); ?></h2>
				<table class="widefat striped sjk-nc-sources">
					<thead>
						<tr>
							<th scope="col" class="check-column"><?php esc_html_e( 'Show', 'sjk-notice-control' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Source', 'sjk-notice-control' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Type', 'sjk-notice-control' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Hidden notices', 'sjk-notice-control' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $sources as $source ) : ?>
							<?php
							$id       = $source['id'];
							$shown    = SJK_NC_Settings::is_shown( $id );
							$disabled = ( 'core' === $id || null !== $locked );
							$is_new   = ( 'core' !== $id && null === $locked && ! SJK_NC_Settings::has_decision( $id ) );
							$count    = isset( $counts[ $id ] ) ? $counts[ $id ] : 0;
							$field_id = 'sjk-nc-' . md5( $id );
							?>
							<tr>
								<th scope="row" class="check-column">
									<?php if ( ! $disabled ) : ?>
										<input type="hidden" name="<?php echo esc_attr( SJK_NC_Settings::OPTION ); ?>[known][]" value="<?php echo esc_attr( $id ); ?>">
									<?php endif; ?>
									<input type="checkbox"
										id="<?php echo esc_attr( $field_id ); ?>"
										name="<?php echo esc_attr( SJK_NC_Settings::OPTION ); ?>[show][]"
										value="<?php echo esc_attr( $id ); ?>"
										<?php checked( $shown ); ?>
										<?php disabled( $disabled ); ?>>
								</th>
								<td>
									<label for="<?php echo esc_attr( $field_id ); ?>"><strong><?php echo esc_html( $source['label'] ); ?></strong></label>
									<?php if ( $is_new ) : ?>
										<span class="sjk-nc-badge"><?php esc_html_e( 'New', 'sjk-notice-control' ); ?></span>
									<?php endif; ?>
									<br><span class="sjk-nc-id"><?php echo esc_html( $id ); ?></span>
								</td>
								<td><?php echo esc_html( $source['status'] ); ?></td>
								<td>
									<?php if ( $count ) : ?>
										<a href="#sjk-nc-hidden"><?php echo esc_html( number_format_i18n( $count ) ); ?></a>
									<?php else : ?>
										<span class="sjk-nc-muted">0</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Options', 'sjk-notice-control' ); ?></h2>
				<table class="form-table" role="presentation">
					<?php if ( null === $locked ) : // The wp-config.php list decides everything when set. ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'New plugins', 'sjk-notice-control' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'New plugins', 'sjk-notice-control' ); ?></legend>
								<label>
									<input type="radio" name="<?php echo esc_attr( SJK_NC_Settings::OPTION ); ?>[default]" value="hide" <?php checked( 'hide', $settings['default'] ); ?>>
									<?php esc_html_e( 'Hide their notices until I tick them (recommended)', 'sjk-notice-control' ); ?>
								</label><br>
								<label>
									<input type="radio" name="<?php echo esc_attr( SJK_NC_Settings::OPTION ); ?>[default]" value="show" <?php checked( 'show', $settings['default'] ); ?>>
									<?php esc_html_e( 'Show their notices until I untick them', 'sjk-notice-control' ); ?>
								</label>
								<p class="description"><?php esc_html_e( 'Applies to plugins and themes installed after your last save. They appear in the list above marked New.', 'sjk-notice-control' ); ?></p>
							</fieldset>
						</td>
					</tr>
					<?php endif; ?>
					<tr>
						<th scope="row"><?php esc_html_e( 'Hide notices for', 'sjk-notice-control' ); ?></th>
						<td>
							<fieldset>
								<legend class="screen-reader-text"><?php esc_html_e( 'Hide notices for', 'sjk-notice-control' ); ?></legend>
								<label>
									<input type="radio" name="<?php echo esc_attr( SJK_NC_Settings::OPTION ); ?>[scope]" value="everyone" <?php checked( 'everyone', $settings['scope'] ); ?>>
									<?php esc_html_e( 'Everyone', 'sjk-notice-control' ); ?>
								</label><br>
								<label>
									<input type="radio" name="<?php echo esc_attr( SJK_NC_Settings::OPTION ); ?>[scope]" value="non_admins" <?php checked( 'non_admins', $settings['scope'] ); ?>>
									<?php esc_html_e( 'Everyone except administrators (administrators see every notice)', 'sjk-notice-control' ); ?>
								</label>
							</fieldset>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>

			<h2 id="sjk-nc-hidden"><?php esc_html_e( 'Hidden notices', 'sjk-notice-control' ); ?></h2>

			<?php if ( isset( $_GET['sjk-nc-cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'Log cleared.', 'sjk-notice-control' ); ?></p></div>
			<?php endif; ?>

			<?php if ( empty( $log ) ) : ?>
				<p class="sjk-nc-muted"><?php esc_html_e( 'Nothing hidden in the last 30 days.', 'sjk-notice-control' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'Text of notices hidden in the last 30 days, newest first. To see a source\'s notices in the dashboard again, tick it above.', 'sjk-notice-control' ); ?></p>
				<table class="widefat striped sjk-nc-log">
					<thead>
						<tr>
							<th scope="col"><?php esc_html_e( 'Source', 'sjk-notice-control' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Notice', 'sjk-notice-control' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Last seen', 'sjk-notice-control' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $log as $entry ) : ?>
							<tr>
								<td><?php echo esc_html( SJK_NC_Sources::label( $entry['source'] ) ); ?></td>
								<td class="sjk-nc-text"><?php echo esc_html( $entry['text'] ); ?></td>
								<td>
									<?php
									printf(
										/* translators: %s: time difference, e.g. "5 mins". */
										esc_html__( '%s ago', 'sjk-notice-control' ),
										esc_html( human_time_diff( (int) $entry['last'] ) )
									);
									if ( ! empty( $entry['screen'] ) ) {
										echo '<br><span class="sjk-nc-id">' . esc_html( $entry['screen'] ) . '</span>';
									}
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="sjk_nc_clear_log">
					<?php wp_nonce_field( 'sjk_nc_clear_log' ); ?>
					<?php submit_button( __( 'Clear log', 'sjk-notice-control' ), 'secondary', 'submit', false ); ?>
				</form>
			<?php endif; ?>
		</div>
		<?php
	}
}
