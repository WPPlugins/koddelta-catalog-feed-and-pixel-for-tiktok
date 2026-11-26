<?php
/**
 * Settings page (WooCommerce > TikTok) and admin-post actions.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings storage, sanitising and the admin screen.
 */
class KDTT_Settings {

	const OPTION = 'kdtt_settings';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'admin_post_kdtt_generate', array( __CLASS__, 'handle_generate' ) );
		add_action( 'admin_post_kdtt_new_key', array( __CLASS__, 'handle_new_key' ) );
		add_action( 'admin_post_kdtt_test_event', array( __CLASS__, 'handle_test_event' ) );
	}

	/**
	 * Returns the feed key, creating it once.
	 *
	 * @return string
	 */
	public static function ensure_key() {
		$key = (string) kdtt_get_setting( 'feed_key' );
		if ( '' === $key ) {
			$key             = wp_generate_password( 20, false, false );
			$all             = (array) get_option( self::OPTION, array() );
			$all['feed_key'] = $key;
			update_option( self::OPTION, $all, true );
		}
		return $key;
	}

	/**
	 * Cleans the submitted settings array.
	 *
	 * @param mixed $in Raw input.
	 * @return array
	 */
	public static function sanitize( $in ) {
		$in  = is_array( $in ) ? $in : array();
		$old = wp_parse_args( (array) get_option( self::OPTION, array() ), kdtt_default_settings() );
		$out = $old;

		$out['pixel_code']           = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', isset( $in['pixel_code'] ) ? sanitize_text_field( wp_unslash( $in['pixel_code'] ) ) : '' ) );
		$out['feed_enabled']         = empty( $in['feed_enabled'] ) ? 0 : 1;
		$out['feed_schedule']        = ( isset( $in['feed_schedule'] ) && 'hourly' === $in['feed_schedule'] ) ? 'hourly' : 'daily';
		$out['include_out_of_stock'] = empty( $in['include_out_of_stock'] ) ? 0 : 1;
		$out['brand_source']         = ( isset( $in['brand_source'] ) && in_array( $in['brand_source'], array( 'auto', 'product_brand', 'pa_brand' ), true ) ) ? $in['brand_source'] : 'auto';
		$out['default_brand']        = isset( $in['default_brand'] ) ? sanitize_text_field( wp_unslash( $in['default_brand'] ) ) : '';
		$out['events_enabled']       = empty( $in['events_enabled'] ) ? 0 : 1;
		$out['test_event_code']      = isset( $in['test_event_code'] ) ? preg_replace( '/[^A-Za-z0-9_-]/', '', sanitize_text_field( wp_unslash( $in['test_event_code'] ) ) ) : '';
		// An empty token field keeps the stored token (the field is never printed back).
		$token = isset( $in['access_token'] ) ? trim( sanitize_text_field( wp_unslash( $in['access_token'] ) ) ) : '';
		if ( '' !== $token ) {
			$out['access_token'] = $token;
		}
		if ( ! empty( $in['clear_token'] ) ) {
			$out['access_token'] = '';
		}
		if ( kdtt_is_pro() ) {
			$ids                       = isset( $in['exclude_categories'] ) ? array_map( 'absint', (array) $in['exclude_categories'] ) : array();
			$out['exclude_categories'] = array_values( array_filter( $ids ) );
		}
		if ( '' === (string) $out['feed_key'] ) {
			$out['feed_key'] = wp_generate_password( 20, false, false );
		}
		return $out;
	}

	/**
	 * Registers the option.
	 *
	 * @return void
	 */
	public static function register() {
		register_setting(
			'kdtt_group',
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize' ),
				'default'           => kdtt_default_settings(),
			)
		);
	}

	/**
	 * Admin menu entry.
	 *
	 * @return void
	 */
	public static function menu() {
		add_submenu_page( 'woocommerce', __( 'TikTok Catalog & Pixel', 'koddelta-catalog-feed-and-pixel-for-tiktok' ), __( 'TikTok', 'koddelta-catalog-feed-and-pixel-for-tiktok' ), 'manage_woocommerce', 'kdtt', array( __CLASS__, 'render' ) );
	}

	/**
	 * Shared guard for admin-post actions.
	 *
	 * @param string $action Nonce action.
	 * @return void
	 */
	protected static function guard( $action ) {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( $action );
	}

	/**
	 * Redirects back to the settings page.
	 *
	 * @param string $notice Notice code.
	 * @return void
	 */
	protected static function back( $notice ) {
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => 'kdtt',
					'kdtt_notice' => $notice,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * "Generate now".
	 *
	 * @return void
	 */
	public static function handle_generate() {
		self::guard( 'kdtt_generate' );
		delete_transient( KDTT_Feed::LOCK );
		KDTT_Feed::start();
		self::back( 'generating' );
	}

	/**
	 * "New feed key": old URL stops working.
	 *
	 * @return void
	 */
	public static function handle_new_key() {
		self::guard( 'kdtt_new_key' );
		$old = self::ensure_key();
		foreach ( array( KDTT_Feed::feed_path( $old ), KDTT_Feed::tmp_path( $old ) ) as $f ) {
			if ( file_exists( $f ) ) {
				wp_delete_file( $f );
			}
		}
		$all             = (array) get_option( self::OPTION, array() );
		$all['feed_key'] = wp_generate_password( 20, false, false );
		update_option( self::OPTION, $all, true );
		delete_option( KDTT_Feed::STATUS );
		self::back( 'newkey' );
	}

	/**
	 * "Send test event".
	 *
	 * @return void
	 */
	public static function handle_test_event() {
		self::guard( 'kdtt_test_event' );
		$result = KDTT_Events_API::send_test();
		self::back( $result['ok'] ? 'test_ok' : 'test_fail' );
	}

	/**
	 * Notice text for a code.
	 *
	 * @param string $code Notice code.
	 * @return array array( class, text ).
	 */
	public static function notice( $code ) {
		$map = array(
			'generating' => array( 'notice-info', __( 'Feed generation started. It runs in the background; refresh in a minute.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ) ),
			'newkey'     => array( 'notice-success', __( 'New feed URL created. Update it in TikTok Catalog Manager.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ) ),
			'test_ok'    => array( 'notice-success', __( 'TikTok accepted the test event. Check Events Manager > Test events.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ) ),
			'test_fail'  => array( 'notice-error', __( 'TikTok did not accept the test event. See the event log below.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ) ),
		);
		return isset( $map[ $code ] ) ? $map[ $code ] : array();
	}

	/**
	 * Draws the settings page.
	 *
	 * @return void
	 */
	public static function render() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$s      = wp_parse_args( (array) get_option( self::OPTION, array() ), kdtt_default_settings() );
		$key    = self::ensure_key();
		$status = get_option( KDTT_Feed::STATUS );
		$log    = (array) get_option( 'kdtt_events_log', array() );
		$o      = self::OPTION;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$notice = isset( $_GET['kdtt_notice'] ) ? self::notice( sanitize_key( wp_unslash( $_GET['kdtt_notice'] ) ) ) : array();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'TikTok Catalog Feed & Pixel', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Not affiliated with or endorsed by TikTok. No account connection needed: paste your Pixel ID and give TikTok the feed URL.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></p>
			<?php if ( $notice ) : ?>
				<div class="notice <?php echo esc_attr( $notice[0] ); ?>"><p><?php echo esc_html( $notice[1] ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="options.php">
				<?php settings_fields( 'kdtt_group' ); ?>
				<h2><?php esc_html_e( 'Pixel', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="kdtt_pixel_code"><?php esc_html_e( 'Pixel ID', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></label></th>
						<td><input type="text" id="kdtt_pixel_code" class="regular-text" name="<?php echo esc_attr( $o ); ?>[pixel_code]" value="<?php echo esc_attr( $s['pixel_code'] ); ?>" placeholder="C1234567890ABCDEF"><p class="description"><?php esc_html_e( 'TikTok Ads Manager > Events > Web events > your pixel. Leave empty to disable the pixel.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Events API (server side)', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Send Purchase from the server', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[events_enabled]" value="1" <?php checked( $s['events_enabled'], 1 ); ?>> <?php esc_html_e( 'Enable. Needs the Pixel ID and an access token. Sent once per paid order, de-duplicated with the pixel by event_id; only after the visitor consented.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="kdtt_token"><?php esc_html_e( 'Access token', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></label></th>
						<td>
							<input type="password" id="kdtt_token" class="regular-text" autocomplete="new-password" name="<?php echo esc_attr( $o ); ?>[access_token]" value="" placeholder="<?php echo '' !== $s['access_token'] ? esc_attr__( 'Saved (hidden). Type to replace.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ) : ''; ?>">
							<?php if ( '' !== $s['access_token'] ) : ?>
								<label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[clear_token]" value="1"> <?php esc_html_e( 'Remove saved token', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></label>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'Events Manager > your pixel > Settings > Events API > Generate access token.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="kdtt_test_code"><?php esc_html_e( 'Test event code', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></label></th>
						<td><input type="text" id="kdtt_test_code" class="regular-text" name="<?php echo esc_attr( $o ); ?>[test_event_code]" value="<?php echo esc_attr( $s['test_event_code'] ); ?>"><p class="description"><?php esc_html_e( 'Optional. While set, events go to the Test events tab. Clear it for live traffic.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></p></td>
					</tr>
				</table>

				<h2><?php esc_html_e( 'Catalog feed', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Generate the feed', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[feed_enabled]" value="1" <?php checked( $s['feed_enabled'], 1 ); ?>> <?php esc_html_e( 'Enable', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></label>
						<select name="<?php echo esc_attr( $o ); ?>[feed_schedule]"><option value="daily" <?php selected( $s['feed_schedule'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></option><option value="hourly" <?php selected( $s['feed_schedule'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></option></select></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Out-of-stock products', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></th>
						<td><label><input type="checkbox" name="<?php echo esc_attr( $o ); ?>[include_out_of_stock]" value="1" <?php checked( $s['include_out_of_stock'], 1 ); ?>> <?php esc_html_e( 'Include them (marked "out of stock")', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="kdtt_brand_source"><?php esc_html_e( 'Brand', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></label></th>
						<td>
							<select id="kdtt_brand_source" name="<?php echo esc_attr( $o ); ?>[brand_source]">
								<option value="auto" <?php selected( $s['brand_source'], 'auto' ); ?>><?php esc_html_e( 'Automatic (Brands taxonomy, then "brand" attribute)', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></option>
								<option value="product_brand" <?php selected( $s['brand_source'], 'product_brand' ); ?>><?php esc_html_e( 'WooCommerce Brands taxonomy', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></option>
								<option value="pa_brand" <?php selected( $s['brand_source'], 'pa_brand' ); ?>><?php esc_html_e( 'Product attribute "brand"', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></option>
							</select>
							<input type="text" class="regular-text" name="<?php echo esc_attr( $o ); ?>[default_brand]" value="<?php echo esc_attr( $s['default_brand'] ); ?>" placeholder="<?php esc_attr_e( 'Fallback brand (default: site name)', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?>">
						</td>
					</tr>
					<?php if ( kdtt_is_pro() ) : ?>
						<?php do_action( 'kdtt_settings_pro_fields', $s ); ?>
					<?php endif; ?>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php esc_html_e( 'Feed status', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></h2>
			<p>
				<?php esc_html_e( 'Feed URL (paste into TikTok Catalog Manager > Data feed):', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?><br>
				<code><?php echo esc_html( KDTT_Feed::feed_url( $key ) ); ?></code>
			</p>
			<?php if ( is_array( $status ) ) : ?>
				<p>
					<?php
					/* translators: 1: product rows written, 2: seconds, 3: date */
					echo esc_html( sprintf( __( '%1$d rows written in %2$s s on %3$s.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ), (int) $status['count'], $status['duration'], wp_date( 'Y-m-d H:i', (int) $status['time'] ) ) );
					?>
				</p>
				<?php if ( ! empty( $status['skipped'] ) ) : ?>
					<p><strong><?php esc_html_e( 'Skipped products (fix these so TikTok accepts them):', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></strong></p>
					<ul style="list-style:disc;margin-left:20px">
						<?php foreach ( $status['skipped'] as $reason => $n ) : ?>
							<li><?php echo esc_html( KDTT_Feed_Diagnostics::label( $reason ) . ': ' . (int) $n ); ?></li>
						<?php endforeach; ?>
					</ul>
				<?php endif; ?>
			<?php else : ?>
				<p><?php esc_html_e( 'No feed generated yet.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
				<input type="hidden" name="action" value="kdtt_generate">
				<?php wp_nonce_field( 'kdtt_generate' ); ?>
				<?php submit_button( __( 'Generate now', 'koddelta-catalog-feed-and-pixel-for-tiktok' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
				<input type="hidden" name="action" value="kdtt_new_key">
				<?php wp_nonce_field( 'kdtt_new_key' ); ?>
				<?php submit_button( __( 'New feed URL', 'koddelta-catalog-feed-and-pixel-for-tiktok' ), 'secondary', 'submit', false ); ?>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
				<input type="hidden" name="action" value="kdtt_test_event">
				<?php wp_nonce_field( 'kdtt_test_event' ); ?>
				<?php submit_button( __( 'Send test event', 'koddelta-catalog-feed-and-pixel-for-tiktok' ), 'secondary', 'submit', false ); ?>
			</form>

			<h2><?php esc_html_e( 'Events API log (last 20)', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></h2>
			<?php if ( $log ) : ?>
				<table class="widefat striped"><thead><tr><th><?php esc_html_e( 'Time', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></th><th><?php esc_html_e( 'Event', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></th><th><?php esc_html_e( 'Result', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></th></tr></thead><tbody>
				<?php foreach ( array_reverse( $log ) as $l ) : ?>
					<tr><td><?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $l['time'] ) ); ?></td><td><?php echo esc_html( $l['event'] . ' ' . $l['event_id'] ); ?></td><td><?php echo esc_html( $l['result'] ); ?></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php else : ?>
				<p><?php esc_html_e( 'Nothing sent yet.', 'koddelta-catalog-feed-and-pixel-for-tiktok' ); ?></p>
			<?php endif; ?>
			<?php
			if ( class_exists( 'KDTT_Promo' ) ) {
				KDTT_Promo::render();
			}
			?>
		</div>
		<?php
	}
}
