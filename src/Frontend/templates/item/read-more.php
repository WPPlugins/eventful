<?php

/**
 * Read more
 *
 * This template can be overridden by copying it to yourtheme/eventful/templates/item/read-more.php
 *
 * @package    Eventful
 * @subpackage Eventful/public
 */
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
if ('text_link' === $read_more_type) {
?>

    <?php if ('none' === $eventful_page_link_type) { ?>
        <a class="eventful__item__btn" target="<?php echo esc_attr($readmore_target); ?>" <?php echo esc_html($eventful_link_rel_text); ?>>
        <?php } else { ?>
            <a class="eventful__item__btn" target="<?php echo esc_attr($readmore_target); ?>" ta rel="<?php echo esc_attr($eventful_link_rel); ?>" href="<?php the_permalink($post); ?>" <?php echo esc_html($eventful_link_rel_text); ?>>
            <?php } ?>

            <?php echo esc_html($eventful_read_label); ?> </a>

        <?php
    } else {
        ?>
            <div class="eventful__item__content__readmore">
                <?php if ('none' === $eventful_page_link_type) { ?>
                    <a class="eventful__item__btn" target="<?php echo esc_attr($readmore_target); ?>" <?php echo esc_html($eventful_link_rel_text); ?>>
                    <?php } else { ?>
                        <a class="eventful__item__btn" target="<?php echo esc_attr($readmore_target); ?>" href="<?php the_permalink($post); ?>" <?php echo esc_html($eventful_link_rel_text); ?>>
                        <?php } ?>
                        <?php echo esc_html($eventful_read_label); ?> </a>
            </div>
        <?php
    }
