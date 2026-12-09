<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the text and images of a post for LinkPey.
 *
 * The text comes from a template with placeholders such as {title}, {excerpt}, {link}, {price}.
 * A line whose placeholders all turn out empty is dropped, so "قیمت: {price}" disappears for a
 * post without a price.
 */
class LinkPey_Message_Builder {

	/** Largest image the LinkPey API accepts (adminyar/services/api_channel_send.py). */
	const MAX_IMAGE_BYTES = 10485760; // 10 MB

	/** The API cuts the caption of a single photo at 1500 and of an album at 1000 characters. */
	const MAX_CAPTION_SINGLE = 1500;
	const MAX_CAPTION_ALBUM  = 1000;

	/** Placeholders shortened (in this order) when the text is too long. */
	private static $shrinkable = array( 'content', 'excerpt' );

	/**
	 * Placeholders offered in the settings page.
	 *
	 * @return array<string,string> placeholder => description
	 */
	public static function placeholders( $post_type = '' ) {
		$list = array(
			'{title}'     => __( 'عنوان', 'linkpey' ),
			'{excerpt}'   => __( 'خلاصه', 'linkpey' ),
			'{content}'   => __( 'متن کامل', 'linkpey' ),
			'{link}'      => __( 'لینک مطلب', 'linkpey' ),
			'{shortlink}' => __( 'لینک کوتاه', 'linkpey' ),
			'{categories}' => __( 'دسته‌ها', 'linkpey' ),
			'{tags}'      => __( 'برچسب‌ها', 'linkpey' ),
			'{hashtags}'  => __( 'برچسب‌ها به‌صورت هشتگ', 'linkpey' ),
			'{author}'    => __( 'نویسنده', 'linkpey' ),
			'{site_name}' => __( 'نام سایت', 'linkpey' ),
		);

		if ( 'product' === $post_type || '' === $post_type ) {
			$list += array(
				'{price}'         => __( 'قیمت فعلی (ووکامرس)', 'linkpey' ),
				'{regular_price}' => __( 'قیمت اصلی (ووکامرس)', 'linkpey' ),
				'{sale_price}'    => __( 'قیمت حراج (ووکامرس)', 'linkpey' ),
				'{sku}'           => __( 'شناسه محصول (ووکامرس)', 'linkpey' ),
				'{stock}'         => __( 'وضعیت موجودی (ووکامرس)', 'linkpey' ),
			);
		}

		return $list;
	}

	public static function default_template( $post_type ) {
		if ( 'product' === $post_type ) {
			return "🛍 {title}\n\n{excerpt}\n\n💰 قیمت: {price}\n\n🛒 خرید: {link}\n\n{hashtags}";
		}
		return "{title}\n\n{excerpt}\n\n🔗 {link}\n\n{hashtags}";
	}

	/**
	 * Template for the checkboxes of the editor metabox.
	 *
	 * @param array<string,bool> $options include_title, include_excerpt, include_content, include_link.
	 */
	public static function template_from_options( $options, $post_type ) {
		$lines = array();
		if ( ! empty( $options['include_title'] ) ) {
			$lines[] = '{title}';
			if ( 'product' === $post_type ) {
				$lines[] = 'قیمت: {price}';
			}
		}
		if ( ! empty( $options['include_excerpt'] ) ) {
			$lines[] = '{excerpt}';
		}
		if ( ! empty( $options['include_content'] ) ) {
			$lines[] = '{content}';
		}
		if ( ! empty( $options['include_link'] ) ) {
			$lines[] = '{link}';
		}
		return implode( "\n\n", $lines );
	}

	/**
	 * Text of the metabox checkboxes (manual send and preview).
	 */
	public static function build( WP_Post $post, $options, $image_count = 0 ) {
		$template = self::template_from_options( $options, $post->post_type );
		return self::render( $post, $template, $image_count );
	}

	/**
	 * Fill a template for a post and fit it in what the API sends whole.
	 *
	 * @param int $image_count Number of images sent with it (caption limits differ).
	 */
	public static function render( WP_Post $post, $template, $image_count = 0 ) {
		$values = self::values( $post );
		$limit  = self::max_length( $image_count );

		$text = self::fill( $template, $values );
		if ( mb_strlen( $text, 'UTF-8' ) <= $limit ) {
			return $text;
		}

		// Shorten the long fields so the link and the other lines stay whole.
		foreach ( self::$shrinkable as $key ) {
			if ( '' === $values[ $key ] ) {
				continue;
			}
			$without = $values;
			$without[ $key ] = '';
			$room = $limit - mb_strlen( self::fill( $template, $without ), 'UTF-8' ) - 2;
			$values[ $key ] = $room > 20 ? rtrim( mb_substr( $values[ $key ], 0, $room - 1, 'UTF-8' ) ) . '…' : '';

			$text = self::fill( $template, $values );
			if ( mb_strlen( $text, 'UTF-8' ) <= $limit ) {
				return $text;
			}
		}

		return mb_substr( $text, 0, $limit, 'UTF-8' );
	}

	public static function max_length( $image_count ) {
		if ( $image_count >= 2 ) {
			return self::MAX_CAPTION_ALBUM;
		}
		if ( 1 === (int) $image_count ) {
			return self::MAX_CAPTION_SINGLE;
		}
		return LINKPEY_MAX_MESSAGE_LENGTH;
	}

	private static function fill( $template, array $values ) {
		$template = str_replace( array( "\r\n", "\r" ), "\n", (string) $template );
		$out      = array();

		foreach ( explode( "\n", $template ) as $line ) {
			if ( ! preg_match_all( '/\{([a-z_]+)\}/', $line, $matches ) ) {
				$out[] = $line;
				continue;
			}

			$has_value = false;
			foreach ( $matches[1] as $key ) {
				// An unknown {word} is plain text, so it keeps the line.
				if ( ! isset( $values[ $key ] ) || '' !== $values[ $key ] ) {
					$has_value = true;
				}
			}
			if ( ! $has_value ) {
				continue; // every placeholder of this line is empty: drop the line (and its label)
			}

			$out[] = preg_replace_callback(
				'/\{([a-z_]+)\}/',
				function ( $m ) use ( $values ) {
					return isset( $values[ $m[1] ] ) ? $values[ $m[1] ] : $m[0];
				},
				$line
			);
		}

		$text = implode( "\n", $out );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		$text = preg_replace( "/\n{3,}/", "\n\n", $text );
		return trim( $text );
	}

	/**
	 * @return array<string,string>
	 */
	private static function values( WP_Post $post ) {
		$is_published = 'publish' === $post->post_status;

		$values = array(
			'title'         => trim( html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' ) ),
			'excerpt'       => self::get_excerpt( $post ),
			'content'       => self::get_plain_content( $post ),
			'link'          => $is_published ? (string) get_permalink( $post ) : '',
			'shortlink'     => $is_published ? (string) wp_get_shortlink( $post->ID ) : '',
			'categories'    => '',
			'tags'          => '',
			'hashtags'      => '',
			'author'        => (string) get_the_author_meta( 'display_name', $post->post_author ),
			'site_name'     => html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ),
			'price'         => '',
			'regular_price' => '',
			'sale_price'    => '',
			'sku'           => '',
			'stock'         => '',
		);

		$category_tax = 'product' === $post->post_type ? 'product_cat' : 'category';
		$tag_tax      = 'product' === $post->post_type ? 'product_tag' : 'post_tag';
		$values['categories'] = implode( '، ', self::term_names( $post->ID, $category_tax ) );
		$tags                 = self::term_names( $post->ID, $tag_tax );
		$values['tags']       = implode( '، ', $tags );
		$values['hashtags']   = implode( ' ', array_filter( array_map( array( __CLASS__, 'to_hashtag' ), $tags ) ) );

		if ( 'product' === $post->post_type ) {
			$values = array_merge( $values, self::product_values( $post ) );
		}

		/**
		 * Filter the placeholder values of a post (add your own {key}).
		 *
		 * @param array<string,string> $values
		 * @param WP_Post              $post
		 */
		$values = apply_filters( 'linkpey_template_values', $values, $post );

		return array_map( 'strval', $values );
	}

	/**
	 * @return array<string,string>
	 */
	private static function product_values( WP_Post $post ) {
		$values = array();
		if ( ! function_exists( 'wc_get_product' ) ) {
			return $values;
		}

		$product = wc_get_product( $post->ID );
		if ( ! $product ) {
			return $values;
		}

		if ( '' !== (string) $product->get_price() ) {
			// Variable products: the range ("۱۰۰ – ۲۰۰ تومان") from the price HTML.
			$values['price'] = self::plain_price( $product->get_price_html() );
		}
		if ( '' !== (string) $product->get_regular_price() ) {
			$values['regular_price'] = self::plain_price( wc_price( $product->get_regular_price() ) );
		}
		if ( $product->is_on_sale() && '' !== (string) $product->get_sale_price() ) {
			$values['sale_price'] = self::plain_price( wc_price( $product->get_sale_price() ) );
		}
		$values['sku'] = (string) $product->get_sku();

		if ( $product->managing_stock() || $product->get_stock_status() ) {
			$values['stock'] = $product->is_in_stock() ? __( 'موجود', 'linkpey' ) : __( 'ناموجود', 'linkpey' );
		}

		$short = trim( wp_strip_all_tags( (string) $product->get_short_description() ) );
		if ( '' !== $short ) {
			$values['excerpt'] = html_entity_decode( $short, ENT_QUOTES, 'UTF-8' );
		}

		return $values;
	}

	private static function plain_price( $html ) {
		// Sale prices are shown as <del>old</del> <ins>new</ins>; keep only the current price.
		$html = preg_replace( '#<del[^>]*>.*?</del>#is', '', (string) $html );
		$html = preg_replace( '#<span class="screen-reader-text">.*?</span>#is', '', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * @return string[]
	 */
	private static function term_names( $post_id, $taxonomy ) {
		if ( ! taxonomy_exists( $taxonomy ) ) {
			return array();
		}
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		return array_values(
			array_filter(
				array_map(
					function ( $term ) {
						return html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
					},
					$terms
				)
			)
		);
	}

	private static function to_hashtag( $name ) {
		$tag = preg_replace( '/[^\p{L}\p{N}_]+/u', '_', trim( (string) $name ) );
		$tag = trim( (string) $tag, '_' );
		return '' === $tag ? '' : '#' . $tag;
	}

	public static function count_images( WP_Post $post ) {
		return count( self::collect_image_attachment_ids( $post ) );
	}

	/**
	 * @return array<int,array{content_type:string,data:string}>
	 */
	public static function collect_image_files( WP_Post $post, $max = LINKPEY_MAX_ALBUM_ITEMS ) {
		$files = array();

		foreach ( self::collect_image_attachment_ids( $post ) as $attachment_id ) {
			$file = self::attachment_to_media_file( $attachment_id );
			if ( $file ) {
				$files[] = $file;
			}
			if ( count( $files ) >= $max ) {
				break;
			}
		}

		return $files;
	}

	public static function collect_image_attachment_ids( WP_Post $post ) {
		$ids  = array();
		$seen = array();

		$featured_id = get_post_thumbnail_id( $post );
		if ( $featured_id ) {
			self::add_attachment_id( $featured_id, $ids, $seen );
		}

		// WooCommerce product gallery.
		if ( 'product' === $post->post_type ) {
			$gallery = (string) get_post_meta( $post->ID, '_product_image_gallery', true );
			foreach ( array_filter( array_map( 'absint', explode( ',', $gallery ) ) ) as $attachment_id ) {
				self::add_attachment_id( $attachment_id, $ids, $seen );
			}
		}

		$attached_images = get_attached_media( 'image', $post->ID );
		foreach ( $attached_images as $attachment ) {
			self::add_attachment_id( $attachment->ID, $ids, $seen );
		}

		if ( preg_match_all( '/\[gallery[^\]]*ids=["\']([^"\']+)["\']/i', $post->post_content, $gallery_matches ) ) {
			foreach ( $gallery_matches[1] as $ids_string ) {
				$gallery_ids = array_map( 'absint', explode( ',', $ids_string ) );
				foreach ( $gallery_ids as $attachment_id ) {
					self::add_attachment_id( $attachment_id, $ids, $seen );
				}
			}
		}

		// Block editor images carry their attachment id in the block comment/class.
		if ( preg_match_all( '/wp-image-(\d+)/', $post->post_content, $block_matches ) ) {
			foreach ( $block_matches[1] as $attachment_id ) {
				self::add_attachment_id( $attachment_id, $ids, $seen );
			}
		}

		if ( preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\']/i', $post->post_content, $matches ) ) {
			foreach ( $matches[1] as $url ) {
				self::add_content_image_id( $url, $ids, $seen );
			}
		}

		return array_slice( $ids, 0, LINKPEY_MAX_ALBUM_ITEMS );
	}

	private static function add_attachment_id( $attachment_id, array &$ids, array &$seen ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || ! wp_attachment_is( 'image', $attachment_id ) ) {
			return;
		}

		if ( empty( $seen[ $attachment_id ] ) ) {
			$ids[]                  = $attachment_id;
			$seen[ $attachment_id ] = true;
		}
	}

	private static function add_content_image_id( $url, array &$ids, array &$seen ) {
		$url = esc_url_raw( $url );
		if ( ! $url ) {
			return;
		}

		$attachment_id = attachment_url_to_postid( $url );
		if ( ! $attachment_id ) {
			// A resized copy ("photo-1024x768.jpg"): look up the original.
			$original = preg_replace( '/-\d+x\d+(?=\.[a-z0-9]+$)/i', '', $url );
			if ( $original !== $url ) {
				$attachment_id = attachment_url_to_postid( $original );
			}
		}
		if ( ! $attachment_id || ! wp_attachment_is( 'image', $attachment_id ) ) {
			return;
		}

		self::add_attachment_id( $attachment_id, $ids, $seen );
	}

	/**
	 * Candidate files of an attachment: the "large" size first (much smaller than the original
	 * camera photo, so it fits the per-file limit of the LinkPey plan), then the original.
	 *
	 * @return array<int,array{path:string,mime:string}>
	 */
	private static function attachment_candidates( $attachment_id ) {
		$original = get_attached_file( $attachment_id );
		if ( ! $original ) {
			return array();
		}

		$candidates = array();
		$size       = apply_filters( 'linkpey_image_size', 'large' );
		$meta       = wp_get_attachment_metadata( $attachment_id );
		if ( is_array( $meta ) && ! empty( $meta['sizes'][ $size ]['file'] ) ) {
			$candidates[] = array(
				'path' => trailingslashit( dirname( $original ) ) . $meta['sizes'][ $size ]['file'],
				'mime' => ! empty( $meta['sizes'][ $size ]['mime-type'] ) ? $meta['sizes'][ $size ]['mime-type'] : '',
			);
		}

		$candidates[] = array(
			'path' => $original,
			'mime' => (string) get_post_mime_type( $attachment_id ),
		);

		return $candidates;
	}

	private static function attachment_to_media_file( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id || ! wp_attachment_is( 'image', $attachment_id ) ) {
			return null;
		}

		$uploads   = wp_get_upload_dir();
		$real_base = ! empty( $uploads['basedir'] ) ? realpath( $uploads['basedir'] ) : false;
		$max_bytes = (int) apply_filters( 'linkpey_max_image_bytes', self::MAX_IMAGE_BYTES );

		foreach ( self::attachment_candidates( $attachment_id ) as $candidate ) {
			$real_path = realpath( $candidate['path'] );
			if ( ! $real_path || ! $real_base || 0 !== strpos( $real_path, $real_base ) || ! is_readable( $real_path ) ) {
				continue;
			}

			$mime = $candidate['mime'];
			if ( '' === $mime ) {
				$check = wp_check_filetype( $real_path );
				$mime  = (string) $check['type'];
			}
			if ( ! self::is_allowed_image_mime( $mime ) ) {
				continue;
			}

			$size = filesize( $real_path );
			if ( false === $size || $size <= 0 || $size > $max_bytes ) {
				continue;
			}

			$data = file_get_contents( $real_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( false === $data ) {
				continue;
			}

			return array(
				'content_type' => strtolower( $mime ),
				'data'         => base64_encode( $data ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
			);
		}

		return null;
	}

	private static function is_allowed_image_mime( $mime ) {
		$allowed = array(
			'image/jpeg',
			'image/png',
			'image/webp',
			'image/gif',
		);

		return in_array( strtolower( (string) $mime ), $allowed, true );
	}

	private static function get_excerpt( WP_Post $post ) {
		if ( has_excerpt( $post ) ) {
			return trim( html_entity_decode( wp_strip_all_tags( get_the_excerpt( $post ) ), ENT_QUOTES, 'UTF-8' ) );
		}

		$content = self::get_plain_content( $post );
		return trim( wp_trim_words( $content, 55, '…' ) );
	}

	private static function get_plain_content( WP_Post $post ) {
		$content = (string) $post->post_content;
		// the_content runs shortcodes and blocks; page builders may print or break in cron, so guard it.
		if ( ! wp_doing_cron() || apply_filters( 'linkpey_apply_the_content_in_cron', true ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core filter required to render post content.
			$content = apply_filters( 'the_content', $content );
		}
		$content = strip_shortcodes( $content );
		$content = preg_replace( '#<(br|/p|/div|/li|/h[1-6])[^>]*>#i', "$0\n", $content );
		$content = wp_strip_all_tags( $content );
		$content = html_entity_decode( $content, ENT_QUOTES, 'UTF-8' );
		$content = preg_replace( "/[ \t]+\n/", "\n", $content );
		return trim( preg_replace( "/\n{3,}/", "\n\n", $content ) );
	}
}
