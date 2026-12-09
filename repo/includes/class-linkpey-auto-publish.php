<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Automatic send to LinkPey when a post (of any type: post, WooCommerce product, custom
 * post type) is published, with the channels and template set once in the settings.
 *
 * The send happens right away, in the same request that published the post, but at the very
 * end of it (shutdown): transition_post_status fires inside wp_insert_post, before the block
 * editor saves the featured image and meta and before WooCommerce saves the price and gallery;
 * at shutdown all of that is saved. On PHP-FPM the editor's response is sent first
 * (fastcgi_finish_request), so publishing does not wait for LinkPey.
 *
 * A WP-Cron event is only a fallback: if the request dies before the send finishes, the event
 * sends it a few minutes later. A post that was sent is never sent again.
 */
class LinkPey_Auto_Publish {

	const OPTION      = 'linkpey_auto_rules';
	const CRON_HOOK   = 'linkpey_auto_send';
	const FALLBACK_DELAY = 300; // the cron fallback, in case the immediate send did not finish
	const RETRY_DELAY    = 300; // after a network error
	const MAX_TRIES      = 3;
	const LOCK_SECONDS   = 180;
	const MAX_IMMEDIATE  = 5;   // posts sent at once in one request (bulk publish): the rest go to cron

	/** @var int[] Posts published in this request, sent at shutdown. */
	private static $pending = array();

	const META_SKIP   = '_linkpey_auto_skip';   // "do not send this post automatically"
	const META_STATUS = '_linkpey_auto_status'; // queued | sent | partial | failed | skipped
	const META_DONE   = '_linkpey_auto_done';   // time of the automatic send (sent once per post)
	const META_TRIES  = '_linkpey_auto_tries';
	const META_LOCK   = '_linkpey_auto_lock';

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_transition' ), 20, 3 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run' ), 10, 1 );
		add_action( 'save_post', array( __CLASS__, 'save_metabox_choice' ), 5, 2 );
		add_action( 'wp_ajax_linkpey_set_auto_skip', array( __CLASS__, 'ajax_set_skip' ) );
	}

	/* ------------------------------------------------------------------ rules */

	/**
	 * @return array<string,array{enabled:bool,channels:string[],template:string,images:bool,max_images:int}>
	 */
	public static function get_rules() {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) ? $rules : array();
	}

	public static function get_rule( $post_type ) {
		$rules = self::get_rules();
		$rule  = isset( $rules[ $post_type ] ) && is_array( $rules[ $post_type ] ) ? $rules[ $post_type ] : array();

		return array(
			'enabled'    => ! empty( $rule['enabled'] ),
			'channels'   => isset( $rule['channels'] ) && is_array( $rule['channels'] ) ? array_values( $rule['channels'] ) : array(),
			'template'   => isset( $rule['template'] ) && '' !== trim( (string) $rule['template'] ) ? (string) $rule['template'] : LinkPey_Message_Builder::default_template( $post_type ),
			'images'     => isset( $rule['images'] ) ? (bool) $rule['images'] : true,
			'max_images' => isset( $rule['max_images'] ) ? max( 0, min( LINKPEY_MAX_ALBUM_ITEMS, (int) $rule['max_images'] ) ) : LINKPEY_MAX_ALBUM_ITEMS,
		);
	}

	public static function is_active_for( $post_type ) {
		$rule = self::get_rule( $post_type );
		return $rule['enabled'] && ! empty( $rule['channels'] );
	}

	/**
	 * Post types the user can pick: every public type (posts, pages, WooCommerce products,
	 * custom post types of other plugins) except media.
	 *
	 * @return array<string,WP_Post_Type>
	 */
	public static function available_post_types() {
		$types = get_post_types( array( 'public' => true ), 'objects' );
		unset( $types['attachment'] );
		return apply_filters( 'linkpey_available_post_types', $types );
	}

	public static function sanitize_rules( $input ) {
		$clean = array();
		if ( ! is_array( $input ) ) {
			return $clean;
		}

		$types = self::available_post_types();
		foreach ( $input as $post_type => $rule ) {
			$post_type = sanitize_key( $post_type );
			if ( ! isset( $types[ $post_type ] ) || ! is_array( $rule ) ) {
				continue;
			}

			$channels = array();
			if ( isset( $rule['channels'] ) && is_array( $rule['channels'] ) ) {
				foreach ( $rule['channels'] as $key ) {
					$key = sanitize_text_field( (string) $key );
					if ( preg_match( '/^[a-z]+:[^\s]+$/', $key ) ) {
						$channels[] = $key;
					}
				}
			}

			$template = isset( $rule['template'] ) ? sanitize_textarea_field( (string) $rule['template'] ) : '';

			$clean[ $post_type ] = array(
				'enabled'    => ! empty( $rule['enabled'] ),
				'channels'   => array_values( array_unique( $channels ) ),
				'template'   => $template,
				'images'     => ! empty( $rule['images'] ),
				'max_images' => isset( $rule['max_images'] ) ? max( 0, min( LINKPEY_MAX_ALBUM_ITEMS, (int) $rule['max_images'] ) ) : LINKPEY_MAX_ALBUM_ITEMS,
			);
		}

		return $clean;
	}

	/* ------------------------------------------------------------------ publish */

	public static function on_transition( $new_status, $old_status, $post ) {
		if ( 'publish' !== $new_status || 'publish' === $old_status || ! ( $post instanceof WP_Post ) ) {
			return;
		}
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return;
		}
		if ( ! LinkPey::has_api_token() || ! self::is_active_for( $post->post_type ) ) {
			return;
		}
		if ( get_post_meta( $post->ID, self::META_DONE, true ) ) {
			return; // already sent once (unpublished and published again)
		}
		if ( self::is_old_post( $post ) ) {
			update_post_meta( $post->ID, self::META_STATUS, 'skipped_old' );
			return;
		}

		/**
		 * Return false to stop the automatic send of this post.
		 */
		if ( ! apply_filters( 'linkpey_should_auto_send', true, $post ) ) {
			return;
		}

		update_post_meta( $post->ID, self::META_STATUS, 'queued' );
		delete_post_meta( $post->ID, self::META_TRIES );

		// Fallback only; the send itself happens at the end of this request.
		self::schedule( $post->ID, self::FALLBACK_DELAY );

		if ( empty( self::$pending ) ) {
			add_action( 'shutdown', array( __CLASS__, 'send_pending' ), 1 );
		}
		self::$pending[ $post->ID ] = $post->ID;
	}

	/**
	 * End of the publishing request: every save is done, send now.
	 */
	public static function send_pending() {
		$posts         = array_slice( array_values( self::$pending ), 0, self::MAX_IMMEDIATE );
		self::$pending = array();
		if ( empty( $posts ) ) {
			return;
		}

		// Let the browser/editor get its response first (PHP-FPM), then keep working.
		if ( function_exists( 'fastcgi_finish_request' ) && ! wp_doing_cron() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			fastcgi_finish_request();
		}
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}

		foreach ( $posts as $post_id ) {
			clean_post_cache( $post_id ); // read what was saved after the transition (meta, price, gallery)
			self::run( $post_id );
		}
	}

	/**
	 * A post whose date is well in the past is an import or a back-dated post, not news:
	 * sending hundreds of imported products to the channels at once must not happen.
	 */
	private static function is_old_post( WP_Post $post ) {
		$days = (int) apply_filters( 'linkpey_auto_max_age_days', 2, $post );
		if ( $days <= 0 ) {
			return false;
		}
		$date = '0000-00-00 00:00:00' !== $post->post_date_gmt ? strtotime( $post->post_date_gmt . ' UTC' ) : time();
		return $date && $date < time() - $days * DAY_IN_SECONDS;
	}

	private static function schedule( $post_id, $delay ) {
		$args = array( (int) $post_id );
		if ( ! wp_next_scheduled( self::CRON_HOOK, $args ) ) {
			wp_schedule_single_event( time() + (int) $delay, self::CRON_HOOK, $args );
		}
	}

	/**
	 * The background job: send the post with its post type's rule.
	 */
	public static function run( $post_id ) {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		if ( ! $post || 'publish' !== $post->post_status ) {
			delete_post_meta( $post_id, self::META_STATUS );
			self::clear_fallback( $post_id );
			return;
		}
		if ( get_post_meta( $post_id, self::META_DONE, true ) ) {
			self::clear_fallback( $post_id );
			return;
		}
		if ( get_post_meta( $post_id, self::META_SKIP, true ) ) {
			update_post_meta( $post_id, self::META_STATUS, 'skipped' );
			self::clear_fallback( $post_id );
			return;
		}

		$rule = self::get_rule( $post->post_type );
		if ( ! $rule['enabled'] || empty( $rule['channels'] ) ) {
			delete_post_meta( $post_id, self::META_STATUS );
			self::clear_fallback( $post_id );
			return;
		}

		// Two cron runners at once (wp-cron + server cron) must not send twice.
		$lock = (int) get_post_meta( $post_id, self::META_LOCK, true );
		if ( $lock && $lock > time() - self::LOCK_SECONDS ) {
			return;
		}
		if ( ! add_post_meta( $post_id, self::META_LOCK, time(), true ) ) {
			update_post_meta( $post_id, self::META_LOCK, time() );
		}

		$tries = (int) get_post_meta( $post_id, self::META_TRIES, true ) + 1;
		update_post_meta( $post_id, self::META_TRIES, $tries );

		$media = $rule['images'] && $rule['max_images'] > 0
			? LinkPey_Message_Builder::collect_image_files( $post, $rule['max_images'] )
			: array();
		$message  = LinkPey_Message_Builder::render( $post, $rule['template'], count( $media ) );
		$channels = LinkPey_Sender::channels_from_keys( $rule['channels'] );

		if ( '' === trim( $message ) && empty( $media ) ) {
			update_post_meta( $post_id, self::META_STATUS, 'failed' );
			delete_post_meta( $post_id, self::META_LOCK );
			self::clear_fallback( $post_id );
			return;
		}

		$result = LinkPey_Sender::send( $post, $channels, $message, $media, 'auto' );
		delete_post_meta( $post_id, self::META_LOCK );

		if ( is_wp_error( $result ) ) {
			update_post_meta( $post_id, self::META_STATUS, 'failed' );
			self::clear_fallback( $post_id );
			return;
		}

		if ( 0 === $result['success'] && self::only_transport_errors( $result['results'] ) && $tries < self::MAX_TRIES ) {
			// The site could not reach LinkPey at all: try again in a few minutes.
			update_post_meta( $post_id, self::META_STATUS, 'queued' );
			self::schedule( $post_id, self::RETRY_DELAY );
			return;
		}

		update_post_meta( $post_id, self::META_DONE, time() );
		self::clear_fallback( $post_id );
		if ( $result['success'] === $result['total'] ) {
			$status = 'sent';
		} elseif ( $result['success'] > 0 ) {
			$status = 'partial';
		} else {
			$status = 'failed';
		}
		update_post_meta( $post_id, self::META_STATUS, $status );
	}

	private static function clear_fallback( $post_id ) {
		wp_clear_scheduled_hook( self::CRON_HOOK, array( (int) $post_id ) );
	}

	private static function only_transport_errors( array $results ) {
		foreach ( $results as $item ) {
			if ( empty( $item['transport_error'] ) ) {
				return false;
			}
		}
		return ! empty( $results );
	}

	/* ------------------------------------------------------------------ metabox */

	public static function save_metabox_choice( $post_id, $post ) {
		if ( ! isset( $_POST['linkpey_auto_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['linkpey_auto_nonce'] ) ), 'linkpey_auto_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( ! empty( $_POST['linkpey_auto_skip'] ) ) {
			update_post_meta( $post_id, self::META_SKIP, 1 );
		} else {
			delete_post_meta( $post_id, self::META_SKIP );
		}
	}

	/**
	 * The "do not send automatically" checkbox is saved the moment it changes: in the block editor
	 * the metabox form is posted only after the post is published, which is too late for an
	 * immediate send.
	 */
	public static function ajax_set_skip() {
		$post_id = isset( $_POST['post_id'] ) ? absint( $_POST['post_id'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'دسترسی غیرمجاز.', 'linkpey' ) ), 403 );
		}
		check_ajax_referer( 'linkpey_auto_' . $post_id, 'nonce' );

		if ( ! empty( $_POST['skip'] ) ) {
			update_post_meta( $post_id, self::META_SKIP, 1 );
		} else {
			delete_post_meta( $post_id, self::META_SKIP );
		}
		wp_send_json_success();
	}

	public static function status_label( $post_id ) {
		$status = get_post_meta( $post_id, self::META_STATUS, true );
		$labels = array(
			'queued'      => __( 'در حال ارسال خودکار…', 'linkpey' ),
			'sent'        => __( 'به‌صورت خودکار به همه‌ی کانال‌ها ارسال شد', 'linkpey' ),
			'partial'     => __( 'ارسال خودکار به بعضی کانال‌ها ناموفق بود (جزئیات در تاریخچه)', 'linkpey' ),
			'failed'      => __( 'ارسال خودکار ناموفق بود (جزئیات در تاریخچه)', 'linkpey' ),
			'skipped'     => __( 'ارسال خودکار برای این مطلب خاموش بود', 'linkpey' ),
			'skipped_old' => __( 'تاریخ مطلب قدیمی بود (درون‌ریزی/تاریخ گذشته)؛ خودکار ارسال نشد', 'linkpey' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : '';
	}
}
