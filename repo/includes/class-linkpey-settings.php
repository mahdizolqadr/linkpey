<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LinkPey_Settings {

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	public static function register_menu() {
		add_options_page(
			__( 'تنظیمات لینک‌پی', 'linkpey' ),
			__( 'تنظیمات لینک‌پی', 'linkpey' ),
			'manage_options',
			'linkpey-settings',
			array( __CLASS__, 'render_page' )
		);
	}

	public static function register_settings() {
		register_setting(
			'linkpey_settings_group',
			'linkpey_api_base_url',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_api_base_url' ),
				'default'           => LINKPEY_DEFAULT_API_BASE,
			)
		);

		register_setting(
			'linkpey_auto_group',
			LinkPey_Auto_Publish::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'LinkPey_Auto_Publish', 'sanitize_rules' ),
				'default'           => array(),
			)
		);

		register_setting(
			'linkpey_settings_group',
			'linkpey_api_token_input',
			array(
				'type'              => 'string',
				'sanitize_callback' => array( __CLASS__, 'sanitize_token_input' ),
			)
		);
	}

	public static function sanitize_api_base_url( $value ) {
		$value = esc_url_raw( trim( $value ) );
		if ( '' === $value ) {
			return LINKPEY_DEFAULT_API_BASE;
		}
		return trailingslashit( $value );
	}

	public static function sanitize_token_input( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		$old_token = LinkPey::get_api_token();
		if ( '' !== $old_token ) {
			LinkPey::clear_channels_cache( $old_token );
		}

		update_option( 'linkpey_api_token_enc', LinkPey_Crypto::encrypt( $value ) );
		update_option( 'linkpey_api_token_prefix', substr( $value, 0, 12 ) . '…' );
		LinkPey::clear_channels_cache( $value );

		return '';
	}

	public static function enqueue_assets( $hook ) {
		if ( 'settings_page_linkpey-settings' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'linkpey-admin',
			LINKPEY_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			LINKPEY_VERSION
		);

		wp_enqueue_script(
			'linkpey-settings',
			LINKPEY_PLUGIN_URL . 'assets/js/settings.js',
			array( 'jquery' ),
			LINKPEY_VERSION,
			true
		);

		wp_localize_script(
			'linkpey-settings',
			'linkpeySettings',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'linkpey_test_connection' ),
				'diagNonce' => wp_create_nonce( 'linkpey_run_diagnostic' ),
				'transportNonce' => wp_create_nonce( 'linkpey_transport_probe' ),
				'i18n'    => array(
					'testing'     => __( 'در حال تست اتصال…', 'linkpey' ),
					'success'     => __( 'اتصال برقرار است.', 'linkpey' ),
					'failed'      => __( 'اتصال برقرار نیست.', 'linkpey' ),
					'channels'    => __( 'کانال', 'linkpey' ),
					'showToken'   => __( 'نمایش', 'linkpey' ),
					'hideToken'   => __( 'مخفی', 'linkpey' ),
					'noToken'     => __( 'توکن API خالی است.', 'linkpey' ),
					'noTokenHint' => __( 'توکن را در کادر بالا وارد کنید.', 'linkpey' ),
					'ajaxFailed'  => __( 'درخواست AJAX از مرورگر به وردپرس انجام نشد. افزونه امنیتی یا خطای JavaScript را بررسی کنید.', 'linkpey' ),
					'diagnosticRunning' => __( 'در حال اجرای تشخیص از سرور وردپرس…', 'linkpey' ),
					'diagnosticTitle'   => __( 'گزارش تشخیص (از سرور هاست)', 'linkpey' ),
					'transportRunning'  => __( 'در حال تست روش ارسال…', 'linkpey' ),
					'transportPick'     => __( 'یک روش را انتخاب کنید یا «همه» را بزنید.', 'linkpey' ),
				),
			)
		);
	}

	public static function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$api_base        = LinkPey::get_api_base_url();
		$has_token       = LinkPey::has_api_token();
		$token_value     = $has_token ? LinkPey::get_api_token() : '';
		$settings_saved  = isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'];
		$clear_flag      = isset( $_GET['linkpey_cleared'] ) && '1' === $_GET['linkpey_cleared'];

		if ( isset( $_POST['linkpey_clear_token'] ) && check_admin_referer( 'linkpey_clear_token' ) ) {
			LinkPey::clear_channels_cache();
			delete_option( 'linkpey_api_token_enc' );
			delete_option( 'linkpey_api_token_prefix' );
			wp_safe_redirect( admin_url( 'options-general.php?page=linkpey-settings&linkpey_cleared=1' ) );
			exit;
		}

		?>
		<div class="wrap linkpey-wrap" dir="rtl">
			<h1><?php esc_html_e( 'تنظیمات لینک‌پی', 'linkpey' ); ?></h1>

			<?php if ( $settings_saved && $has_token ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'تنظیمات ذخیره شد. توکن API فعال است.', 'linkpey' ); ?></p></div>
			<?php elseif ( $settings_saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'تنظیمات ذخیره شد.', 'linkpey' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $clear_flag ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'توکن API حذف شد.', 'linkpey' ); ?></p></div>
			<?php endif; ?>

			<div class="linkpey-card">
				<p class="linkpey-status">
					<strong><?php esc_html_e( 'وضعیت اتصال:', 'linkpey' ); ?></strong>
					<span class="linkpey-badge <?php echo $has_token ? 'is-connected' : 'is-disconnected'; ?>">
						<?php echo $has_token ? esc_html__( 'توکن ذخیره شده', 'linkpey' ) : esc_html__( 'توکن تنظیم نشده', 'linkpey' ); ?>
					</span>
				</p>

				<form method="post" action="options.php">
					<?php settings_fields( 'linkpey_settings_group' ); ?>

					<table class="form-table" role="presentation">
						<tr>
							<th scope="row"><label for="linkpey_api_base_url"><?php esc_html_e( 'آدرس API', 'linkpey' ); ?></label></th>
							<td>
								<input type="url" class="regular-text ltr" id="linkpey_api_base_url" name="linkpey_api_base_url" value="<?php echo esc_attr( $api_base ); ?>" />
								<p class="description"><?php esc_html_e( 'معمولاً نیازی به تغییر نیست.', 'linkpey' ); ?></p>
							</td>
						</tr>
						<tr>
							<th scope="row"><label for="linkpey_api_token_input"><?php esc_html_e( 'API Token', 'linkpey' ); ?></label></th>
							<td>
								<input type="password" class="regular-text ltr" id="linkpey_api_token_input" name="linkpey_api_token_input" value="<?php echo esc_attr( $token_value ); ?>" autocomplete="off" placeholder="<?php echo esc_attr__( 'lp_...', 'linkpey' ); ?>" />
								<button type="button" class="button linkpey-toggle-token" aria-label="<?php esc_attr_e( 'نمایش توکن', 'linkpey' ); ?>"><?php esc_html_e( 'نمایش', 'linkpey' ); ?></button>
								<?php if ( $has_token ) : ?>
									<p class="description"><?php esc_html_e( 'توکن ذخیره شده و در همین کادر نمایش داده می‌شود. برای تغییر، توکن جدید وارد کنید و ذخیره کنید.', 'linkpey' ); ?></p>
								<?php endif; ?>
								<p class="description">
									<?php
									printf(
										/* translators: %s: LinkPey panel URL */
										esc_html__( 'توکن را از %s دریافت کنید.', 'linkpey' ),
										'<a href="https://linkpey.com" target="_blank" rel="noopener noreferrer">' . esc_html__( 'پنل لینک‌پی', 'linkpey' ) . '</a>'
									);
									?>
								</p>
							</td>
						</tr>
					</table>

					<?php submit_button( __( 'ذخیره تنظیمات', 'linkpey' ) ); ?>
				</form>

				<div class="linkpey-actions-row">
					<button type="button" class="button button-secondary" id="linkpey-test-connection">
						<?php esc_html_e( 'تست اتصال', 'linkpey' ); ?>
					</button>
					<button type="button" class="button button-secondary" id="linkpey-run-diagnostic">
						<?php esc_html_e( 'تشخیص از سرور (پیشرفته)', 'linkpey' ); ?>
					</button>
					<span id="linkpey-test-result" aria-live="polite"></span>
				</div>
				<p class="description"><?php esc_html_e( 'اگر «تست اتصال» سبز شد ولی در لینک‌پی لاگی نمی‌بینید، «تشخیص از سرور» را بزنید و گزارش را برای پشتیبانی بفرستید.', 'linkpey' ); ?></p>

				<div class="linkpey-transport-section">
					<h2 class="linkpey-subheading"><?php esc_html_e( 'تست روش‌های ارسال درخواست (از سرور هاست)', 'linkpey' ); ?></h2>
					<p class="description"><?php esc_html_e( 'هر دکمه همان توکن و آدرس API را با یک روش متفاوت به channels/ می‌زند تا ببینید کدام مسیر از هاست شما کار می‌کند.', 'linkpey' ); ?></p>
					<div class="linkpey-transport-buttons">
						<?php foreach ( LinkPey_Transport_Probe::method_catalog() as $method_id => $method_meta ) : ?>
							<button type="button" class="button button-secondary linkpey-transport-btn" data-transport="<?php echo esc_attr( $method_id ); ?>" title="<?php echo esc_attr( $method_meta['description'] ); ?>">
								<?php echo esc_html( $method_meta['label'] ); ?>
							</button>
						<?php endforeach; ?>
						<button type="button" class="button button-primary linkpey-transport-btn" data-transport="all">
							<?php esc_html_e( 'تست همه روش‌ها', 'linkpey' ); ?>
						</button>
					</div>
					<div id="linkpey-transport-wrap" class="linkpey-transport-wrap" hidden>
						<pre id="linkpey-transport-output" class="linkpey-diagnostic-output ltr" aria-live="polite"></pre>
					</div>
				</div>

				<div id="linkpey-diagnostic-wrap" class="linkpey-diagnostic-wrap" hidden>
					<strong><?php esc_html_e( 'گزارش تشخیص', 'linkpey' ); ?></strong>
					<pre id="linkpey-diagnostic-output" class="linkpey-diagnostic-output ltr" aria-live="polite"></pre>
				</div>

				<?php if ( $has_token ) : ?>
					<form method="post" class="linkpey-clear-form">
						<?php wp_nonce_field( 'linkpey_clear_token' ); ?>
						<button type="submit" name="linkpey_clear_token" class="button button-link-delete" onclick="return confirm('<?php echo esc_js( __( 'توکن حذف شود؟', 'linkpey' ) ); ?>');">
							<?php esc_html_e( 'حذف توکن', 'linkpey' ); ?>
						</button>
					</form>
				<?php endif; ?>
			</div>

			<?php self::render_auto_section( $has_token ); ?>
		</div>
		<?php
	}

	/**
	 * "Automatic send" settings: per post type (posts, WooCommerce products, custom post types)
	 * the channels, the text template and the images, set once and used on every publish.
	 */
	private static function render_auto_section( $has_token ) {
		$rules_saved = isset( $_GET['settings-updated'] ) && 'true' === $_GET['settings-updated'] && isset( $_GET['linkpey_tab'] ) && 'auto' === $_GET['linkpey_tab']; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$force       = isset( $_GET['linkpey_refresh_channels'] ) && check_admin_referer( 'linkpey_refresh_channels' );

		$channels       = array();
		$channels_error = '';
		if ( $has_token ) {
			$client = new LinkPey_Api_Client();
			$result = $client->get_channels( $force );
			if ( is_wp_error( $result ) ) {
				$channels_error = LinkPey_Api_Client::map_error_message( $result );
			} else {
				$channels = $result;
			}
		}

		$groups = array();
		foreach ( $channels as $channel ) {
			if ( ! is_array( $channel ) || empty( $channel['platform'] ) || ! isset( $channel['entity_id'] ) ) {
				continue;
			}
			$platform = LinkPey_Platform::normalize( $channel['platform'] );
			if ( ! isset( $groups[ $platform ] ) ) {
				$groups[ $platform ] = array(
					'label'    => ! empty( $channel['platform_display_name'] ) ? $channel['platform_display_name'] : $platform,
					'channels' => array(),
				);
			}
			$groups[ $platform ]['channels'][ $platform . ':' . $channel['entity_id'] ] = $channel;
		}

		$refresh_url = wp_nonce_url(
			admin_url( 'options-general.php?page=linkpey-settings&linkpey_refresh_channels=1#linkpey-auto' ),
			'linkpey_refresh_channels'
		);
		$option     = LinkPey_Auto_Publish::OPTION;
		$post_types = LinkPey_Auto_Publish::available_post_types();
		?>
		<div class="linkpey-card linkpey-auto-card" id="linkpey-auto">
			<h2><?php esc_html_e( 'ارسال خودکار هنگام انتشار', 'linkpey' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'یک بار برای هر نوع محتوا (نوشته، محصول ووکامرس، برگه یا هر نوع محتوای دیگر) کانال‌ها و قالب متن را انتخاب کنید. از این به بعد هر مطلبی که منتشر شود (چه همان لحظه، چه زمان‌بندی‌شده، چه از اپ یا API وردپرس) خودش به همین کانال‌ها ارسال می‌شود. ارسال دستی از داخل ویرایشگر هم مثل قبل در دسترس است.', 'linkpey' ); ?>
			</p>

			<?php if ( $rules_saved ) : ?>
				<div class="notice notice-success inline"><p><?php esc_html_e( 'تنظیمات ارسال خودکار ذخیره شد.', 'linkpey' ); ?></p></div>
			<?php endif; ?>

			<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
				<div class="notice notice-warning inline"><p><?php esc_html_e( 'WP-Cron در این سایت غیرفعال است (DISABLE_WP_CRON). ارسال خودکار همان لحظه‌ی انتشار انجام می‌شود، ولی اگر ارسالی نیمه‌کاره بماند یا شبکه قطع باشد، تلاش دوباره با کران وردپرس است؛ مطمئن شوید کران سرور wp-cron.php را اجرا می‌کند.', 'linkpey' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! $has_token ) : ?>
				<p class="linkpey-notice warning"><?php esc_html_e( 'ابتدا API Token را در بالا وارد و ذخیره کنید تا کانال‌ها نمایش داده شوند.', 'linkpey' ); ?></p>
			<?php elseif ( '' !== $channels_error ) : ?>
				<p class="linkpey-notice warning"><?php echo esc_html( sprintf( /* translators: %s: error */ __( 'لیست کانال‌ها دریافت نشد: %s', 'linkpey' ), $channels_error ) ); ?></p>
			<?php elseif ( empty( $groups ) ) : ?>
				<p class="linkpey-notice warning"><?php esc_html_e( 'هیچ کانالی برای API فعال نیست. در پنل لینک‌پی، بخش توسعه فنی، کانال‌ها را برای API فعال کنید.', 'linkpey' ); ?></p>
			<?php endif; ?>

			<p><a class="button button-small" href="<?php echo esc_url( $refresh_url ); ?>"><?php esc_html_e( 'بروزرسانی لیست کانال‌ها', 'linkpey' ); ?></a></p>

			<form method="post" action="options.php">
				<?php settings_fields( 'linkpey_auto_group' ); ?>
				<input type="hidden" name="_wp_http_referer" value="<?php echo esc_attr( admin_url( 'options-general.php?page=linkpey-settings&linkpey_tab=auto#linkpey-auto' ) ); ?>" />

				<?php foreach ( $post_types as $post_type => $type_object ) : ?>
					<?php
					$rule   = LinkPey_Auto_Publish::get_rule( $post_type );
					$name   = $option . '[' . $post_type . ']';
					$is_wc  = 'product' === $post_type;
					$label  = $type_object->labels->name . ( $is_wc ? ' (ووکامرس)' : '' );
					$known  = array();
					?>
					<details class="linkpey-rule" <?php echo $rule['enabled'] ? 'open' : ''; ?>>
						<summary>
							<strong><?php echo esc_html( $label ); ?></strong>
							<code class="ltr"><?php echo esc_html( $post_type ); ?></code>
							<?php if ( $rule['enabled'] && ! empty( $rule['channels'] ) ) : ?>
								<span class="linkpey-badge is-connected"><?php echo esc_html( sprintf( /* translators: %d: channel count */ __( 'فعال — %d کانال', 'linkpey' ), count( $rule['channels'] ) ) ); ?></span>
							<?php elseif ( $rule['enabled'] ) : ?>
								<span class="linkpey-badge is-disconnected"><?php esc_html_e( 'فعال ولی کانالی انتخاب نشده', 'linkpey' ); ?></span>
							<?php endif; ?>
						</summary>

						<label class="linkpey-rule-enable">
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( $rule['enabled'] ); ?> />
							<?php echo esc_html( sprintf( /* translators: %s: post type name */ __( 'هر %s که منتشر شد خودکار ارسال شود', 'linkpey' ), $type_object->labels->singular_name ) ); ?>
						</label>

						<div class="linkpey-rule-channels">
							<strong><?php esc_html_e( 'کانال‌ها', 'linkpey' ); ?></strong>
							<?php foreach ( $groups as $platform => $group ) : ?>
								<div class="linkpey-platform-group">
									<div class="linkpey-platform-header"><strong><?php echo esc_html( $group['label'] ); ?></strong></div>
									<div class="linkpey-platform-channels">
										<?php foreach ( $group['channels'] as $key => $channel ) : ?>
											<?php $known[ $key ] = true; ?>
											<label class="linkpey-channel-item">
												<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[channels][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, $rule['channels'], true ) ); ?> />
												<?php echo esc_html( ! empty( $channel['title'] ) ? $channel['title'] : $channel['entity_id'] ); ?>
												<?php if ( ! empty( $channel['username'] ) ) : ?>
													<small class="ltr">@<?php echo esc_html( $channel['username'] ); ?></small>
												<?php endif; ?>
											</label>
										<?php endforeach; ?>
									</div>
								</div>
							<?php endforeach; ?>
							<?php foreach ( $rule['channels'] as $key ) : ?>
								<?php if ( empty( $known[ $key ] ) ) : ?>
									<?php // A saved channel that is not in the list right now (API error, disabled for API): keep it, but show it. ?>
									<label class="linkpey-channel-item linkpey-muted">
										<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[channels][]" value="<?php echo esc_attr( $key ); ?>" checked />
										<span class="ltr"><?php echo esc_html( $key ); ?></span>
										<small><?php esc_html_e( '(در لیست فعلی API نیست)', 'linkpey' ); ?></small>
									</label>
								<?php endif; ?>
							<?php endforeach; ?>
						</div>

						<div class="linkpey-rule-template">
							<label for="linkpey-tpl-<?php echo esc_attr( $post_type ); ?>"><strong><?php esc_html_e( 'قالب متن پیام', 'linkpey' ); ?></strong></label>
							<textarea id="linkpey-tpl-<?php echo esc_attr( $post_type ); ?>" name="<?php echo esc_attr( $name ); ?>[template]" rows="7" class="large-text"><?php echo esc_textarea( $rule['template'] ); ?></textarea>
							<p class="description">
								<?php esc_html_e( 'خطی که همه‌ی متغیرهایش خالی باشد (مثلاً قیمت برای محصول بدون قیمت) حذف می‌شود. اگر متن از سقف مجاز طولانی‌تر شود، متن کامل/خلاصه کوتاه می‌شود و لینک حفظ می‌شود.', 'linkpey' ); ?>
							</p>
							<p class="linkpey-placeholders">
								<?php foreach ( LinkPey_Message_Builder::placeholders( $is_wc ? 'product' : 'post' ) as $tag => $desc ) : ?>
									<code class="ltr" title="<?php echo esc_attr( $desc ); ?>"><?php echo esc_html( $tag ); ?></code>
								<?php endforeach; ?>
							</p>
						</div>

						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[images]" value="1" <?php checked( $rule['images'] ); ?> />
							<?php echo $is_wc ? esc_html__( 'ارسال تصویر محصول و گالری آن', 'linkpey' ) : esc_html__( 'ارسال تصویر شاخص و تصاویر مطلب', 'linkpey' ); ?>
						</label>
						<label class="linkpey-rule-max">
							<?php esc_html_e( 'حداکثر تعداد تصویر:', 'linkpey' ); ?>
							<input type="number" min="1" max="<?php echo esc_attr( LINKPEY_MAX_ALBUM_ITEMS ); ?>" name="<?php echo esc_attr( $name ); ?>[max_images]" value="<?php echo esc_attr( max( 1, $rule['max_images'] ) ); ?>" class="small-text" />
							<span class="description"><?php esc_html_e( '(۱ = فقط تصویر شاخص؛ بیشتر از ۱ = آلبوم با کپشن کوتاه‌تر)', 'linkpey' ); ?></span>
						</label>
					</details>
				<?php endforeach; ?>

				<?php submit_button( __( 'ذخیره تنظیمات ارسال خودکار', 'linkpey' ) ); ?>
			</form>
		</div>
		<?php
	}
}
