<?php
/**
 * A single news card, photograph-led like the event card beside it: image,
 * then meta line, title and excerpt. Both layouts share it; CSS arranges.
 *
 * Context: $item (one card item, built from the synced "Portava News" post —
 * `url` is the article's page on this site), $args (normalised render args).
 *
 * Override by copying this file to {your-theme}/portava/partials/card-news.php.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope: Portava_Renderer::load_template() includes this file inside a method, so these variables are locals, not globals.

$item = ( isset( $item ) && is_array( $item ) ) ? $item : array();
$args = ( isset( $args ) && is_array( $args ) ) ? $args : array();

// excerpt and imageUrl are null in the feed when absent; isset() folds both into ''.
$title        = isset( $item['title'] ) ? (string) $item['title'] : '';
$url          = isset( $item['url'] ) ? (string) $item['url'] : '';
$excerpt      = isset( $item['excerpt'] ) ? (string) $item['excerpt'] : '';
$image_url    = isset( $item['imageUrl'] ) ? (string) $item['imageUrl'] : '';
$published_at = isset( $item['publishedAt'] ) ? (string) $item['publishedAt'] : '';
$category     = isset( $item['category'] ) ? (string) $item['category'] : '';

$meta_parts = array();
if ( ! empty( $args['show_date'] ) && '' !== $published_at ) {
	$date_line = Portava_Renderer::format_news_date( $published_at );
	if ( '' !== $date_line ) {
		$meta_parts[] = $date_line;
	}
}
if ( '' !== $category ) {
	$meta_parts[] = $category;
}
$meta_line = implode( ' · ', $meta_parts );

$show_image   = ! empty( $args['show_image'] ) && '' !== $image_url;
$show_meta    = '' !== $meta_line;
$show_excerpt = ! empty( $args['show_excerpt'] ) && '' !== $excerpt;
?>
<article class="portava-card portava-card-news">
	<?php if ( $show_image ) : ?>
		<?php // The title link below carries the accessible name; the image link is a duplicate target. ?>
		<a class="portava-card-media" href="<?php echo esc_url( $url ); ?>" tabindex="-1" aria-hidden="true">
			<img src="<?php echo esc_url( $image_url ); ?>" alt="" loading="lazy" />
		</a>
	<?php endif; ?>
	<div class="portava-card-body">
		<?php if ( $show_meta ) : ?>
			<p class="portava-card-date"><?php echo esc_html( $meta_line ); ?></p>
		<?php endif; ?>
		<h3 class="portava-card-title"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $title ); ?></a></h3>
		<?php if ( $show_excerpt ) : ?>
			<p class="portava-card-summary"><?php echo esc_html( $excerpt ); ?></p>
		<?php endif; ?>
	</div>
</article>
