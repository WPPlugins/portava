<?php
/**
 * A single directory card, identity-led where its neighbours are
 * photograph-led: logo plate, then display name, tagline and a quiet
 * industry · city line. Both layouts share it; CSS does the arranging.
 *
 * A listing has no Portava detail page, so the name links to the business's
 * own website when it has one and stays plain text otherwise.
 *
 * Context: $item (one API directory item), $args (normalised render args).
 *
 * Override by copying this file to {your-theme}/portava/partials/card-directory.php.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope: Portava_Renderer::load_template() includes this file inside a method, so these variables are locals, not globals.

$item = ( isset( $item ) && is_array( $item ) ) ? $item : array();
$args = ( isset( $args ) && is_array( $args ) ) ? $args : array();

// Everything but id and name is null in the feed when absent; isset() folds each into ''.
$name         = isset( $item['name'] ) ? (string) $item['name'] : '';
$trading_name = isset( $item['tradingName'] ) ? (string) $item['tradingName'] : '';
$tagline      = isset( $item['tagline'] ) ? (string) $item['tagline'] : '';
$industry     = isset( $item['industry'] ) ? (string) $item['industry'] : '';
$city         = isset( $item['city'] ) ? (string) $item['city'] : '';
$logo_url     = isset( $item['logoUrl'] ) ? (string) $item['logoUrl'] : '';
$website      = isset( $item['website'] ) ? (string) $item['website'] : '';

// The trading name is what the business is known as; the registered name is the fallback.
$display_name = ( '' !== $trading_name ) ? $trading_name : $name;

// mb_substr survives multibyte names (WordPress polyfills it when the extension
// is missing); strtoupper only maps ASCII bytes, so a non-Latin initial passes
// through untouched instead of being mangled.
$initial = strtoupper( mb_substr( $display_name, 0, 1 ) );

$meta_parts = array();
if ( ! empty( $args['show_industry'] ) && '' !== $industry ) {
	$meta_parts[] = $industry;
}
if ( '' !== $city ) {
	$meta_parts[] = $city;
}
$meta_line = implode( ' · ', $meta_parts );

$show_logo    = ! empty( $args['show_logo'] );
$show_tagline = ! empty( $args['show_tagline'] ) && '' !== $tagline;
$show_meta    = '' !== $meta_line;
$has_website  = '' !== $website;
?>
<article class="portava-card portava-card-directory">
	<?php if ( $show_logo ) : ?>
		<?php // The plate renders even without artwork: member logos are arbitrary files, often transparent, and the white plate is the one ground every one of them survives — an initial letter holds it when there is no file at all. ?>
		<div class="portava-card-logo">
			<?php if ( '' !== $logo_url ) : ?>
				<?php // The name right beside it already says who this is, so the artwork stays out of the accessibility tree. ?>
				<img src="<?php echo esc_url( $logo_url ); ?>" alt="" loading="lazy" />
			<?php else : ?>
				<span class="portava-card-logo-initial" aria-hidden="true"><?php echo esc_html( $initial ); ?></span>
			<?php endif; ?>
		</div>
	<?php endif; ?>
	<div class="portava-card-body">
		<?php if ( $has_website ) : ?>
			<?php // The website is a third party's site: open it apart, keep the opener detached and pass it no reputation. ?>
			<h3 class="portava-card-title"><a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener noreferrer nofollow"><?php echo esc_html( $display_name ); ?></a></h3>
		<?php else : ?>
			<h3 class="portava-card-title"><?php echo esc_html( $display_name ); ?></h3>
		<?php endif; ?>
		<?php if ( $show_tagline ) : ?>
			<p class="portava-card-summary"><?php echo esc_html( $tagline ); ?></p>
		<?php endif; ?>
		<?php if ( $show_meta ) : ?>
			<p class="portava-card-venue"><?php echo esc_html( $meta_line ); ?></p>
		<?php endif; ?>
	</div>
</article>
