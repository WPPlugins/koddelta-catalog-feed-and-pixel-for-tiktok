<?php
/**
 * Catalog feed: chunked generation (200 products per run), CSV writer, lock, status.
 *
 * @package koddelta-catalog-feed-and-pixel-for-tiktok
 */

defined( 'ABSPATH' ) || exit;

/**
 * Writes uploads/kdtt/feed-<key>.csv in chunks; a half-written file is never published.
 */
class KDTT_Feed {

	const PER_PAGE   = 200;
	const SAMPLE_MAX = 50;
	const HOOK_CHUNK = 'kdtt_feed_chunk';
	const HOOK_START = 'kdtt_feed_start';
	const LOCK       = 'kdtt_feed_lock';
	const PROGRESS   = 'kdtt_feed_progress';
	const STATUS     = 'kdtt_feed_status';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::HOOK_START, array( __CLASS__, 'start' ) );
		add_action( self::HOOK_CHUNK, array( __CLASS__, 'run_chunk' ) );
		add_action( 'update_option_' . KDTT_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
		add_action( 'add_option_' . KDTT_Settings::OPTION, array( __CLASS__, 'reschedule' ) );
	}

	/**
	 * Re-creates the recurring job after a settings change.
	 *
	 * @return void
	 */
	public static function reschedule() {
		wp_clear_scheduled_hook( self::HOOK_START );
		if ( kdtt_get_setting( 'feed_enabled' ) ) {
			wp_schedule_event( time() + 60, 'hourly' === kdtt_get_setting( 'feed_schedule' ) ? 'hourly' : 'daily', self::HOOK_START );
			if ( ! get_option( self::STATUS ) ) {
				self::start();
			}
		}
	}

	/**
	 * Starts a new run (queues page 1).
	 *
	 * @return void
	 */
	public static function start() {
		self::enqueue( 1 );
	}

	/**
	 * Queues one chunk.
	 *
	 * @param int $page Page number.
	 * @return void
	 */
	public static function enqueue( $page ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK_CHUNK, array( (int) $page ), 'kdtt' );
		} else {
			wp_schedule_single_event( time(), self::HOOK_CHUNK, array( (int) $page ) );
		}
	}

	/**
	 * Directory of the feed files (no trailing slash).
	 *
	 * @return string
	 */
	public static function dir() {
		$u = wp_upload_dir();
		return rtrim( $u['basedir'], '/\\' ) . '/kdtt';
	}

	/**
	 * Feed file path for a key.
	 *
	 * @param string $key Feed key.
	 * @return string
	 */
	public static function feed_path( $key ) {
		return self::dir() . '/feed-' . preg_replace( '/[^A-Za-z0-9]/', '', (string) $key ) . '.csv';
	}

	/**
	 * Temporary file path.
	 *
	 * @param string $key Feed key.
	 * @return string
	 */
	public static function tmp_path( $key ) {
		return self::feed_path( $key ) . '.tmp';
	}

	/**
	 * Public feed URL.
	 *
	 * @param string $key Feed key.
	 * @return string
	 */
	public static function feed_url( $key ) {
		$u = wp_upload_dir();
		return rtrim( $u['baseurl'], '/' ) . '/kdtt/feed-' . preg_replace( '/[^A-Za-z0-9]/', '', (string) $key ) . '.csv';
	}

	/**
	 * Creates the directory plus an index.php that blocks listing.
	 *
	 * @return bool
	 */
	public static function ensure_dir() {
		$dir = self::dir();
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		$idx = $dir . '/index.php';
		if ( is_dir( $dir ) && ! file_exists( $idx ) ) {
			file_put_contents( $idx, "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		}
		return is_dir( $dir ) && is_writable( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * One CSV field: quoted when it holds comma, quote or newline.
	 *
	 * @param mixed $v Value.
	 * @return string
	 */
	public static function csv_field( $v ) {
		$v = (string) $v;
		if ( preg_match( '/[",\r\n]/', $v ) ) {
			return '"' . str_replace( '"', '""', $v ) . '"';
		}
		return $v;
	}

	/**
	 * One CSV line in column order.
	 *
	 * @param array $row     Row.
	 * @param array $columns Column order.
	 * @return string
	 */
	public static function csv_line( array $row, array $columns ) {
		$out = array();
		foreach ( $columns as $c ) {
			$out[] = self::csv_field( isset( $row[ $c ] ) ? $row[ $c ] : '' );
		}
		return implode( ',', $out ) . "\n";
	}

	/**
	 * Resets the temp file with a header line.
	 *
	 * @param string $key     Feed key.
	 * @param array  $columns Columns.
	 * @return bool
	 */
	public static function begin( $key, array $columns ) {
		if ( ! self::ensure_dir() ) {
			return false;
		}
		return false !== file_put_contents( self::tmp_path( $key ), implode( ',', $columns ) . "\n", LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Appends rows to the temp file.
	 *
	 * @param string $key     Feed key.
	 * @param array  $rows    Rows.
	 * @param array  $columns Columns.
	 * @return bool
	 */
	public static function append( $key, array $rows, array $columns ) {
		$buf = '';
		foreach ( $rows as $row ) {
			$buf .= self::csv_line( $row, $columns );
		}
		return false !== file_put_contents( self::tmp_path( $key ), $buf, FILE_APPEND | LOCK_EX ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Publishes the temp file.
	 *
	 * @param string $key Feed key.
	 * @return bool
	 */
	public static function finish( $key ) {
		return rename( self::tmp_path( $key ), self::feed_path( $key ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}

	/**
	 * Mapper context.
	 *
	 * @return array
	 */
	public static function ctx() {
		$ctx = array(
			'currency'             => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD',
			'include_out_of_stock' => (bool) kdtt_get_setting( 'include_out_of_stock' ),
			'weight_unit'          => function_exists( 'get_option' ) ? (string) get_option( 'woocommerce_weight_unit', 'kg' ) : 'kg',
			'get_product'          => 'wc_get_product',
			'image_url'            => array( __CLASS__, 'image_url' ),
			'brand'                => array( __CLASS__, 'brand' ),
			'category'             => array( __CLASS__, 'category' ),
			'skip_if'              => static function ( $p ) {
				return (bool) apply_filters( 'kdtt_feed_exclude', false, $p );
			},
		);
		return apply_filters( 'kdtt_feed_ctx', $ctx );
	}

	/**
	 * Full-size URL of an attachment.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string
	 */
	public static function image_url( $attachment_id ) {
		$url = wp_get_attachment_image_url( $attachment_id, 'full' );
		return $url ? (string) $url : '';
	}

	/**
	 * Brand: product_brand taxonomy, then pa_brand attribute, then the default brand setting, then the site name.
	 *
	 * @param object $p Product.
	 * @return string
	 */
	public static function brand( $p ) {
		$source = (string) kdtt_get_setting( 'brand_source' );
		$brand  = '';
		foreach ( array( 'product_brand', 'pa_brand' ) as $tax ) {
			if ( 'auto' !== $source && $tax !== $source ) {
				continue;
			}
			$terms = taxonomy_exists( $tax ) ? get_the_terms( $p->get_id(), $tax ) : array();
			if ( is_array( $terms ) && $terms ) {
				$brand = $terms[0]->name;
				break;
			}
		}
		if ( '' === $brand ) {
			$brand = (string) kdtt_get_setting( 'default_brand' );
		}
		if ( '' === $brand ) {
			$brand = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		return $brand;
	}

	/**
	 * Category path "Parent > Child".
	 *
	 * @param object $p Product.
	 * @return string
	 */
	public static function category( $p ) {
		$terms = get_the_terms( $p->get_id(), 'product_cat' );
		if ( ! is_array( $terms ) || ! $terms ) {
			return '';
		}
		$term  = $terms[0];
		$path  = array( $term->name );
		$guard = 0;
		while ( $term->parent && $guard < 5 ) {
			$term = get_term( $term->parent, 'product_cat' );
			if ( ! $term || is_wp_error( $term ) ) {
				break;
			}
			array_unshift( $path, $term->name );
			++$guard;
		}
		return implode( ' > ', $path );
	}

	/**
	 * One page of products. A filter returning non-null replaces the query (tests, customisation).
	 *
	 * @param int $page Page.
	 * @return array
	 */
	public static function products( $page ) {
		$custom = apply_filters( 'kdtt_feed_products', null, $page, self::PER_PAGE );
		if ( null !== $custom ) {
			return (array) $custom;
		}
		return (array) wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => self::PER_PAGE,
				'paged'   => $page,
				'orderby' => 'ID',
				'order'   => 'ASC',
				'type'    => array( 'simple', 'variable', 'external' ),
			)
		);
	}

	/**
	 * Processes one chunk.
	 *
	 * @param int $page Starts at 1.
	 * @return string started|continued|done|locked|aborted|error
	 */
	public static function run_chunk( $page = 1 ) {
		$page = max( 1, (int) $page );
		$key  = KDTT_Settings::ensure_key();
		$cols = KDTT_Feed_Row::columns();

		if ( 1 === $page ) {
			if ( get_transient( self::LOCK ) ) {
				return 'locked';
			}
			set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
			if ( ! self::begin( $key, $cols ) ) {
				delete_transient( self::LOCK );
				return 'error';
			}
			update_option(
				self::PROGRESS,
				array(
					'started' => microtime( true ),
					'count'   => 0,
					'skipped' => array(),
					'samples' => array(),
					'ids'     => array(),
				),
				false
			);
		} elseif ( ! get_transient( self::LOCK ) || ! is_array( get_option( self::PROGRESS ) ) ) {
			return 'aborted';
		} else {
			set_transient( self::LOCK, 1, 15 * MINUTE_IN_SECONDS );
		}

		$progress = get_option( self::PROGRESS );
		$ctx      = self::ctx();
		$products = self::products( $page );
		$rows     = array();
		foreach ( $products as $p ) {
			foreach ( KDTT_Feed_Row::from_product( $p, $ctx ) as $r ) {
				if ( isset( $r['skip'] ) ) {
					$progress['skipped'][ $r['skip'] ] = ( isset( $progress['skipped'][ $r['skip'] ] ) ? $progress['skipped'][ $r['skip'] ] : 0 ) + 1;
					if ( count( $progress['samples'] ) < self::SAMPLE_MAX ) {
						$progress['samples'][] = array( $r['id'], $r['skip'] );
					}
				} else {
					$rows[] = $r;
				}
			}
		}
		self::append( $key, $rows, $cols );
		$progress['count'] += count( $rows );
		update_option( self::PROGRESS, $progress, false );

		if ( count( $products ) >= self::PER_PAGE ) {
			self::enqueue( $page + 1 );
			return 'continued';
		}

		self::finish( $key );
		update_option(
			self::STATUS,
			array(
				'time'     => time(),
				'duration' => round( microtime( true ) - $progress['started'], 2 ),
				'count'    => $progress['count'],
				'skipped'  => $progress['skipped'],
				'samples'  => $progress['samples'],
			),
			false
		);
		delete_option( self::PROGRESS );
		delete_transient( self::LOCK );
		return 'done';
	}
}
