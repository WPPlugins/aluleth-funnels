<?php
/**
 * Blank layout of a funnel step: the page alone, without the theme's header,
 * menu or footer (fewer ways out of the funnel).
 *
 * @package Aluleth\Funnels
 */

defined( 'ABSPATH' ) || exit;
?><!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ( ! current_theme_supports( 'title-tag' ) ) : ?>
<title><?php echo esc_html( wp_get_document_title() ); ?></title>
<?php endif; ?>
<?php wp_head(); ?>
</head>
<body <?php body_class( 'alfn-canvas' ); ?>>
<?php wp_body_open(); ?>
<main id="alfn-main" class="alfn-main">
<?php
while ( have_posts() ) {
	the_post();
	echo '<div class="alfn-content entry-content is-layout-constrained has-global-padding">';
	the_content();
	echo '</div>';
}
?>
</main>
<?php wp_footer(); ?>
</body>
</html>
