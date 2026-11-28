<?php
/**
 * Server-Sent Events parser for MCP Streamable HTTP replies.
 *
 * @package SarZar
 */

defined( 'ABSPATH' ) || exit;

/**
 * Parses a complete text/event-stream body into JSON-RPC messages.
 */
class Sar_Mcp_Sse {

	/**
	 * Parses an SSE body into a list of events.
	 *
	 * @param string $body Raw body.
	 * @return array<int,array{event:string,id:string,data:string}>
	 */
	public static function parse_events( $body ) {
		$body   = str_replace( array( "\r\n", "\r" ), "\n", (string) $body );
		$blocks = preg_split( "/\n\n+/", $body );
		$events = array();
		if ( false === $blocks ) {
			return $events;
		}
		foreach ( $blocks as $block ) {
			$event = array(
				'event' => 'message',
				'id'    => '',
				'data'  => '',
			);
			$data  = array();
			foreach ( explode( "\n", $block ) as $line ) {
				if ( '' === $line || ':' === $line[0] ) {
					continue;
				}
				$pos   = strpos( $line, ':' );
				$field = false === $pos ? $line : substr( $line, 0, $pos );
				$value = false === $pos ? '' : substr( $line, $pos + 1 );
				if ( '' !== $value && ' ' === $value[0] ) {
					$value = substr( $value, 1 );
				}
				if ( 'data' === $field ) {
					$data[] = $value;
				} elseif ( 'event' === $field ) {
					$event['event'] = $value;
				} elseif ( 'id' === $field ) {
					$event['id'] = $value;
				}
			}
			if ( empty( $data ) ) {
				continue;
			}
			$event['data'] = implode( "\n", $data );
			$events[]      = $event;
		}
		return $events;
	}

	/**
	 * Decodes all JSON-RPC messages contained in an SSE body.
	 *
	 * @param string $body Raw body.
	 * @return array<int,array<string,mixed>>
	 */
	public static function parse_messages( $body ) {
		$messages = array();
		foreach ( self::parse_events( $body ) as $event ) {
			if ( 'message' !== $event['event'] ) {
				continue;
			}
			$decoded = json_decode( $event['data'], true );
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			// A single SSE event may carry a JSON-RPC batch.
			if ( isset( $decoded[0] ) && is_array( $decoded[0] ) ) {
				foreach ( $decoded as $item ) {
					if ( is_array( $item ) ) {
						$messages[] = $item;
					}
				}
			} else {
				$messages[] = $decoded;
			}
		}
		return $messages;
	}

	/**
	 * Picks the response (result or error) whose id matches the request id.
	 *
	 * @param string     $body Raw SSE body.
	 * @param int|string $id   JSON-RPC request id.
	 * @return array<string,mixed>|null
	 */
	public static function find_response( $body, $id ) {
		foreach ( self::parse_messages( $body ) as $message ) {
			if ( isset( $message['id'] ) && (string) $message['id'] === (string) $id
				&& ( array_key_exists( 'result', $message ) || array_key_exists( 'error', $message ) ) ) {
				return $message;
			}
		}
		return null;
	}
}
