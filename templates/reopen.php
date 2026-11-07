<?php
/**
 * Floating button that reopens the cookie settings.
 *
 * Override by copying to yourtheme/beziworld-cookie-consent/reopen.php.
 * The button must keep the data-bwcc-open attribute.
 *
 * @package Beziworld\CookieConsent
 *
 * @var array<string, mixed> $args Template variables: position (left or right).
 */

defined( 'ABSPATH' ) || exit;
?>
<button type="button" id="bwcc-reopen" class="bwcc-reopen bwcc-reopen--<?php echo esc_attr( $args['position'] ); ?>" data-bwcc-open hidden aria-label="<?php esc_attr_e( 'Cookie settings', 'beziworld-cookie-consent' ); ?>" title="<?php esc_attr_e( 'Cookie settings', 'beziworld-cookie-consent' ); ?>">
	<svg viewBox="0 0 24 24" width="22" height="22" aria-hidden="true" focusable="false"><path fill="currentColor" d="M12 2a10 10 0 1 0 10 10 4 4 0 0 1-5-5 4 4 0 0 1-5-5zm-4.5 9a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm3 5a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm5-2a1 1 0 1 1 0 2 1 1 0 0 1 0-2zM9 6.5a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/></svg>
</button>
