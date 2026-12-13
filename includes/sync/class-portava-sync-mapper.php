<?php
/**
 * Pure mapping: one API item in, one WordPress-shaped bundle out.
 *
 * Everything a page builder will render is decided HERE — including the
 * display-ready strings ("£25.00", "214/300", "Thu 18 Sep 2026") that let a
 * customer build a card from plain Custom Field tags with zero code. The
 * engine (class-portava-sync-engine.php) only writes what this returns; it
 * never formats.
 *
 * No WordPress writes, no HTTP: give it an item array, get a bundle or null.
 * That is what makes the formatting rules checkable by eye in one file.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Portava_Sync_Mapper' ) ) {

	class Portava_Sync_Mapper {

		/**
		 * Salts the payload hash. Bump when the MAPPING changes (a new meta,
		 * a reformatted display string), so the next run rewrites every post
		 * even though the API items themselves are unchanged. Without it, an
		 * upgraded plugin would leave old-shape posts in place until the
		 * upstream content happened to change.
		 */
		const SCHEMA_VERSION = '2';

		/**
		 * @param string $module One of 'events', 'news', 'directory'.
		 * @param array  $item   One decoded API item.
		 * @return array|null Bundle (remote_id, hash, postarr, meta, terms,
		 *                    image_url), or null when the item is missing what
		 *                    a post cannot be made without.
		 */
		public static function map( $module, array $item ) {
			switch ( (string) $module ) {
				case 'events':
					return self::map_event( $item );
				case 'news':
					return self::map_news( $item );
				case 'directory':
					return self::map_business( $item );
				default:
					return null;
			}
		}

		/**
		 * @param array $item One decoded API item, any module.
		 * @return string Content hash — sameness means "skip every write".
		 */
		public static function hash( array $item ) {
			return md5( self::SCHEMA_VERSION . '|' . wp_json_encode( $item ) );
		}

		/**
		 * @param array $item API event item.
		 * @return array|null
		 */
		private static function map_event( array $item ) {
			$id     = self::text( $item, 'id' );
			$title  = self::text( $item, 'title' );
			$url    = self::url( $item, 'url' );
			$starts = self::text( $item, 'startsAt' );
			$ts     = ( '' !== $starts ) ? strtotime( $starts ) : false;

			if ( '' === $id || '' === $title || '' === $url || false === $ts ) {
				return null;
			}

			$ends    = self::text( $item, 'endsAt' );
			$ends_ts = ( '' !== $ends ) ? strtotime( $ends ) : false;
			$tz      = self::timezone( self::text( $item, 'timezone' ) );

			$summary  = self::text( $item, 'summary' );
			$category = self::text( $item, 'category' );
			$type     = self::text( $item, 'type' );
			$kind     = isset( $item['location']['kind'] ) ? sanitize_text_field( (string) $item['location']['kind'] ) : '';
			$venue    = isset( $item['location']['venue'] ) ? sanitize_text_field( (string) $item['location']['venue'] ) : '';
			$city     = isset( $item['location']['city'] ) ? sanitize_text_field( (string) $item['location']['city'] ) : '';

			$price_minor   = self::int_or_null( $item, 'priceFrom' );
			$currency      = self::text( $item, 'currency' );
			$price_display = self::text( $item, 'priceDisplay' );
			$capacity    = self::int_or_null( $item, 'capacity' );
			$attendees   = self::int_or_null( $item, 'attendeesCount' );

			$meta = array(
				'portava_url'               => $url,
				'portava_starts_at'         => $starts,
				'portava_ends_at'           => ( false !== $ends_ts ) ? $ends : null,
				'portava_starts_ts'         => $ts,
				'portava_timezone'          => self::text( $item, 'timezone' ),
				'portava_date_day'          => wp_date( 'j', $ts, $tz ),
				'portava_date_month'        => wp_date( 'M', $ts, $tz ),
				'portava_date_year'         => wp_date( 'Y', $ts, $tz ),
				/**
				 * Filters the PHP date format behind portava_date_display.
				 *
				 * @param string $format Default 'D j M Y' — "Thu 18 Sep 2026".
				 */
				'portava_date_display'      => wp_date( apply_filters( 'portava_sync_date_format', 'D j M Y' ), $ts, $tz ),
				'portava_time_display'      => self::time_display( $ts, $ends_ts, $tz ),
				'portava_venue'             => ( '' !== $venue ) ? $venue : null,
				'portava_city'              => ( '' !== $city ) ? $city : null,
				'portava_location_kind'     => ( '' !== $kind ) ? $kind : null,
				'portava_location_display'  => self::location_display( $kind, $venue, $city ),
				'portava_category'          => ( '' !== $category ) ? $category : null,
				'portava_type'              => ( '' !== $type ) ? $type : null,
				'portava_featured'          => ! empty( $item['featured'] ) ? '1' : '0',
				'portava_registration_open' => ! empty( $item['registrationOpen'] ) ? '1' : '0',
				'portava_price_from'        => $price_minor,
				'portava_currency'          => ( null !== $price_minor && '' !== $currency ) ? $currency : null,
				// Formatted by the platform in the organisation's own currency and
				// locale; the fallback is for a feed from before the field existed.
				'portava_price_display'     => ( '' !== $price_display ) ? $price_display : self::price_display( $price_minor, $currency ),
				'portava_capacity'          => $capacity,
				'portava_attendees'         => $attendees,
				'portava_attendees_display' => self::attendees_display( $attendees, $capacity ),
				'portava_spaces_left'       => ( null !== $capacity && null !== $attendees ) ? max( 0, $capacity - $attendees ) : null,
				'portava_image_url'         => self::url_or_null( $item, 'imageUrl' ),
			);

			return array(
				'remote_id' => $id,
				'hash'      => self::hash( $item ),
				'meta'      => $meta,
				'postarr'   => array(
					'post_title'    => $title,
					'post_name'     => self::text( $item, 'slug' ),
					'post_excerpt'  => $summary,
					'post_content'  => $summary,
					// The event's start IS the post date, so the built-in
					// "Order By: Date" is chronological with zero user code.
					// Site timezone here (the column is site-local); display
					// metas above use the EVENT's own timezone — the two
					// legitimately differ, and only these strings render.
					'post_date'     => get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ) ),
					'post_date_gmt' => gmdate( 'Y-m-d H:i:s', $ts ),
				),
				'terms'     => array(
					Portava_Sync_Post_Types::TAX_EVENT_CATEGORY => ( '' !== $category ) ? array( $category ) : array(),
					Portava_Sync_Post_Types::TAX_EVENT_TYPE     => ( '' !== $type ) ? array( $type ) : array(),
				),
				'image_url' => (string) self::url_or_null( $item, 'imageUrl' ),
			);
		}

		/**
		 * News is the one module whose post is the ARTICLE, not a teaser: the
		 * feed carries the full body as HTML (rendered on the platform under
		 * its own content policies — no raw HTML, no third-party images) and
		 * it lands in post_content, through wp_kses_post as the belt, so the
		 * post's own single is the article's page on this site. There is no
		 * portal URL to keep: nothing links back.
		 *
		 * @param array $item API news item.
		 * @return array|null
		 */
		private static function map_news( array $item ) {
			$id    = self::text( $item, 'id' );
			$title = self::text( $item, 'title' );

			if ( '' === $id || '' === $title ) {
				return null;
			}

			$excerpt      = self::text( $item, 'excerpt' );
			$body         = self::html( $item, 'contentHtml' );
			$video_url    = self::url_or_null( $item, 'videoUrl' );
			$category     = self::text( $item, 'category' );
			$published    = self::text( $item, 'publishedAt' );
			$published_ts = ( '' !== $published ) ? strtotime( $published ) : false;
			$tags         = array();
			if ( isset( $item['tags'] ) && is_array( $item['tags'] ) ) {
				foreach ( $item['tags'] as $tag ) {
					$tag = sanitize_text_field( (string) $tag );
					if ( '' !== $tag ) {
						$tags[] = $tag;
					}
				}
			}

			$content = ( '' !== $body ) ? $body : $excerpt;
			if ( null !== $video_url ) {
				// The article's video (a YouTube/Vimeo link) leads the body,
				// where the cover sits on the portal. A URL in a paragraph of
				// its own is exactly what core's autoembed turns into the
				// player on the single page — no shortcode, no iframe stored,
				// and a theme that filters the_content differently still shows
				// a link at worst.
				$content = '<p>' . $video_url . '</p>' . "\n\n" . $content;
			}

			$postarr = array(
				'post_title'   => $title,
				'post_name'    => self::text( $item, 'slug' ),
				'post_excerpt' => $excerpt,
				// The article itself. The excerpt stands in only for a feed
				// from before the body travelled, so an old portal still
				// yields a post rather than an empty page.
				'post_content' => $content,
			);
			if ( false !== $published_ts ) {
				$postarr['post_date']     = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $published_ts ) );
				$postarr['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $published_ts );
			}

			return array(
				'remote_id' => $id,
				'hash'      => self::hash( $item ),
				'postarr'   => $postarr,
				'meta'      => array(
					'portava_published_at' => ( false !== $published_ts ) ? $published : null,
					// Site timezone and site date format: news dates read as
					// publication dates, not scheduled moments.
					'portava_date_display' => ( false !== $published_ts )
						? wp_date( get_option( 'date_format', 'j F Y' ), $published_ts )
						: null,
					'portava_category'     => ( '' !== $category ) ? $category : null,
					'portava_tags'         => $tags ? implode( ', ', $tags ) : null,
					'portava_image_url'    => self::url_or_null( $item, 'imageUrl' ),
					'portava_video_url'    => $video_url,
				),
				'terms'     => array(
					Portava_Sync_Post_Types::TAX_NEWS_CATEGORY => ( '' !== $category ) ? array( $category ) : array(),
					Portava_Sync_Post_Types::TAX_NEWS_TAG      => $tags,
				),
				'image_url' => (string) self::url_or_null( $item, 'imageUrl' ),
			);
		}

		/**
		 * @param array $item API directory item.
		 * @return array|null
		 */
		private static function map_business( array $item ) {
			$id   = self::text( $item, 'id' );
			$name = self::text( $item, 'name' );

			if ( '' === $id || '' === $name ) {
				return null;
			}

			$trading  = self::text( $item, 'tradingName' );
			$tagline  = self::text( $item, 'tagline' );
			$industry = self::text( $item, 'industry' );
			$city     = self::text( $item, 'city' );
			$title    = ( '' !== $trading ) ? $trading : $name;

			return array(
				'remote_id' => $id,
				'hash'      => self::hash( $item ),
				'postarr'   => array(
					'post_title'   => $title,
					// The API sends no slug for a business; the title's is
					// fine, and WordPress de-duplicates on collision.
					'post_name'    => sanitize_title( $title ),
					'post_excerpt' => $tagline,
					'post_content' => $tagline,
				),
				'meta'      => array(
					'portava_name'         => $name,
					'portava_trading_name' => ( '' !== $trading ) ? $trading : null,
					'portava_tagline'      => ( '' !== $tagline ) ? $tagline : null,
					'portava_industry'     => ( '' !== $industry ) ? $industry : null,
					'portava_city'         => ( '' !== $city ) ? $city : null,
					'portava_website'      => self::url_or_null( $item, 'website' ),
					'portava_logo_url'     => self::url_or_null( $item, 'logoUrl' ),
				),
				'terms'     => array(
					Portava_Sync_Post_Types::TAX_INDUSTRY => ( '' !== $industry ) ? array( $industry ) : array(),
				),
				'image_url' => (string) self::url_or_null( $item, 'logoUrl' ),
			);
		}

		/**
		 * "£25.00", "Free", or null when there is nothing to quote — null is
		 * NOT free: an event with member-only tickets, or externally ticketed,
		 * simply shows no price chip.
		 *
		 * @param int|null $minor    Guest from-price in minor units.
		 * @param string   $currency ISO code.
		 * @return string|null
		 */
		public static function price_display( $minor, $currency ) {
			if ( null === $minor ) {
				return null;
			}
			if ( 0 === $minor ) {
				return __( 'Free', 'portava' );
			}

			// Fallback only — the platform sends `priceDisplay` ready to print.
			// No symbol table here: a guessed symbol is wrong more often than an
			// ISO code is unclear, and a feed old enough to lack the field is
			// a feed that has never carried a non-pound price.
			$amount = number_format_i18n( $minor / 100, 2 );
			$code   = strtoupper( (string) $currency );
			if ( '' === $code ) {
				return $amount;
			}
			return $code . ' ' . $amount;
		}

		/**
		 * "214/300", "214" for an uncapped event, null when seats are sold
		 * somewhere this platform cannot count.
		 *
		 * @param int|null $attendees Seats taken.
		 * @param int|null $capacity  Event capacity.
		 * @return string|null
		 */
		public static function attendees_display( $attendees, $capacity ) {
			if ( null === $attendees ) {
				return null;
			}
			if ( null === $capacity ) {
				return (string) $attendees;
			}
			return $attendees . '/' . $capacity;
		}

		/**
		 * "The Guildhall, Derry" · "Online" · "The Guildhall, Derry (Hybrid)".
		 *
		 * @param string $kind  physical|virtual|hybrid ('' when unknown).
		 * @param string $venue Venue name.
		 * @param string $city  City.
		 * @return string|null
		 */
		public static function location_display( $kind, $venue, $city ) {
			$place = implode( ', ', array_filter( array( $venue, $city ), 'strlen' ) );

			if ( 'virtual' === $kind ) {
				return __( 'Online', 'portava' );
			}
			if ( 'hybrid' === $kind ) {
				return ( '' !== $place )
					/* translators: %s: venue and city, e.g. "The Guildhall, Derry". */
					? sprintf( __( '%s (Hybrid)', 'portava' ), $place )
					: __( 'Hybrid', 'portava' );
			}
			return ( '' !== $place ) ? $place : null;
		}

		/**
		 * "7:00 pm – 9:00 pm" in the EVENT's timezone; start alone when the
		 * end is absent or on another day (a two-day conference's "– 5:00 pm"
		 * would name the wrong day).
		 *
		 * @param int          $start_ts Start, unix.
		 * @param int|false    $end_ts   End, unix, or false.
		 * @param DateTimeZone $tz       The event's timezone.
		 * @return string
		 */
		public static function time_display( $start_ts, $end_ts, $tz ) {
			$format = get_option( 'time_format', 'g:i a' );
			$start  = wp_date( $format, $start_ts, $tz );

			if ( false === $end_ts || wp_date( 'Y-m-d', $start_ts, $tz ) !== wp_date( 'Y-m-d', $end_ts, $tz ) ) {
				return $start;
			}
			return $start . ' – ' . wp_date( $format, $end_ts, $tz );
		}

		/**
		 * @param string $identifier IANA name from the API.
		 * @return DateTimeZone The event's zone, or the site's when invalid.
		 */
		private static function timezone( $identifier ) {
			if ( '' !== $identifier ) {
				try {
					return new DateTimeZone( $identifier );
				} catch ( Exception $e ) {
					// Fall through to the site's zone.
				}
			}
			return wp_timezone();
		}

		/**
		 * @param array  $item API item.
		 * @param string $key  Field name.
		 * @return string Sanitised text, '' when absent or not a string/number.
		 */
		private static function text( array $item, $key ) {
			if ( ! isset( $item[ $key ] ) || ( ! is_string( $item[ $key ] ) && ! is_numeric( $item[ $key ] ) ) ) {
				return '';
			}
			return sanitize_text_field( (string) $item[ $key ] );
		}

		/**
		 * Rich text, kept as markup. wp_kses_post is the same allow-list an
		 * editor without unfiltered_html gets — and the cron process that
		 * writes these posts has no user, so core applies it again on save;
		 * running it here makes the mapper's output honest on its own.
		 *
		 * @param array  $item API item.
		 * @param string $key  Field name.
		 * @return string Sanitised HTML, '' when absent or not a string.
		 */
		private static function html( array $item, $key ) {
			if ( ! isset( $item[ $key ] ) || ! is_string( $item[ $key ] ) ) {
				return '';
			}
			return trim( wp_kses_post( $item[ $key ] ) );
		}

		/**
		 * @param array  $item API item.
		 * @param string $key  Field name.
		 * @return string Validated URL, '' when absent or invalid.
		 */
		private static function url( array $item, $key ) {
			if ( ! isset( $item[ $key ] ) || ! is_string( $item[ $key ] ) ) {
				return '';
			}
			return esc_url_raw( $item[ $key ] );
		}

		/**
		 * @param array  $item API item.
		 * @param string $key  Field name.
		 * @return string|null Validated URL or null.
		 */
		private static function url_or_null( array $item, $key ) {
			$url = self::url( $item, $key );
			return ( '' !== $url ) ? $url : null;
		}

		/**
		 * @param array  $item API item.
		 * @param string $key  Field name.
		 * @return int|null Non-negative int, or null when absent/negative —
		 *                  the API's null means "unknown", never zero.
		 */
		private static function int_or_null( array $item, $key ) {
			if ( ! isset( $item[ $key ] ) || ! is_numeric( $item[ $key ] ) ) {
				return null;
			}
			$value = (int) $item[ $key ];
			return ( $value >= 0 ) ? $value : null;
		}
	}
}
