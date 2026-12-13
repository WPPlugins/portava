<?php
/**
 * Directory list layout: vertical rows, the logo plate beside the text.
 *
 * Context: $items (array of API directory items), $args (normalised render args),
 * $style_vars (--portava-* custom properties for the wrapper).
 *
 * Each card goes through Portava_Tabs::wrap(), which lets category tabs
 * show and hide it. Keep that call in a copy of this file, or tabs switch off.
 * Output is escaped where it is echoed: the card through wp_kses() with
 * Portava_Kses::allowed_html(), the style attribute through esc_attr().
 *
 * Override by copying this file to {your-theme}/portava/directory-list.php.
 *
 * @package Portava
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template scope: Portava_Renderer::load_template() includes this file inside a method, so these variables are locals, not globals.

$items      = ( isset( $items ) && is_array( $items ) ) ? $items : array();
$args       = ( isset( $args ) && is_array( $args ) ) ? $args : array();
$style_vars = ( isset( $style_vars ) && is_array( $style_vars ) ) ? $style_vars : array();

$portava_style = Portava_Renderer::style_value( $style_vars );
$portava_html  = Portava_Kses::allowed_html();
?>
<div class="portava-directory portava-list"<?php if ( '' !== $portava_style ) : ?> style="<?php echo esc_attr( $portava_style ); ?>"<?php endif; ?>>
	<?php foreach ( $items as $item ) : ?>
		<?php echo wp_kses( Portava_Tabs::wrap( Portava_Renderer::render( 'partials/card-directory', array( 'item' => $item, 'args' => $args ) ), $item ), $portava_html ); ?>
	<?php endforeach; ?>
</div>
