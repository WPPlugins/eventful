<?php
/**
 * Previous / next navigation.
 * Override: {theme}/eventful/standalone/nav.php
 *
 * @var array  $nav   [ 'prev' => [url,label]|null, 'next' => … ].
 * @var string $where top|bottom.
 * @package ThemeAtelier\EventfulCore
 */

defined( 'ABSPATH' ) || exit;

if ( ! $nav['prev'] && ! $nav['next'] ) {
	return;
}
?>
<nav class="eventful-events__nav eventful-events__nav--<?php echo esc_attr( $where ); ?>" aria-label="<?php esc_attr_e( 'Calendar navigation', 'eventful' ); ?>">
	<?php if ( $nav['prev'] ) : ?>
		<a class="eventful-events__prev" rel="prev" href="<?php echo esc_url( $nav['prev'][0] ); ?>">&laquo; <?php echo esc_html( $nav['prev'][1] ); ?></a>
	<?php endif; ?>
	<?php if ( $nav['next'] ) : ?>
		<a class="eventful-events__next" rel="next" href="<?php echo esc_url( $nav['next'][0] ); ?>"><?php echo esc_html( $nav['next'][1] ); ?> &raquo;</a>
	<?php endif; ?>
</nav>
