<?php
/**
 * Calendar view wrapper (list, month, day, and Eventful Pro's views).
 * Override: {theme}/eventful/standalone/view.php
 *
 * @var \ThemeAtelier\EventfulCore\Standalone\Frontend\View $view
 * @package ThemeAtelier\EventfulCore
 */

use ThemeAtelier\EventfulCore\Standalone\Frontend\Template;
use ThemeAtelier\EventfulCore\Standalone\Settings;

defined( 'ABSPATH' ) || exit;

$nav = $view->nav();
?>
<div class="eventful-events eventful-events--<?php echo esc_attr( $view->slug ); ?><?php echo $view->past ? ' eventful-events--past' : ''; ?>">
	<?php echo wp_kses_post( (string) Settings::get( 'before_html' ) ); ?>
	<?php if ( ! Settings::get( 'disable_events_bar' ) ) : ?>
		<?php echo Template::render( 'bar', array( 'view' => $view ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>
	<?php endif; ?>
	<header class="eventful-events__header">
		<h2 class="eventful-events__heading"><?php echo esc_html( $view->heading() ); ?></h2>
		<?php echo Template::render( 'nav', array( 'nav' => $nav, 'view' => $view, 'where' => 'top' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>
	</header>
	<div class="eventful-events__body">
		<?php echo Template::render( $view->slug, array( 'view' => $view ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>
	</div>
	<?php if ( 'month' !== $view->kind() ) : ?>
		<?php echo Template::render( 'nav', array( 'nav' => $nav, 'view' => $view, 'where' => 'bottom' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>
	<?php endif; ?>
	<?php echo Template::render( 'subscribe', array( 'view' => $view ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in the template. ?>
	<?php echo wp_kses_post( (string) Settings::get( 'after_html' ) ); ?>
</div>
