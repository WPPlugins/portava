<?php
/**
 * HTTP client for the Portava Embed API.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Api_Client' ) ) {

	class Portava_Api_Client {

		/**
		 * GET a Portava Embed API path.
		 *
		 * @param string $path Path starting with a slash, e.g. '/api/embed/v1/events'.
		 * @param array  $args Query string arguments.
		 * @return array|WP_Error Decoded JSON object on success; a typed WP_Error
		 *                        otherwise. Never throws.
		 */
		public function get( $path, array $args = array() ) {
			$api_key = Portava_Settings::get_api_key();

			if ( '' === $api_key ) {
				return new WP_Error(
					'portava_not_configured',
					__( 'Portava is not connected yet. Add your embed API key under Settings → Portava.', 'portava' )
				);
			}

			$url = Portava_Settings::get_api_base() . '/' . ltrim( (string) $path, '/' );
			if ( $args ) {
				$url .= '?' . http_build_query( $args, '', '&' );
			}

			$response = wp_remote_get(
				$url,
				array(
					// Cold-cache page renders block on this call; a slow API must not take the site down with it.
					'timeout' => 5,
					'headers' => array(
						// Cheap Apache/FastCGI hosts strip Authorization before PHP sees it, so the key travels in a custom header.
						'X-Portava-Key' => $api_key,
						'Accept'        => 'application/json',
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return new WP_Error( 'portava_http', $response->get_error_message() );
			}

			$status = (int) wp_remote_retrieve_response_code( $response );
			$body   = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( 401 === $status ) {
				return new WP_Error(
					'portava_auth',
					__( 'Portava rejected the API key. Generate a new key in your portal and save it under Settings → Portava.', 'portava' ),
					array( 'status' => $status )
				);
			}

			if ( 403 === $status ) {
				$module  = ( is_array( $body ) && isset( $body['module'] ) && is_string( $body['module'] ) ) ? $body['module'] : '';
				$message = ( '' !== $module )
					? sprintf(
						/* translators: %s: module name, e.g. "events". */
						__( 'The "%s" module is switched off for your portal. Enable it in Portava under Admin → Settings → Integrations.', 'portava' ),
						$module
					)
					: __( 'This content module is switched off for your portal. Enable it in Portava under Admin → Settings → Integrations.', 'portava' );

				return new WP_Error( 'portava_module_off', $message, array( 'status' => $status ) );
			}

			if ( 429 === $status ) {
				return new WP_Error(
					'portava_rate_limited',
					__( 'Portava is rate limiting requests from this site. Content refreshes automatically once the limit clears.', 'portava' ),
					array(
						'status'      => $status,
						// The API's own backoff hint, in seconds. Zero when the
						// header is absent — the sync engine treats that as
						// "wait a full window", never as "retry now".
						'retry_after' => max( 0, (int) wp_remote_retrieve_header( $response, 'retry-after' ) ),
					)
				);
			}

			if ( 200 !== $status ) {
				return new WP_Error(
					'portava_bad_response',
					sprintf(
						/* translators: %d: HTTP status code. */
						__( 'Unexpected response from Portava (HTTP %d).', 'portava' ),
						$status
					),
					array( 'status' => $status )
				);
			}

			if ( ! is_array( $body ) ) {
				return new WP_Error(
					'portava_bad_response',
					__( 'Unexpected response from Portava (not valid JSON).', 'portava' ),
					array( 'status' => $status )
				);
			}

			return $body;
		}
	}
}
