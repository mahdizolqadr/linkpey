<?php
// Minimal WordPress simulation for running the LinkPey plugin outside WordPress.
error_reporting( E_ALL );
set_error_handler( function ( $no, $str, $file, $line ) {
	if ( strpos( $file, 'wp-stubs.php' ) !== false ) {
		return false;
	}
	throw new ErrorException( "$str @ " . basename( $file ) . ":$line", 0, $no, $file, $line );
} );

define( 'ABSPATH', '/tmp/wp/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'HOUR_IN_SECONDS', 3600 );
define( 'DAY_IN_SECONDS', 86400 );
define( 'WEEK_IN_SECONDS', 604800 );
define( 'UPLOADS', '/tmp/wp-uploads' );

$GLOBALS['W'] = array(
	'options' => array(), 'postmeta' => array(), 'usermeta' => array(), 'posts' => array(),
	'actions' => array(), 'transients' => array(), 'cron' => array(), 'http' => array(),
	'http_responder' => null, 'caps' => true, 'cron_running' => false, 'terms' => array(),
	'attachments' => array(), 'localized' => array(), 'redirect' => null, 'products' => array(),
	'deactivation' => null,
);

class WP_Error {
	private $code; private $msg; private $data;
	public function __construct( $code = '', $msg = '', $data = '' ) { $this->code = $code; $this->msg = $msg; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->msg; }
	public function get_error_data() { return $this->data; }
}
class WP_Post {
	public $ID; public $post_type = 'post'; public $post_status = 'draft'; public $post_title = '';
	public $post_content = ''; public $post_excerpt = ''; public $post_author = 1;
	public $post_date_gmt = '0000-00-00 00:00:00'; public $post_mime_type = '';
	public function __construct( $a = array() ) { foreach ( $a as $k => $v ) { $this->$k = $v; } }
}
class WP_Post_Type { public $name; public $labels; public function __construct( $n, $p, $s ) { $this->name = $n; $this->labels = (object) array( 'name' => $p, 'singular_name' => $s ); } }
class JsonExit extends Exception { public $success; public $data; public $status;
	public function __construct( $s, $d, $st ) { parent::__construct( 'json' ); $this->success = $s; $this->data = $d; $this->status = $st; } }
class RedirectExit extends Exception {}

// i18n / escaping
function __( $s, $d = null ) { return $s; }
function esc_html__( $s, $d = null ) { return htmlspecialchars( $s ); }
function esc_attr__( $s, $d = null ) { return htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html_e( $s, $d = null ) { echo htmlspecialchars( $s ); }
function esc_attr_e( $s, $d = null ) { echo htmlspecialchars( $s, ENT_QUOTES ); }
function esc_html( $s ) { return htmlspecialchars( (string) $s ); }
function esc_attr( $s ) { return htmlspecialchars( (string) $s, ENT_QUOTES ); }
function esc_textarea( $s ) { return htmlspecialchars( (string) $s ); }
function esc_js( $s ) { return addslashes( $s ); }
function esc_url( $s ) { return (string) $s; }
function esc_url_raw( $s ) { return filter_var( trim( (string) $s ), FILTER_VALIDATE_URL ) ? trim( $s ) : ''; }
function wp_kses( $s, $a ) { return $s; }
function wp_kses_post( $s ) { return $s; }
function absint( $v ) { return abs( (int) $v ); }
function sanitize_key( $k ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $k ) ); }
function sanitize_text_field( $s ) { return trim( preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $s ) ) ); }
function sanitize_textarea_field( $s ) { return trim( strip_tags( (string) $s ) ); }
function wp_unslash( $v ) { return is_string( $v ) ? stripslashes( $v ) : $v; }
function trailingslashit( $s ) { return rtrim( $s, '/\\' ) . '/'; }
function wp_strip_all_tags( $s ) { $s = preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $s ); return trim( strip_tags( $s ) ); }
function wp_trim_words( $t, $n = 55, $more = '…' ) { $w = preg_split( '/[\n\r\t ]+/u', trim( $t ), -1, PREG_SPLIT_NO_EMPTY ); return count( $w ) > $n ? implode( ' ', array_slice( $w, 0, $n ) ) . $more : implode( ' ', $w ); }
function wp_html_excerpt( $s, $l, $m = '' ) { return mb_substr( $s, 0, $l ); }
function wp_json_encode( $d ) { return json_encode( $d ); }
function wp_parse_url( $u, $c = -1 ) { return parse_url( $u, $c ); }
function checked( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? ' checked=\'checked\'' : ''; if ( $echo ) { echo $r; } return $r; }
function disabled( $a, $b = true, $echo = true ) { $r = ( (string) $a === (string) $b ) ? ' disabled' : ''; if ( $echo ) { echo $r; } return $r; }
function is_wp_error( $t ) { return $t instanceof WP_Error; }
function get_status_header_desc( $c ) { return 'OK'; }
function current_time( $t ) { return date( 'Y-m-d H:i:s' ); }
function wp_doing_cron() { return $GLOBALS['W']['cron_running']; }
function strip_shortcodes( $c ) { return preg_replace( '/\[[^\]]+\]/', '', $c ); }
function site_url( $p = '' ) { return 'https://shop.test' . $p; }
function admin_url( $p = '' ) { return 'https://shop.test/wp-admin/' . $p; }
function plugin_dir_path( $f ) { return trailingslashit( dirname( $f ) ); }
function plugin_dir_url( $f ) { return 'https://shop.test/wp-content/plugins/linkpey/'; }
function get_bloginfo( $k ) { return 'فروشگاه تست'; }
function wp_get_theme() { return (object) array( 'Name' => 'T' ); }
function get_mu_plugins() { return array(); }

// hooks
function add_action( $h, $cb, $p = 10, $a = 1 ) { $GLOBALS['W']['actions'][ $h ][ $p ][] = array( $cb, $a ); return true; }
function add_filter( $h, $cb, $p = 10, $a = 1 ) { return add_action( $h, $cb, $p, $a ); }
function do_action( $h, ...$args ) {
	if ( empty( $GLOBALS['W']['actions'][ $h ] ) ) { return; }
	ksort( $GLOBALS['W']['actions'][ $h ] );
	foreach ( $GLOBALS['W']['actions'][ $h ] as $cbs ) { foreach ( $cbs as $c ) { call_user_func_array( $c[0], array_slice( $args, 0, $c[1] ) ); } }
}
function apply_filters( $h, $v, ...$args ) {
	if ( empty( $GLOBALS['W']['actions'][ $h ] ) ) { return $v; }
	ksort( $GLOBALS['W']['actions'][ $h ] );
	foreach ( $GLOBALS['W']['actions'][ $h ] as $cbs ) { foreach ( $cbs as $c ) { $v = call_user_func_array( $c[0], array_slice( array_merge( array( $v ), $args ), 0, $c[1] ) ); } }
	return $v;
}
function register_deactivation_hook( $f, $cb ) { $GLOBALS['W']['deactivation'] = $cb; }

// options / transients / meta
function get_option( $k, $d = false ) { return array_key_exists( $k, $GLOBALS['W']['options'] ) ? $GLOBALS['W']['options'][ $k ] : $d; }
function update_option( $k, $v ) { $GLOBALS['W']['options'][ $k ] = $v; return true; }
function delete_option( $k ) { unset( $GLOBALS['W']['options'][ $k ] ); return true; }
function get_transient( $k ) { return isset( $GLOBALS['W']['transients'][ $k ] ) ? $GLOBALS['W']['transients'][ $k ] : false; }
function set_transient( $k, $v, $e = 0 ) { $GLOBALS['W']['transients'][ $k ] = $v; return true; }
function delete_transient( $k ) { unset( $GLOBALS['W']['transients'][ $k ] ); return true; }
function get_post_meta( $id, $k = '', $single = false ) { $v = isset( $GLOBALS['W']['postmeta'][ $id ][ $k ] ) ? $GLOBALS['W']['postmeta'][ $id ][ $k ] : null; return null === $v ? ( $single ? '' : array() ) : $v; }
function update_post_meta( $id, $k, $v ) { $GLOBALS['W']['postmeta'][ $id ][ $k ] = $v; return true; }
function add_post_meta( $id, $k, $v, $unique = false ) { if ( $unique && isset( $GLOBALS['W']['postmeta'][ $id ][ $k ] ) ) { return false; } $GLOBALS['W']['postmeta'][ $id ][ $k ] = $v; return true; }
function delete_post_meta( $id, $k ) { unset( $GLOBALS['W']['postmeta'][ $id ][ $k ] ); return true; }
function delete_metadata( $type, $id, $k, $v = '', $all = false ) { if ( 'post' === $type ) { foreach ( $GLOBALS['W']['postmeta'] as &$m ) { unset( $m[ $k ] ); } } else { foreach ( $GLOBALS['W']['usermeta'] as &$m ) { unset( $m[ $k ] ); } } return true; }
function get_user_meta( $u, $k, $s = false ) { return isset( $GLOBALS['W']['usermeta'][ $u ][ $k ] ) ? $GLOBALS['W']['usermeta'][ $u ][ $k ] : ''; }
function update_user_meta( $u, $k, $v ) { $GLOBALS['W']['usermeta'][ $u ][ $k ] = $v; return true; }
function get_current_user_id() { return 1; }
function current_user_can( $cap, $id = null ) { return $GLOBALS['W']['caps']; }

// posts
function get_post( $id ) { return isset( $GLOBALS['W']['posts'][ (int) $id ] ) ? $GLOBALS['W']['posts'][ (int) $id ] : null; }
function clean_post_cache( $id ) {}
function wp_is_post_revision( $p ) { return false; }
function wp_is_post_autosave( $p ) { return false; }
function get_the_title( $p ) { $p = is_object( $p ) ? $p : get_post( $p ); return $p->post_title; }
function has_excerpt( $p ) { return '' !== $p->post_excerpt; }
function get_the_excerpt( $p ) { return $p->post_excerpt; }
function get_permalink( $p ) { $p = is_object( $p ) ? $p : get_post( $p ); return 'https://shop.test/?p=' . $p->ID; }
function wp_get_shortlink( $id ) { return 'https://shop.test/?p=' . $id; }
function get_the_author_meta( $f, $u ) { return 'مدیر'; }
function taxonomy_exists( $t ) { return true; }
function get_the_terms( $id, $tax ) { return isset( $GLOBALS['W']['terms'][ $id ][ $tax ] ) ? array_map( function ( $n ) { return (object) array( 'name' => $n ); }, $GLOBALS['W']['terms'][ $id ][ $tax ] ) : false; }
function get_post_types( $args, $out ) {
	return array(
		'post' => new WP_Post_Type( 'post', 'نوشته‌ها', 'نوشته' ),
		'page' => new WP_Post_Type( 'page', 'برگه‌ها', 'برگه' ),
		'attachment' => new WP_Post_Type( 'attachment', 'رسانه', 'رسانه' ),
		'product' => new WP_Post_Type( 'product', 'محصولات', 'محصول' ),
	);
}
function get_post_thumbnail_id( $p ) { return (int) get_post_meta( $p->ID, '_thumbnail_id', true ); }
function get_attached_media( $type, $id ) { return array(); }
function attachment_url_to_postid( $url ) { foreach ( $GLOBALS['W']['attachments'] as $aid => $a ) { if ( $a['url'] === $url ) { return $aid; } } return 0; }
function wp_attachment_is( $type, $id ) { return isset( $GLOBALS['W']['attachments'][ $id ] ); }
function get_attached_file( $id ) { return $GLOBALS['W']['attachments'][ $id ]['file']; }
function wp_get_attachment_metadata( $id ) { return $GLOBALS['W']['attachments'][ $id ]['meta']; }
function get_post_mime_type( $id ) { return $GLOBALS['W']['attachments'][ $id ]['mime']; }
function wp_get_upload_dir() { return array( 'basedir' => UPLOADS ); }
function wp_check_filetype( $f ) { $e = strtolower( pathinfo( $f, PATHINFO_EXTENSION ) ); $m = array( 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'avif' => 'image/avif' ); return array( 'ext' => $e, 'type' => isset( $m[ $e ] ) ? $m[ $e ] : false ); }

// cron
function wp_schedule_single_event( $ts, $hook, $args = array() ) { $GLOBALS['W']['cron'][] = array( 'ts' => $ts, 'hook' => $hook, 'args' => $args ); return true; }
function wp_next_scheduled( $hook, $args = array() ) { foreach ( $GLOBALS['W']['cron'] as $e ) { if ( $e['hook'] === $hook && $e['args'] == $args ) { return $e['ts']; } } return false; }
function wp_clear_scheduled_hook( $hook, $args = array() ) { $GLOBALS['W']['cron'] = array_values( array_filter( $GLOBALS['W']['cron'], function ( $e ) use ( $hook, $args ) { return ! ( $e['hook'] === $hook && $e['args'] == $args ); } ) ); return 1; }
function wp_unschedule_hook( $hook ) { $GLOBALS['W']['cron'] = array_values( array_filter( $GLOBALS['W']['cron'], function ( $e ) use ( $hook ) { return $e['hook'] !== $hook; } ) ); return 1; }
function run_cron_all() { $GLOBALS['W']['cron_running'] = true; $events = $GLOBALS['W']['cron']; $GLOBALS['W']['cron'] = array(); foreach ( $events as $e ) { do_action( $e['hook'], ...$e['args'] ); } $GLOBALS['W']['cron_running'] = false; }

// nonces / ajax
function wp_create_nonce( $a ) { return 'n:' . $a; }
function wp_verify_nonce( $n, $a ) { return $n === 'n:' . $a ? 1 : false; }
function check_ajax_referer( $a, $field ) { if ( ( isset( $_POST[ $field ] ) ? $_POST[ $field ] : '' ) !== 'n:' . $a ) { throw new JsonExit( false, 'bad nonce ' . $a, 403 ); } return 1; }
function check_admin_referer( $a ) { if ( ( isset( $_REQUEST['_wpnonce'] ) ? $_REQUEST['_wpnonce'] : '' ) !== 'n:' . $a ) { throw new Exception( 'bad admin nonce ' . $a ); } return 1; }
function wp_nonce_field( $a, $name = '_wpnonce' ) { echo '<input type="hidden" name="' . $name . '" value="n:' . $a . '" />'; }
function wp_nonce_url( $url, $a ) { return $url . '&_wpnonce=n:' . $a; }
function wp_send_json_success( $d = null, $s = null ) { throw new JsonExit( true, $d, $s ); }
function wp_send_json_error( $d = null, $s = null ) { throw new JsonExit( false, $d, $s ); }
function wp_safe_redirect( $u ) { $GLOBALS['W']['redirect'] = $u; throw new RedirectExit( $u ); }

// admin UI
function add_options_page( ...$a ) {}
function add_meta_box( $id, $t, $cb, $screen, $ctx, $prio ) { $GLOBALS['W']['metaboxes'][ $screen ] = $cb; }
function register_setting( $group, $name, $args ) { $GLOBALS['W']['settings'][ $name ] = $args; }
function settings_fields( $g ) { echo '<input type="hidden" name="option_page" value="' . $g . '" />'; wp_nonce_field( $g . '-options' ); }
function submit_button( $t = '' ) { echo '<button type="submit">' . $t . '</button>'; }
function wp_enqueue_style( ...$a ) {}
function wp_enqueue_script( ...$a ) {}
function wp_localize_script( $h, $name, $data ) { $GLOBALS['W']['localized'][ $name ] = $data; }
function wp_add_privacy_policy_content( ...$a ) {}

// HTTP
function wp_remote_request( $url, $args ) {
	$GLOBALS['W']['http'][] = array( 'url' => $url, 'args' => $args );
	$r = call_user_func( $GLOBALS['W']['http_responder'], $url, $args );
	return $r;
}
function wp_remote_retrieve_response_code( $r ) { return is_array( $r ) ? $r['response']['code'] : ''; }
function wp_remote_retrieve_body( $r ) { return is_array( $r ) ? $r['body'] : ''; }
function wp_remote_retrieve_header( $r, $h ) { return isset( $r['headers'][ $h ] ) ? $r['headers'][ $h ] : ''; }
function http_json( $code, $data ) { return array( 'response' => array( 'code' => $code ), 'body' => json_encode( $data ), 'headers' => array( 'content-type' => 'application/json' ) ); }

// WooCommerce
class WC_Product_Mock {
	public $d; public function __construct( $d ) { $this->d = $d; }
	public function get_price() { return $this->d['price']; }
	public function get_price_html() { return $this->d['price_html']; }
	public function get_regular_price() { return $this->d['regular']; }
	public function get_sale_price() { return $this->d['sale']; }
	public function is_on_sale() { return '' !== $this->d['sale']; }
	public function get_sku() { return $this->d['sku']; }
	public function managing_stock() { return true; }
	public function get_stock_status() { return 'instock'; }
	public function is_in_stock() { return $this->d['in_stock']; }
	public function get_short_description() { return $this->d['short']; }
}
function wc_get_product( $id ) { return isset( $GLOBALS['W']['products'][ $id ] ) ? new WC_Product_Mock( $GLOBALS['W']['products'][ $id ] ) : false; }
function wc_price( $p ) { return '<span class="woocommerce-Price-amount amount"><bdi>' . number_format( (float) $p ) . '&nbsp;<span class="woocommerce-Price-currencySymbol">تومان</span></bdi></span>'; }

// the_content filter like WordPress (wpautop-ish)
add_filter( 'the_content', function ( $c ) { return $c; } );

/** wp_insert_post-like status change. */
function wp_publish( $post, $old = 'draft' ) {
	$GLOBALS['W']['posts'][ $post->ID ] = $post;
	$post->post_status = 'publish';
	do_action( 'transition_post_status', 'publish', $old, $post );
}
