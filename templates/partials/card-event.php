<?php
/**
 * A single event card. Both layouts share it; CSS does the arranging.
 *
 * Context: $item (one API event item), $args (normalised render args).
 *
 * Override by copying this file to {your-theme}/portava/partials/card-event.php.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope: Portava_Renderer::load_template() includes this file inside a method, so these variables are locals, not globals.

$item = ( isset( $item ) && is_array( $item ) ) ? $item : array();
$args = ( isset( $args ) && is_array( $args ) ) ? $args : array();

$title     = isset( $item['title'] ) ? (string) $item['title'] : '';
$url       = isset( $item['url'] ) ? (string) $item['url'] : '';
$summary   = isset( $item['summary'] ) ? (string) $item['summary'] : '';
$image_url = isset( $item['imageUrl'] ) ? (string) $item['imageUrl'] : '';
$starts_at = isset( $item['startsAt'] ) ? (string) $item['startsAt'] : '';
$timezone  = isset( $item['timezone'] ) ? (string) $item['timezone'] : '';

$location = ( isset( $item['location'] ) && is_array( $item['location'] ) ) ? $item['location'] : array();
$kind     = isset( $location['kind'] ) ? (string) $location['kind'] : 'physical';
$venue    = isset( $location['venue'] ) ? (string) $location['venue'] : '';
$city     = isset( $location['city'] ) ? (string) $location['city'] : '';

$location_parts = array();
if ( '' !== $venue ) {
	$location_parts[] = $venue;
}
if ( '' !== $city ) {
	$location_parts[] = $city;
}
if ( ! $location_parts && 'virtual' === $kind ) {
	$location_parts[] = __( 'Online', 'portava' );
}
$location_line = implode( ', ', $location_parts );

$show_image   = ! empty( $args['show_image'] ) && '' !== $image_url;
$show_date    = ! empty( $args['show_date'] ) && '' !== $starts_at;
$show_venue   = ! empty( $args['show_venue'] ) && '' !== $location_line;
$show_summary = ! empty( $args['show_summary'] ) && '' !== $summary;
?>
<article class="portava-card portava-card-event">
	<?php if ( $show_image ) : ?>
		<?php // The title link right below carries the accessible name; the image link is a duplicate target. ?>
		<a class="portava-card-media" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true">
			<img src="<?php echo esc_url( $image_url ); ?>" alt="" loading="lazy" />
		</a>
	<?php endif; ?>
	<div class="portava-card-body">
		<?php if ( $show_date ) : ?>
			<p class="portava-card-date"><?php echo esc_html( Portava_Renderer::format_event_date( $starts_at, $timezone ) ); ?></p>
		<?php endif; ?>
		<h3 class="portava-card-title"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $title ); ?></a></h3>
		<?php if ( $show_venue ) : ?>
			<p class="portava-card-venue"><?php echo esc_html( $location_line ); ?></p>
		<?php endif; ?>
		<?php if ( $show_summary ) : ?>
			<p class="portava-card-summary"><?php echo esc_html( $summary ); ?></p>
		<?php endif; ?>
	</div>
</article>
