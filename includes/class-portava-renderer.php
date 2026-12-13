<?php
/**
 * Theme-overridable template loading and shared render helpers.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Renderer' ) ) {

	class Portava_Renderer {

		/**
		 * Render a template to a string. A theme can override any template by
		 * copying it to {theme}/portava/{template}.php.
		 *
		 * @param string $template Template name without extension, e.g.
		 *                         'events-grid' or 'partials/card-event'.
		 * @param array  $context  Variables exposed to the template.
		 * @return string Rendered markup, '' when the template is missing.
		 */
		public static function render( $template, array $context = array() ) {
			$template = (string) $template;

			// Template names are internal, but a traversing name must never reach include.
			if ( ! preg_match( '#^[a-z0-9_/-]+$#', $template ) ) {
				return '';
			}

			$file = locate_template( 'portava/' . $template . '.php' );
			if ( ! $file ) {
				$file = PORTAVA_PLUGIN_DIR . 'templates/' . $template . '.php';
			}
			if ( ! file_exists( $file ) ) {
				return '';
			}

			ob_start();
			self::load_template( $file, $context );
			return (string) ob_get_clean();
		}

		/**
		 * Isolated include scope. The four variables a template reads are
		 * named here one by one, never unpacked wholesale, so the context can never set
		 * anything else in this scope; each is null when not supplied, which
		 * every template already treats as empty.
		 *
		 * @param string $portava_template_file Absolute template path.
		 * @param array  $portava_context       Template variables.
		 */
		private static function load_template( $portava_template_file, array $portava_context ) {
			$items      = isset( $portava_context['items'] ) ? $portava_context['items'] : null;
			$item       = isset( $portava_context['item'] ) ? $portava_context['item'] : null;
			$args       = isset( $portava_context['args'] ) ? $portava_context['args'] : null;
			$style_vars = isset( $portava_context['style_vars'] ) ? $portava_context['style_vars'] : null;

			include $portava_template_file;
		}

		/**
		 * The inline style attribute for a set of CSS custom properties, as a
		 * string for markup that is built rather than echoed (the tab row).
		 * Templates echo style_value() through esc_attr() themselves; this is
		 * kept for them too, so a theme's copy of a list template made before
		 * 0.5.2 keeps working.
		 *
		 * @param array $vars Map of custom property name => value.
		 * @return string ' style="…"' (escaped), or '' when nothing valid remains.
		 */
		public static function style_attr( array $vars ) {
			$style = self::style_value( $vars );
			return ( '' === $style ) ? '' : ' style="' . esc_attr( $style ) . '"';
		}

		/**
		 * The declarations for an inline style attribute, unescaped: the
		 * caller escapes at output with esc_attr().
		 *
		 * Only --portava-* names pass, and values lose every character that
		 * could close the attribute, add a declaration or smuggle a URL —
		 * colours, lengths and plain numbers survive intact.
		 *
		 * @param array $vars Map of custom property name => value.
		 * @return string "--portava-a:1;--portava-b:2", or '' when nothing valid remains.
		 */
		public static function style_value( array $vars ) {
			$pairs = array();

			foreach ( $vars as $name => $value ) {
				if ( ! preg_match( '/^--portava-[a-z0-9-]+$/', (string) $name ) ) {
					continue;
				}

				$value = trim( (string) $value );
				$value = preg_replace( '/[^a-zA-Z0-9#%(),.\/\s_-]/', '', $value );

				if ( '' === $value ) {
					continue;
				}

				$pairs[] = $name . ':' . $value;
			}

			return implode( ';', $pairs );
		}

		/**
		 * Format an event start in the site's date/time style, in the EVENT's
		 * own timezone — an event in another city keeps its local wall time.
		 *
		 * @param string $iso      ISO-8601 datetime from the API.
		 * @param string $timezone IANA timezone name from the API, may be ''.
		 * @return string Localised date line, '' when the input does not parse.
		 */
		public static function format_event_date( $iso, $timezone ) {
			$timestamp = strtotime( (string) $iso );
			if ( false === $timestamp ) {
				return '';
			}

			$tz = null;
			if ( is_string( $timezone ) && '' !== $timezone ) {
				try {
					$tz = new DateTimeZone( $timezone );
				} catch ( Exception $e ) {
					$tz = null;
				}
			}
			if ( ! $tz ) {
				$tz = wp_timezone();
			}

			return wp_date( get_option( 'date_format' ) . ' · ' . get_option( 'time_format' ), $timestamp, $tz );
		}

		/**
		 * Format a news publish date in the site's date style. publishedAt is
		 * a plain UTC instant with no per-item timezone, so the site's own
		 * timezone decides which calendar day it reads as.
		 *
		 * @param string $iso ISO-8601 datetime from the API.
		 * @return string Localised date, '' when the input does not parse.
		 */
		public static function format_news_date( $iso ) {
			$timestamp = strtotime( (string) $iso );
			if ( false === $timestamp ) {
				return '';
			}

			return wp_date( get_option( 'date_format' ), $timestamp, wp_timezone() );
		}
	}
}
