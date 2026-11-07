<?php
/**
 * Content held back until consent (shortcode [bwcc_block] and the Consent gate block).
 *
 * The content sits in an inert <template> and is inserted by the script once
 * the category is accepted. It is limited to the HTML allowed in posts; a
 * video or a map is an iframe built by the plugin from the URL of a known
 * provider. Override by copying to yourtheme/beziworld-cookie-consent/gate.php.
 *
 * @package Beziworld\CookieConsent
 *
 * @var array<string, mixed> $args Template variables: category, category_label, content, embed, embed_title, message.
 */

use Beziworld\CookieConsent\Front\Embeds;
use Beziworld\CookieConsent\Front\Shortcodes;

defined( 'ABSPATH' ) || exit;

$bwcc_embed = ! empty( $args['embed'] ) && is_array( $args['embed'] ) ? Embeds::iframe( $args['embed'], (string) ( $args['embed_title'] ?? '' ) ) : '';
?>
<div class="bwcc-gate" data-bwcc-gate-box data-bwcc-category="<?php echo esc_attr( $args['category'] ); ?>">
	<div class="bwcc-gate__notice" data-bwcc-gate-notice>
		<p><?php echo esc_html( $args['message'] ); ?></p>
		<p><button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-load><?php esc_html_e( 'Load and accept', 'beziworld-cookie-consent' ); ?></button> <button type="button" class="bwcc-linkbtn" data-bwcc-open><?php esc_html_e( 'Cookie settings', 'beziworld-cookie-consent' ); ?></button></p>
	</div>
	<template data-bwcc-gate data-bwcc-category="<?php echo esc_attr( $args['category'] ); ?>"><?php echo wp_kses( $bwcc_embed, Embeds::allowed_html() ); ?><?php echo wp_kses_post( Shortcodes::safe_content( (string) $args['content'] ) ); ?></template>
</div>
