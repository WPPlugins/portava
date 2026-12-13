<?php
/**
 * Join module: the portal's join form, framed on this site — the one renderer
 * behind the [portava_join] shortcode and the "Portava join form" block.
 *
 * Unlike the other modules it renders no content of its own. The form lives
 * on Portava (it takes payment through Stripe, which needs a page of its
 * own), so this prints a frame pointed at it. The address comes from the
 * portal's meta document: only a portal whose join page needs no account
 * offers one, and only while that page is switched on.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Join' ) ) {

	class Portava_Join {

		const SCRIPT_HANDLE = 'portava-join';

		public static function register() {
			add_shortcode( 'portava_join', array( __CLASS__, 'shortcode' ) );
			add_action( 'init', array( __CLASS__, 'register_script' ) );
		}

		public static function register_script() {
			// Sizes the frame to the form, step by step. Shipped with the
			// plugin rather than loaded from Portava, so no remote code runs
			// on this site.
			wp_register_script(
				self::SCRIPT_HANDLE,
				plugins_url( 'assets/js/portava-join.js', PORTAVA_PLUGIN_FILE ),
				array(),
				PORTAVA_VERSION,
				true
			);
		}

		/**
		 * @return array Default render arguments.
		 */
		public static function defaults() {
			return array(
				// A membership's short name, from Settings › Membership › Join
				// page on Portava. Empty shows every membership.
				'membership' => '',
				// "annual" or "monthly" to fix the billing; empty lets them choose.
				'billing'    => '',
			);
		}

		/**
		 * [portava_join membership="business-membership" billing="annual"]
		 *
		 * @param mixed $atts Raw shortcode attributes.
		 * @return string
		 */
		public static function shortcode( $atts ) {
			$atts = is_array( $atts ) ? $atts : array();
			return self::render( shortcode_atts( self::defaults(), $atts, 'portava_join' ) );
		}

		/**
		 * @param array $args See defaults().
		 * @return string Markup. Never a fatal: no join page renders nothing
		 *                for visitors and a note for editors.
		 */
		public static function render( array $args = array() ) {
			$args = wp_parse_args( $args, self::defaults() );

			$meta = Portava_Portal_Theme::meta();
			$base = '';
			if ( ! is_wp_error( $meta ) && isset( $meta['join']['embedUrl'] ) && is_string( $meta['join']['embedUrl'] ) ) {
				$base = esc_url_raw( $meta['join']['embedUrl'] );
			}

			if ( '' === $base ) {
				if ( current_user_can( 'edit_posts' ) ) {
					return '<p class="portava-admin-note">' . esc_html__( 'The Portava join form shows here once your join page is switched on in Portava (Settings › Membership › Join page).', 'portava' ) . '</p>';
				}
				return '';
			}

			$query      = array();
			$membership = sanitize_title( (string) $args['membership'] );
			if ( '' !== $membership ) {
				$query['membership'] = $membership;
			}
			$billing = strtolower( (string) $args['billing'] );
			if ( in_array( $billing, array( 'annual', 'monthly' ), true ) ) {
				$query['billing'] = $billing;
			}
			$src = $query ? add_query_arg( $query, $base ) : $base;

			$name = isset( $meta['portal']['name'] ) && is_string( $meta['portal']['name'] ) ? $meta['portal']['name'] : '';

			wp_enqueue_script( self::SCRIPT_HANDLE );

			return sprintf(
				'<iframe class="portava-join" src="%1$s" title="%2$s" data-portava-join loading="lazy" style="width:100%%;min-height:720px;border:0"></iframe>',
				esc_url( $src ),
				/* translators: %s: the organisation's name. */
				esc_attr( '' !== $name ? sprintf( __( 'Join %s', 'portava' ), $name ) : __( 'Join', 'portava' ) )
			);
		}
	}
}
