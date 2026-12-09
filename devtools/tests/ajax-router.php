<?php
// Real HTTP endpoint: POST /?action=... -> runs the plugin AJAX handler with a genuine request body.
require __DIR__ . '/wp-stubs.php';
require getenv( 'LP_PLUGIN' ) . '/linkpey.php';
do_action( 'admin_init' );
update_option( 'linkpey_api_base_url', 'https://127.0.0.1:9/api/public/' );
LinkPey_Settings::sanitize_token_input( 'lp_testtoken_123456' );
update_option( 'linkpey_auto_rules', array( 'product' => array( 'enabled' => true, 'channels' => array( 'eita:555' ), 'template' => '', 'images' => true, 'max_images' => 10 ) ) );
$GLOBALS['W']['http_responder'] = function ( $url, $args ) {
	if ( substr( $url, -9 ) === 'channels/' ) { return http_json( 200, array( array( 'entity_id' => '555', 'platform' => 'eita', 'title' => 'فروشگاه ایتا', 'platform_display_name' => 'ایتا' ) ) ); }
	$b = json_decode( $args['body'], true );
	return http_json( 200, array( 'message' => 'ok ' . $b['platform'] ) );
};
if ( ! is_dir( UPLOADS . '/r' ) ) { mkdir( UPLOADS . '/r', 0777, true ); }
foreach ( array( 100, 101, 102 ) as $aid ) {
	if ( ! file_exists( UPLOADS . "/r/$aid.jpg" ) ) { imagejpeg( imagecreatetruecolor( 200, 200 ), UPLOADS . "/r/$aid.jpg" ); }
	$GLOBALS['W']['attachments'][ $aid ] = array( 'file' => UPLOADS . "/r/$aid.jpg", 'mime' => 'image/jpeg', 'url' => "https://shop.test/$aid.jpg", 'meta' => array() );
}
$GLOBALS['W']['posts'][10] = new WP_Post( array( 'ID' => 10, 'post_title' => 'خبر', 'post_status' => 'publish', 'post_content' => '<p>متن</p><img class="wp-image-101" src="https://shop.test/101.jpg">' ) );
$GLOBALS['W']['posts'][20] = new WP_Post( array( 'ID' => 20, 'post_type' => 'product', 'post_title' => 'کفش', 'post_status' => 'publish' ) );
$GLOBALS['W']['products'][20] = array( 'price' => '1500000', 'price_html' => '<span>1,500,000&nbsp;تومان</span>', 'regular' => '1500000', 'sale' => '', 'sku' => 'S', 'in_stock' => true, 'short' => 'کوتاه' );
update_post_meta( 20, '_thumbnail_id', 100 ); update_post_meta( 20, '_product_image_gallery', '101,102' );

header( 'Content-Type: application/json' );
try { do_action( 'wp_ajax_' . $_GET['action'] ); echo json_encode( array( 'nojson' => true ) ); }
catch ( JsonExit $e ) {
	echo json_encode( array( 'success' => $e->success, 'data' => $e->data, 'status' => $e->status,
		'sent' => array_map( function ( $r ) { $b = json_decode( $r['args']['body'], true ); if ( isset( $b['media_files'] ) ) { $b['media_files'] = count( $b['media_files'] ); } return $b; }, array_values( array_filter( $GLOBALS['W']['http'], function ( $r ) { return false !== strpos( $r['url'], 'send_to' ); } ) ) ),
		'history' => get_post_meta( (int) ( $_POST['post_id'] ?? 0 ), '_linkpey_send_history', true ),
		'user_last' => get_user_meta( 1, 'linkpey_last_selected_channels' ) ), JSON_UNESCAPED_UNICODE );
} catch ( Throwable $t ) { http_response_code( 500 ); echo json_encode( array( 'php_error' => $t->getMessage() ), JSON_UNESCAPED_UNICODE ); }
