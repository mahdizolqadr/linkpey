<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends one post to several LinkPey channels and keeps the send history of the post.
 * Used by the editor metabox (manual) and by the automatic send on publish.
 */
class LinkPey_Sender {

	const HISTORY_META = '_linkpey_send_history';

	/**
	 * @param WP_Post                              $post
	 * @param array<int,array<string,string>>      $channels    platform, entity_id, title, platform_display_name.
	 * @param string                               $message
	 * @param array<int,array<string,string>>      $media_files
	 * @param string                               $source      'manual' | 'auto'.
	 * @return array{results:array,success:int,total:int}|WP_Error
	 */
	public static function send( WP_Post $post, array $channels, $message, array $media_files, $source = 'manual' ) {
		$client = new LinkPey_Api_Client();
		if ( ! $client->has_token() ) {
			return new WP_Error( 'linkpey_no_token', __( 'API Token تنظیم نشده است.', 'linkpey' ) );
		}

		$results = array();
		$success = 0;
		$seen    = array();

		foreach ( $channels as $channel ) {
			$platform = LinkPey_Platform::normalize( isset( $channel['platform'] ) ? $channel['platform'] : '' );
			$chat_id  = isset( $channel['entity_id'] ) ? (string) $channel['entity_id'] : '';
			if ( '' === $platform || '' === $chat_id ) {
				continue;
			}

			$dedupe_key = $platform . ':' . $chat_id;
			if ( isset( $seen[ $dedupe_key ] ) ) {
				continue;
			}
			$seen[ $dedupe_key ] = true;

			$title            = ! empty( $channel['title'] ) ? $channel['title'] : $chat_id;
			$platform_display = ! empty( $channel['platform_display_name'] ) ? $channel['platform_display_name'] : $platform;

			$response = $client->send_to_channel( $platform, $chat_id, $message, $media_files );
			if ( is_wp_error( $response ) ) {
				$error_detail = LinkPey_Api_Client::format_error_for_admin( $response );
				$fail_message = $error_detail['message'];
				if ( ! empty( $error_detail['hint'] ) ) {
					$fail_message .= ' ' . $error_detail['hint'];
				}
				$results[] = array(
					'channel'               => $title,
					'platform'              => $platform,
					'platform_display_name' => $platform_display,
					'success'               => false,
					'message'               => $fail_message,
					'transport_error'       => 'linkpey_http_error' === $response->get_error_code(),
				);
				continue;
			}

			$success++;
			$results[] = array(
				'channel'               => $title,
				'platform'              => $platform,
				'platform_display_name' => $platform_display,
				'success'               => true,
				'message'               => isset( $response['message'] ) ? sanitize_text_field( $response['message'] ) : __( 'ارسال شد', 'linkpey' ),
			);
		}

		if ( empty( $results ) ) {
			return new WP_Error( 'linkpey_no_channels', __( 'هیچ کانال معتبری برای ارسال انتخاب نشده است.', 'linkpey' ) );
		}

		self::add_history( $post->ID, $message, $success, $results, $source );

		return array(
			'results' => $results,
			'success' => $success,
			'total'   => count( $results ),
		);
	}

	private static function add_history( $post_id, $message, $success, array $results, $source ) {
		$history = get_post_meta( $post_id, self::HISTORY_META, true );
		if ( ! is_array( $history ) ) {
			$history = array();
		}

		$history[] = array(
			'time'    => current_time( 'mysql' ),
			'source'  => $source,
			'message' => $message,
			'success' => $success,
			'total'   => count( $results ),
			'results' => $results,
		);

		update_post_meta( $post_id, self::HISTORY_META, array_slice( $history, -20 ) );
	}

	/**
	 * Channels (with titles) for stored "platform:entity_id" keys.
	 *
	 * @param string[] $keys
	 * @return array<int,array<string,string>>
	 */
	public static function channels_from_keys( array $keys ) {
		$known  = array();
		$client = new LinkPey_Api_Client();
		$list   = $client->get_channels( false );
		if ( is_array( $list ) ) {
			foreach ( $list as $channel ) {
				if ( ! is_array( $channel ) || empty( $channel['platform'] ) || ! isset( $channel['entity_id'] ) ) {
					continue;
				}
				$known[ LinkPey_Platform::normalize( $channel['platform'] ) . ':' . $channel['entity_id'] ] = $channel;
			}
		}

		$channels = array();
		foreach ( $keys as $key ) {
			$parts = explode( ':', (string) $key, 2 );
			if ( 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] ) {
				continue;
			}
			$info       = isset( $known[ $key ] ) ? $known[ $key ] : array();
			$channels[] = array(
				'platform'              => $parts[0],
				'entity_id'             => $parts[1],
				'title'                 => ! empty( $info['title'] ) ? $info['title'] : ( ! empty( $info['username'] ) ? $info['username'] : $parts[1] ),
				'platform_display_name' => ! empty( $info['platform_display_name'] ) ? $info['platform_display_name'] : $parts[0],
			);
		}

		return $channels;
	}
}
