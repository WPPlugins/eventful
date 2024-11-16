<?php

/**
 *  Shuffle filter bar file
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/filter-bar.php
 *
 * @package    Eventful
 * @subpackage Eventful/public/template
 */
use ThemeAtelier\Eventful\Helpers\EventfulLiveFilter;

if (!defined('ABSPATH')) exit; // Exit if accessed directly

if (is_array($advanced_filter) && !$eventful_query->is_main_query()) {
	ob_start();
	EventfulLiveFilter::eventful_live_filter($view_options, $query_args, $eventful_gl_id);
	EventfulLiveFilter::eventful_author_filter($view_options, $query_args);
	$filter_bar = ob_get_clean();

	ob_start();
	EventfulLiveFilter::eventful_orderby_filter_bar($view_options, $eventful_query, $eventful_gl_id);
	EventfulLiveFilter::eventful_order_filter_bar($view_options, $eventful_gl_id);
	EventfulLiveFilter::eventful_live_search_bar($view_options, $eventful_gl_id);
	$ex_filter_bar = ob_get_clean();


	if (!empty($filter_bar)) { ?>
		<div class="eventful-filter-bar">
			<?php
			$allowed_tags = array(
				'form'  => array(
					'class' => array(),
					'style' => array(),
				),
				'p'     => array(),
				'div'   => array(
					'style' => array(),
					'class' => array(),
				),
				'label' => array(),
				'input' => array(
					'checked'       => array(),
					'type'          => array(),
					'name'          => array(),
					'data-taxonomy' => array(),
					'value'         => array(),
				),
			);

			echo wp_kses(
				$filter_bar,
				$allowed_tags
			);
			?>
		</div>
	<?php }
	if (!empty($ex_filter_bar)) { ?>
		<div class="eventful_ex_filter_bar">
			<?php
			$allowed_tags = array(
				'form'  => array(
					'class' => array(),
					'style' => array(),
				),
				'p'     => array(),
				'div'   => array(
					'style' => array(),
					'class' => array(),
				),
				'label' => array(),
				'input' => array(
					'checked'       => array(),
					'type'          => array(),
					'name'          => array(),
					'data-taxonomy' => array(),
					'value'         => array(),
				),
			);

			echo wp_kses(
				$ex_filter_bar,
				$allowed_tags
			);
			?>
		</div>
<?php }
} ?>