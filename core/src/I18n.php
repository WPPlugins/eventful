<?php
/**
 * Translations for the shared core on Pro-only sites.
 *
 * The core's strings use the `eventful` text domain (Free's). On a site with
 * Eventful Pro but without Eventful (Free), no `eventful` translation is
 * usually installed, so Calendar Mode and the migration screens stayed in
 * English. Pro's translation template (`eventful-pro.pot`) includes the core's
 * strings, so a Pro translation can hold them. Here, a core string that has no
 * `eventful` translation is looked up in the `eventful-pro` translations.
 *
 * An `eventful` translation always wins; nothing changes on English sites or
 * when neither domain has the string.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class I18n {

	const DOMAIN   = 'eventful';
	const FALLBACK = 'eventful-pro';

	/**
	 * Inline script for script_fallback(): copies the eventful-pro strings (%s,
	 * or the loaded eventful-pro locale data when null) into the `eventful`
	 * domain wherever the `eventful` translations have none (setLocaleData merges).
	 */
	const SCRIPT = '(function(i,d){if(!i||!i.getLocaleData||!i.setLocaleData){return;}d=d?d.locale_data[d.domain]||d.locale_data.messages:i.getLocaleData("eventful-pro");if(!d){return;}var e=i.getLocaleData("eventful")||{},a={},k;for(k in d){if(""===k||!(e[k]&&e[k][0])){a[k]=d[k];}}i.setLocaleData(a,"eventful");})(window.wp&&window.wp.i18n,%s);';

	/**
	 * Hook the fallback filters.
	 *
	 * @return void
	 */
	public static function init() {
		add_filter( 'gettext_' . self::DOMAIN, array( __CLASS__, 'gettext' ), 10, 2 );
		add_filter( 'gettext_with_context_' . self::DOMAIN, array( __CLASS__, 'gettext_with_context' ), 10, 3 );
		add_filter( 'ngettext_' . self::DOMAIN, array( __CLASS__, 'ngettext' ), 10, 4 );
		add_filter( 'ngettext_with_context_' . self::DOMAIN, array( __CLASS__, 'ngettext_with_context' ), 10, 5 );
	}

	/**
	 * The same fallback for a script's `eventful` strings (JS has no gettext filters).
	 *
	 * Runs before the script: every `eventful` string without an `eventful`
	 * translation takes the eventful-pro one. Without $pro_path, the eventful-pro
	 * locale data the page already has is used (Pro's admin app, whose own text
	 * domain is eventful-pro and which holds the core screens); with $pro_path, the
	 * script's eventful-pro JSON is loaded from there (a core script whose text
	 * domain is `eventful`, such as the block editor panel). Nothing is added on
	 * en_US sites or when there is no eventful-pro translation to load.
	 *
	 * @param string      $handle   Registered script handle.
	 * @param string|null $pro_path Eventful Pro's languages folder, or null.
	 * @return void
	 */
	public static function script_fallback( $handle, $pro_path = null ) {
		if ( 'en_US' === determine_locale() ) {
			return;
		}
		$json = 'null';
		if ( null !== $pro_path ) {
			$json = load_script_textdomain( $handle, self::FALLBACK, $pro_path );
			if ( ! $json ) {
				return;
			}
		}
		wp_add_inline_script( $handle, sprintf( self::SCRIPT, $json ), 'before' );
	}

	/**
	 * __() and friends.
	 *
	 * @param string $translation Translation so far.
	 * @param string $text        Original.
	 * @return string
	 */
	public static function gettext( $translation, $text ) {
		if ( $translation !== $text || ! is_textdomain_loaded( self::FALLBACK ) ) {
			return $translation;
		}
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.I18n.NonSingularStringLiteralDomain -- runtime lookup of a string already extracted from core.
		return translate( $text, self::FALLBACK );
	}

	/**
	 * _x() and friends.
	 *
	 * @param string $translation Translation so far.
	 * @param string $text        Original.
	 * @param string $context     Context.
	 * @return string
	 */
	public static function gettext_with_context( $translation, $text, $context ) {
		if ( $translation !== $text || ! is_textdomain_loaded( self::FALLBACK ) ) {
			return $translation;
		}
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText, WordPress.WP.I18n.NonSingularStringLiteralContext, WordPress.WP.I18n.NonSingularStringLiteralDomain -- runtime lookup.
		return translate_with_gettext_context( $text, $context, self::FALLBACK );
	}

	/**
	 * _n().
	 *
	 * @param string $translation Translation so far.
	 * @param string $single      Singular.
	 * @param string $plural      Plural.
	 * @param int    $number      Number.
	 * @return string
	 */
	public static function ngettext( $translation, $single, $plural, $number ) {
		if ( $translation !== ( 1 === (int) $number ? $single : $plural ) || ! is_textdomain_loaded( self::FALLBACK ) ) {
			return $translation;
		}
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralSingle, WordPress.WP.I18n.NonSingularStringLiteralPlural, WordPress.WP.I18n.NonSingularStringLiteralDomain -- runtime lookup.
		return _n( $single, $plural, $number, self::FALLBACK );
	}

	/**
	 * _nx().
	 *
	 * @param string $translation Translation so far.
	 * @param string $single      Singular.
	 * @param string $plural      Plural.
	 * @param int    $number      Number.
	 * @param string $context     Context.
	 * @return string
	 */
	public static function ngettext_with_context( $translation, $single, $plural, $number, $context ) {
		if ( $translation !== ( 1 === (int) $number ? $single : $plural ) || ! is_textdomain_loaded( self::FALLBACK ) ) {
			return $translation;
		}
		// phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralSingle, WordPress.WP.I18n.NonSingularStringLiteralPlural, WordPress.WP.I18n.NonSingularStringLiteralContext, WordPress.WP.I18n.NonSingularStringLiteralDomain -- runtime lookup.
		return _nx( $single, $plural, $number, $context, self::FALLBACK );
	}
}
