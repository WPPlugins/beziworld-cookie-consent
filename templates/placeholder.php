<?php
/**
 * Placeholder of a blocked embed (video, map, widget).
 *
 * Override by copying to yourtheme/beziworld-cookie-consent/placeholder.php.
 * Keep the data-bwcc-* attributes, the [data-bwcc-load] button and the
 * <template> with the original iframe.
 *
 * @package Beziworld\CookieConsent
 *
 * @var array<string, mixed> $args Template variables: service, service_name, category, category_label, embed, src, host, thumbnail, width, height, title, held.
 */

use Beziworld\CookieConsent\Blocking\Placeholders;

defined( 'ABSPATH' ) || exit;

$bwcc_style = '';
if ( $args['width'] > 0 && $args['height'] > 0 ) {
	$bwcc_style = sprintf( 'aspect-ratio:%d/%d;max-width:%dpx;', (int) $args['width'], (int) $args['height'], (int) $args['width'] );
} elseif ( in_array( $args['embed'], array( 'youtube', 'vimeo' ), true ) ) {
	$bwcc_style = 'aspect-ratio:16/9;';
}
$bwcc_title = '' !== $args['title'] ? $args['title'] : $args['service_name'];
?>
<div class="bwcc-placeholder bwcc-placeholder--<?php echo esc_attr( $args['embed'] ); ?>" data-bwcc-placeholder data-bwcc-category="<?php echo esc_attr( $args['category'] ); ?>" data-bwcc-service="<?php echo esc_attr( $args['service'] ); ?>" style="<?php echo esc_attr( $bwcc_style ); ?>">
	<?php if ( '' !== $args['thumbnail'] ) : ?>
		<img class="bwcc-placeholder__thumb" src="<?php echo esc_url( $args['thumbnail'] ); ?>" alt="" loading="lazy" decoding="async">
	<?php else : ?>
		<span class="bwcc-placeholder__art" aria-hidden="true"></span>
	<?php endif; ?>
	<div class="bwcc-placeholder__body">
		<p class="bwcc-placeholder__title"><?php echo esc_html( $bwcc_title ); ?></p>
		<p class="bwcc-placeholder__text">
			<?php
			echo esc_html(
				sprintf(
					/* translators: 1: service name, 2: consent category. */
					__( 'This content is provided by %1$s. Loading it sends your IP address to the provider and may set cookies. It is allowed by the "%2$s" category.', 'beziworld-cookie-consent' ),
					$args['service_name'],
					$args['category_label']
				)
			);
			?>
		</p>
		<p class="bwcc-placeholder__actions">
			<button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-load><?php esc_html_e( 'Load and accept', 'beziworld-cookie-consent' ); ?></button>
			<button type="button" class="bwcc-linkbtn" data-bwcc-open><?php esc_html_e( 'Cookie settings', 'beziworld-cookie-consent' ); ?></button>
		</p>
	</div>
	<template class="bwcc-placeholder__content"><?php echo wp_kses( (string) $args['held'], Placeholders::allowed_html() ); ?></template>
</div>
