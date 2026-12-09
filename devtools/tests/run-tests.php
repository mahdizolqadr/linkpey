<?php
require __DIR__ . '/wp-stubs.php';

$PLUGIN = $argv[1];
require $PLUGIN . '/linkpey.php';
do_action( 'admin_init' );
update_option( 'linkpey_api_base_url', 'https://127.0.0.1:9/api/public/' ); // real cURL fallback fails instantly

$fails = 0; $passes = 0;
function ok( $cond, $name ) { global $fails, $passes; if ( $cond ) { $passes++; echo "  ✓ $name\n"; } else { $fails++; echo "  ✗ FAIL: $name\n"; } }
function section( $t ) { echo "\n== $t\n"; }
function reset_http() { $GLOBALS['W']['http'] = array(); }
function sends() { return array_values( array_filter( $GLOBALS['W']['http'], function ( $r ) { return false !== strpos( $r['url'], 'send_to_channel' ); } ) ); }
function body( $r ) { return json_decode( $r['args']['body'], true ); }
function ajax( $action, $post ) { $_POST = $post; try { do_action( 'wp_ajax_' . $action ); } catch ( JsonExit $e ) { return $e; } finally { $_POST = array(); } return null; }
function cron_events( $hook = 'linkpey_auto_send' ) { return array_values( array_filter( $GLOBALS['W']['cron'], function ( $e ) use ( $hook ) { return $e['hook'] === $hook; } ) ); }

// --- fake LinkPey server ------------------------------------------------------------------
$CHANNELS = array(
	array( 'id' => 1, 'entity_id' => '-1001', 'title' => 'کانال خبر', 'username' => 'news', 'platform' => 'telegram', 'platform_display_name' => 'تلگرام' ),
	array( 'id' => 2, 'entity_id' => '555', 'title' => 'فروشگاه ایتا', 'username' => 'shop', 'platform' => 'eita', 'platform_display_name' => 'ایتا' ),
	array( 'id' => 3, 'entity_id' => '777', 'title' => 'بله فروشگاه', 'username' => null, 'platform' => 'bale', 'platform_display_name' => 'بله' ),
);
$SERVER_MODE = 'ok';
$GLOBALS['W']['http_responder'] = function ( $url, $args ) use ( &$CHANNELS, &$SERVER_MODE ) {
	if ( 'down' === $SERVER_MODE ) { return new WP_Error( 'http_request_failed', 'cURL error 7: Failed to connect' ); }
	if ( 'Bearer' === 'x' ) { return null; }
	if ( empty( $args['headers']['API-Token'] ) ) { return http_json( 400, array( 'error' => 'API-Token معتبر نمی باشد' ) ); }
	if ( substr( $url, -9 ) === 'channels/' ) { return http_json( 200, $CHANNELS ); }
	if ( false !== strpos( $url, 'send_to_channel/' ) ) {
		if ( 'quota' === $SERVER_MODE ) { return http_json( 400, array( 'error' => 'سقف انتقال فایل (200 مگابایت) تکمیل شده است.' ) ); }
		$b = json_decode( $args['body'], true );
		return http_json( 200, array( 'message' => 'پیام با موفقیت در صف ارسال قرار گرفت.', 'platform' => $b['platform'], 'message_id' => rand( 1, 999 ) ) );
	}
	return http_json( 404, array( 'error' => 'not found' ) );
};
// curl must never be used in tests (it would really hit the network)
ok( ! get_transient( 'x' ), 'harness ready' );

// --- token ------------------------------------------------------------------------------------
section( 'Token / settings registration' );
ok( isset( $GLOBALS['W']['settings']['linkpey_auto_rules'] ), 'auto rules option registered' );
LinkPey_Settings::sanitize_token_input( 'lp_testtoken_123456' );
ok( LinkPey::has_api_token() && 'lp_testtoken_123456' === LinkPey::get_api_token(), 'token encrypted + decrypted' );

// --- rules sanitize ---------------------------------------------------------------------------
section( 'Rules sanitize' );
$rules = LinkPey_Auto_Publish::sanitize_rules( array(
	'post'       => array( 'enabled' => '1', 'channels' => array( 'telegram:-1001', 'eita:555', 'bad key', 'telegram:-1001' ), 'template' => "{title}\n\n{excerpt}\n\n🔗 {link}\n\n{hashtags}\n<script>x</script>", 'images' => '1', 'max_images' => '3' ),
	'product'    => array( 'enabled' => '1', 'channels' => array( 'eita:555', 'bale:777' ), 'template' => '', 'images' => '1', 'max_images' => '99' ),
	'attachment' => array( 'enabled' => '1', 'channels' => array( 'eita:555' ) ),
	'nonexist'   => array( 'enabled' => '1' ),
	'page'       => array( 'template' => 'x', 'max_images' => '1' ),
) );
ok( array( 'telegram:-1001', 'eita:555' ) === $rules['post']['channels'], 'invalid + duplicate channel keys removed' );
ok( false === strpos( $rules['post']['template'], '<script>' ), 'template tags stripped' );
ok( 3 === $rules['post']['max_images'] && 10 === $rules['product']['max_images'], 'max_images clamped' );
ok( ! isset( $rules['attachment'] ) && ! isset( $rules['nonexist'] ), 'attachment / unknown types refused' );
ok( false === $rules['page']['enabled'] && false === $rules['page']['images'], 'unchecked boxes = false' );
update_option( 'linkpey_auto_rules', $rules );
$r = LinkPey_Auto_Publish::get_rule( 'product' );
ok( false !== strpos( $r['template'], '{price}' ), 'empty template -> default product template' );
ok( LinkPey_Auto_Publish::is_active_for( 'post' ) && LinkPey_Auto_Publish::is_active_for( 'product' ) && ! LinkPey_Auto_Publish::is_active_for( 'page' ), 'is_active_for' );

// --- settings page render ---------------------------------------------------------------------
section( 'Settings page render' );
$_GET = array();
ob_start(); LinkPey_Settings::render_page(); $html = ob_get_clean();
ok( false !== strpos( $html, 'name="linkpey_auto_rules[post][channels][]" value="telegram:-1001"  checked=\'checked\'' ), 'post rule: telegram channel checked' );
ok( false !== strpos( $html, 'name="linkpey_auto_rules[product][channels][]" value="bale:777"  checked=\'checked\'' ), 'product rule: bale channel checked' );
ok( false !== strpos( $html, 'محصولات (ووکامرس)' ), 'WooCommerce products listed' );
ok( false === strpos( $html, 'linkpey_auto_rules[attachment]' ), 'media not listed' );
ok( false !== strpos( $html, 'option_page" value="linkpey_auto_group' ), 'separate settings form for auto rules' );
ok( substr_count( $html, '<details' ) === 3, 'one card per post type (post, page, product)' );
// saved channel no longer in API list stays visible
update_option( 'linkpey_auto_rules', array_merge( $rules, array( 'page' => array( 'enabled' => true, 'channels' => array( 'rubika:999' ), 'template' => '', 'images' => true, 'max_images' => 1 ) ) ) );
ob_start(); LinkPey_Settings::render_page(); $html = ob_get_clean();
ok( false !== strpos( $html, 'value="rubika:999" checked' ) && false !== strpos( $html, 'در لیست فعلی API نیست' ), 'saved channel missing from API kept and shown' );
update_option( 'linkpey_auto_rules', $rules );
// refresh link with bad nonce must not render
$_GET = array( 'linkpey_refresh_channels' => '1', '_wpnonce' => 'n:linkpey_refresh_channels' ); $_REQUEST = $_GET;
reset_http(); ob_start(); LinkPey_Settings::render_page(); ob_end_clean();
ok( 1 === count( $GLOBALS['W']['http'] ), 'refresh channels forces an API call' );
$_GET = $_REQUEST = array();
// API error
$SERVER_MODE = 'down'; delete_transient( 'linkpey_channels_v2_' . md5( 'lp_testtoken_123456' ) );
ob_start(); LinkPey_Settings::render_page(); $html = ob_get_clean(); $SERVER_MODE = 'ok';
ok( false !== strpos( $html, 'لیست کانال‌ها دریافت نشد' ), 'API down: error shown, page still renders' );

// --- metabox ----------------------------------------------------------------------------------
section( 'Metabox' );
do_action( 'add_meta_boxes' );
ok( isset( $GLOBALS['W']['metaboxes']['product'] ) && isset( $GLOBALS['W']['metaboxes']['page'] ) && ! isset( $GLOBALS['W']['metaboxes']['attachment'] ), 'metabox on products and pages too' );
$draft = new WP_Post( array( 'ID' => 10, 'post_type' => 'post', 'post_title' => 'خبر تازه', 'post_content' => '<p>متن خبر</p>' ) );
$GLOBALS['W']['posts'][10] = $draft;
$GLOBALS['post'] = $draft;
LinkPey_Metabox::enqueue_assets( 'post.php' );
ok( array( 'telegram:-1001', 'eita:555' ) === $GLOBALS['W']['localized']['linkpeyAdmin']['ruleChannels'], 'rule channels passed to the editor (pre-ticked)' );
ok( 'n:linkpey_auto_10' === $GLOBALS['W']['localized']['linkpeyAdmin']['nonces']['autoSkip'], 'skip nonce passed' );
ob_start(); LinkPey_Metabox::render_metabox( $draft ); $html = ob_get_clean();
ok( false !== strpos( $html, 'روشن — هنگام انتشار به 2 کانال' ), 'metabox: auto send on, 2 channels' );
ok( false !== strpos( $html, 'name="linkpey_auto_skip"' ), 'metabox: skip checkbox on draft' );

// --- immediate auto send of a post -------------------------------------------------------------
section( 'Publish a post -> immediate send' );
$GLOBALS['W']['terms'][10]['post_tag'] = array( 'هوش مصنوعی', 'خبر' );
reset_http();
wp_publish( $draft );
ok( 0 === count( sends() ), 'nothing sent inside transition_post_status (meta not saved yet)' );
ok( 'queued' === get_post_meta( 10, '_linkpey_auto_status', true ), 'status queued' );
ok( 1 === count( cron_events() ), 'fallback cron event scheduled' );
// the editor saves the featured image AFTER the transition (REST) -> must still be used
if ( ! is_dir( UPLOADS . '/2026/12' ) ) { mkdir( UPLOADS . '/2026/12', 0777, true ); }
$img = imagecreatetruecolor( 1200, 800 ); imagejpeg( $img, UPLOADS . '/2026/12/photo.jpg', 90 ); imagejpeg( imagescale( $img, 1024 ), UPLOADS . '/2026/12/photo-1024x683.jpg', 80 );
$GLOBALS['W']['attachments'][100] = array( 'file' => UPLOADS . '/2026/12/photo.jpg', 'mime' => 'image/jpeg', 'url' => 'https://shop.test/wp-content/uploads/2026/12/photo.jpg',
	'meta' => array( 'sizes' => array( 'large' => array( 'file' => 'photo-1024x683.jpg', 'mime-type' => 'image/jpeg' ) ) ) );
update_post_meta( 10, '_thumbnail_id', 100 );
do_action( 'shutdown' );
$s = sends();
ok( 2 === count( $s ), 'sent at shutdown to both channels' );
$b = body( $s[0] );
ok( 'telegram' === $b['platform'] && '-1001' === $b['chat_id'], 'platform/chat_id correct' );
ok( false !== strpos( $b['message'], 'خبر تازه' ) && false !== strpos( $b['message'], 'https://shop.test/?p=10' ), 'message has title + link' );
ok( false !== strpos( $b['message'], '#هوش_مصنوعی #خبر' ), 'hashtags' );
ok( 1 === count( $b['media_files'] ) && 'image/jpeg' === $b['media_files'][0]['content_type'], 'featured image saved after transition is sent' );
ok( base64_decode( $b['media_files'][0]['data'] ) === file_get_contents( UPLOADS . '/2026/12/photo-1024x683.jpg' ), '"large" size sent, not the original' );
ok( 'lp_testtoken_123456' === $s[0]['args']['headers']['API-Token'], 'API token header' );
ok( 'sent' === get_post_meta( 10, '_linkpey_auto_status', true ) && get_post_meta( 10, '_linkpey_auto_done', true ), 'status sent + done' );
ok( 0 === count( cron_events() ), 'fallback cron removed after success' );
$h = get_post_meta( 10, '_linkpey_send_history', true );
ok( 'auto' === $h[0]['source'] && 2 === $h[0]['success'], 'history entry (auto, 2/2)' );
ok( '' === get_post_meta( 10, '_linkpey_auto_lock', true ), 'lock released' );

section( 'Unpublish + publish again -> not sent twice' );
reset_http(); $draft->post_status = 'draft'; wp_publish( $draft ); do_action( 'shutdown' ); run_cron_all();
ok( 0 === count( sends() ), 'no second send' );
section( 'Update of a published post -> no send' );
reset_http(); do_action( 'transition_post_status', 'publish', 'publish', $draft ); do_action( 'shutdown' );
ok( 0 === count( sends() ), 'publish -> publish ignored' );

// --- WooCommerce product -----------------------------------------------------------------------
section( 'WooCommerce product' );
$prod = new WP_Post( array( 'ID' => 20, 'post_type' => 'product', 'post_title' => 'کفش ورزشی', 'post_content' => '<p>توضیح کامل محصول</p>' ) );
$GLOBALS['W']['terms'][20]['product_tag'] = array( 'کفش' );
reset_http();
wp_publish( $prod, 'auto-draft' );
// WooCommerce saves price + gallery after wp_insert_post
$GLOBALS['W']['products'][20] = array( 'price' => '1500000', 'price_html' => '<del><span class="amount">2,000,000 تومان</span></del> <span class="screen-reader-text">Original price was: 2,000,000.</span><ins><span class="amount">1,500,000&nbsp;تومان</span></ins>',
	'regular' => '2000000', 'sale' => '1500000', 'sku' => 'SH-1', 'in_stock' => true, 'short' => '<p>کفش سبک و راحت</p>' );
foreach ( array( 101, 102 ) as $i => $aid ) {
	imagepng( imagecreatetruecolor( 300, 300 ), UPLOADS . "/2026/12/g$aid.png" );
	$GLOBALS['W']['attachments'][ $aid ] = array( 'file' => UPLOADS . "/2026/12/g$aid.png", 'mime' => 'image/png', 'url' => "https://shop.test/g$aid.png", 'meta' => array( 'sizes' => array() ) );
}
update_post_meta( 20, '_thumbnail_id', 100 );
update_post_meta( 20, '_product_image_gallery', '101,102' );
do_action( 'shutdown' );
$s = sends(); $b = body( $s[0] );
ok( 2 === count( $s ) && 'eita' === $b['platform'] && 'bale' === body( $s[1] )['platform'], 'product sent to its own channels (eita, bale)' );
ok( false !== strpos( $b['message'], '💰 قیمت: 1,500,000 تومان' ), 'sale price only (old price removed): ' . json_encode( mb_substr( $b['message'], 0, 120 ), JSON_UNESCAPED_UNICODE ) );
ok( false === strpos( $b['message'], '2,000,000' ) && false === strpos( $b['message'], 'Original price' ), 'no struck-through/screen-reader price' );
ok( false !== strpos( $b['message'], 'کفش سبک و راحت' ), 'short description as excerpt' );
ok( false !== strpos( $b['message'], '🛒 خرید: https://shop.test/?p=20' ) && false !== strpos( $b['message'], '#کفش' ), 'buy link + product tags' );
ok( 3 === count( $b['media_files'] ) && 'image/png' === $b['media_files'][1]['content_type'], 'featured + 2 gallery images as album' );
ok( mb_strlen( $b['message'] ) <= 1000, 'album caption <= 1000' );

section( 'Product without price: price line dropped' );
$p2 = new WP_Post( array( 'ID' => 21, 'post_type' => 'product', 'post_title' => 'محصول بدون قیمت' ) );
$GLOBALS['W']['products'][21] = array( 'price' => '', 'price_html' => '', 'regular' => '', 'sale' => '', 'sku' => '', 'in_stock' => true, 'short' => '' );
reset_http(); wp_publish( $p2 ); do_action( 'shutdown' );
$m = body( sends()[0] )['message'];
ok( false === strpos( $m, 'قیمت:' ) && false === strpos( $m, '{' ), 'no empty "قیمت:" line, no raw placeholders: ' . json_encode( $m, JSON_UNESCAPED_UNICODE ) );

// --- skip / old / page off --------------------------------------------------------------------
section( 'Skip checkbox (saved by AJAX before publish)' );
$p3 = new WP_Post( array( 'ID' => 30, 'post_title' => 'نفرست' ) ); $GLOBALS['W']['posts'][30] = $p3;
$e = ajax( 'linkpey_set_auto_skip', array( 'post_id' => 30, 'nonce' => 'n:linkpey_auto_30', 'skip' => 1 ) );
ok( $e && $e->success && 1 === get_post_meta( 30, '_linkpey_auto_skip', true ), 'ajax saved skip' );
$e = ajax( 'linkpey_set_auto_skip', array( 'post_id' => 30, 'nonce' => 'n:wrong', 'skip' => 0 ) );
ok( $e && ! $e->success && 1 === get_post_meta( 30, '_linkpey_auto_skip', true ), 'bad nonce refused' );
reset_http(); wp_publish( $p3 ); do_action( 'shutdown' );
ok( 0 === count( sends() ) && 'skipped' === get_post_meta( 30, '_linkpey_auto_status', true ), 'skipped post not sent' );
// classic editor form path
$_POST = array( 'linkpey_auto_nonce' => 'n:linkpey_auto_30' ); do_action( 'save_post', 30, $p3 ); $_POST = array();
ok( '' === get_post_meta( 30, '_linkpey_auto_skip', true ), 'classic save_post clears skip when unchecked' );

section( 'Old / imported post' );
$p4 = new WP_Post( array( 'ID' => 40, 'post_title' => 'قدیمی', 'post_date_gmt' => gmdate( 'Y-m-d H:i:s', time() - 10 * DAY_IN_SECONDS ) ) );
reset_http(); wp_publish( $p4 ); do_action( 'shutdown' );
ok( 0 === count( sends() ) && 'skipped_old' === get_post_meta( 40, '_linkpey_auto_status', true ), 'post dated 10 days ago not sent' );

section( 'Post type without rule' );
$p5 = new WP_Post( array( 'ID' => 50, 'post_type' => 'page', 'post_title' => 'برگه' ) );
reset_http(); wp_publish( $p5 ); do_action( 'shutdown' );
ok( 0 === count( sends() ) && '' === get_post_meta( 50, '_linkpey_auto_status', true ), 'page (off) not sent' );

// --- errors -----------------------------------------------------------------------------------
section( 'LinkPey unreachable -> retry with cron, then success' );
$p6 = new WP_Post( array( 'ID' => 60, 'post_title' => 'شبکه قطع' ) );
$SERVER_MODE = 'down';
// curl fallback would hit the real network: disable it for this test
reset_http(); wp_publish( $p6 ); do_action( 'shutdown' );
ok( 'queued' === get_post_meta( 60, '_linkpey_auto_status', true ) && 1 === count( cron_events() ), 'still queued, retry scheduled' );
ok( '' === get_post_meta( 60, '_linkpey_auto_done', true ), 'not marked done' );
$SERVER_MODE = 'ok'; reset_http(); run_cron_all();
ok( 2 === count( sends() ) && 'sent' === get_post_meta( 60, '_linkpey_auto_status', true ), 'cron retry sent it' );

section( 'LinkPey refuses (quota) -> failed, not retried forever' );
$p7 = new WP_Post( array( 'ID' => 70, 'post_title' => 'سهمیه' ) );
$SERVER_MODE = 'quota'; reset_http(); wp_publish( $p7 ); do_action( 'shutdown' ); $SERVER_MODE = 'ok';
ok( 'failed' === get_post_meta( 70, '_linkpey_auto_status', true ) && 0 === count( cron_events() ), 'status failed, no retry' );
$h = get_post_meta( 70, '_linkpey_send_history', true );
ok( false !== strpos( $h[0]['results'][0]['message'], 'سقف انتقال فایل' ), 'server error message kept in history' );

section( 'Bulk publish: 5 at once, rest by cron' );
reset_http();
for ( $i = 0; $i < 7; $i++ ) { wp_publish( new WP_Post( array( 'ID' => 200 + $i, 'post_title' => "گروهی $i" ) ) ); }
do_action( 'shutdown' );
ok( 10 === count( sends() ), '5 posts x 2 channels sent immediately' );
ok( 2 === count( cron_events() ), '2 left for cron' );
reset_http(); run_cron_all();
ok( 4 === count( sends() ), 'cron sent the other 2' );

section( 'Concurrent runner (lock)' );
$p8 = new WP_Post( array( 'ID' => 80, 'post_title' => 'قفل' ) ); wp_publish( $p8 );
update_post_meta( 80, '_linkpey_auto_lock', time() );
reset_http(); do_action( 'shutdown' );
ok( 0 === count( sends() ), 'fresh lock: second runner does not send' );
update_post_meta( 80, '_linkpey_auto_lock', time() - 600 ); reset_http(); run_cron_all();
ok( 2 === count( sends() ), 'stale lock: fallback cron sends' );

section( 'Scheduled post (published inside WP-Cron)' );
$p9 = new WP_Post( array( 'ID' => 90, 'post_title' => 'زمان‌بندی' ) );
reset_http(); $GLOBALS['W']['cron_running'] = true; wp_publish( $p9, 'future' ); do_action( 'shutdown' ); $GLOBALS['W']['cron_running'] = false;
ok( 2 === count( sends() ), 'future -> publish sent' );

// --- length -----------------------------------------------------------------------------------
section( 'Long content fits and keeps the link' );
$long = new WP_Post( array( 'ID' => 300, 'post_title' => 'بلند', 'post_content' => str_repeat( '<p>جمله‌ای نسبتاً طولانی برای پر کردن متن.</p>', 400 ), 'post_status' => 'publish' ) );
$GLOBALS['W']['posts'][300] = $long;
foreach ( array( 0 => 4000, 1 => 1500, 4 => 1000 ) as $n => $lim ) {
	$t = LinkPey_Message_Builder::render( $long, "{title}\n\n{content}\n\n{link}", $n );
	ok( mb_strlen( $t ) <= $lim && '?p=300' === substr( $t, -6 ), "$n image(s): " . mb_strlen( $t ) . " <= $lim, link at end" );
}

// --- deactivate / uninstall -----------------------------------------------------------------
section( 'Deactivate / uninstall' );
wp_publish( new WP_Post( array( 'ID' => 400, 'post_title' => 'x' ) ) );
call_user_func( $GLOBALS['W']['deactivation'] );
ok( 0 === count( cron_events() ), 'deactivation removes pending cron events' );
class FakeWpdb { public $options = 'wp_options'; public function prepare( $q, ...$a ) { return $q; } public function esc_like( $s ) { return $s; } public function query( $q ) { return 1; } }
$GLOBALS['wpdb'] = new FakeWpdb(); define( 'WP_UNINSTALL_PLUGIN', 'linkpey' );
require $PLUGIN . '/uninstall.php';
ok( false === get_option( 'linkpey_auto_rules' ) && '' === get_post_meta( 10, '_linkpey_auto_done', true ), 'uninstall removes rules + post meta' );

echo "\n$passes passed, $fails failed\n";
exit( $fails ? 1 : 0 );
