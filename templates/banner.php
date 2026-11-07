<?php
/**
 * Consent banner (first layer) and preference centre (second layer).
 *
 * Override by copying to yourtheme/beziworld-cookie-consent/banner.php.
 * Keep the ids (bwcc, bwcc-banner, bwcc-prefs) and the data-bwcc-* attributes
 * the script relies on. Accept and Reject must keep the same visual weight.
 *
 * @package Beziworld\CookieConsent
 *
 * @var array<string, mixed> $args Template variables: texts, categories, classes, close_button, privacy_url, declaration_url.
 */

defined( 'ABSPATH' ) || exit;

$bwcc_t = $args['texts'];
?>
<div id="bwcc" class="<?php echo esc_attr( $args['classes'] ); ?>" data-bwcc-root hidden>
	<dialog id="bwcc-banner" class="bwcc-banner" aria-labelledby="bwcc-banner-title" aria-describedby="bwcc-banner-text">
		<div class="bwcc-banner__inner">
			<div class="bwcc-banner__content">
				<h2 id="bwcc-banner-title" class="bwcc-banner__title"><?php echo esc_html( $bwcc_t['title'] ); ?></h2>
				<div id="bwcc-banner-text" class="bwcc-banner__text">
					<p data-bwcc-model-text="in"><?php echo esc_html( $bwcc_t['message'] ); ?></p>
					<p data-bwcc-model-text="out" hidden><?php echo esc_html( $bwcc_t['optout_message'] ); ?></p>
					<p data-bwcc-model-text="notice" hidden><?php echo esc_html( $bwcc_t['notice_message'] ); ?></p>
					<p class="bwcc-gpc" data-bwcc-gpc="optout" hidden><?php esc_html_e( 'Opt-out request honored: your browser sent a Global Privacy Control signal, so we do not sell or share your personal information or use it for targeted advertising.', 'beziworld-cookie-consent' ); ?></p>
					<p class="bwcc-gpc" data-bwcc-gpc="optin" hidden><?php esc_html_e( 'Global Privacy Control signal detected: marketing cookies stay off unless you switch them on.', 'beziworld-cookie-consent' ); ?></p>
					<?php if ( '' !== $args['privacy_url'] || '' !== $args['declaration_url'] ) : ?>
						<p class="bwcc-banner__links">
							<?php if ( '' !== $args['privacy_url'] ) : ?>
								<a href="<?php echo esc_url( $args['privacy_url'] ); ?>"><?php esc_html_e( 'Privacy policy', 'beziworld-cookie-consent' ); ?></a>
							<?php endif; ?>
							<?php if ( '' !== $args['declaration_url'] ) : ?>
								<a href="<?php echo esc_url( $args['declaration_url'] ); ?>"><?php esc_html_e( 'Cookie declaration', 'beziworld-cookie-consent' ); ?></a>
							<?php endif; ?>
						</p>
					<?php endif; ?>
				</div>
			</div>
			<div class="bwcc-banner__actions">
				<button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-action="reject"><?php echo esc_html( $bwcc_t['reject'] ); ?></button>
				<button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-action="accept"><?php echo esc_html( $bwcc_t['accept'] ); ?></button>
				<button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-action="optout" hidden><?php echo esc_html( $bwcc_t['optout'] ); ?></button>
				<button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-action="ok" hidden><?php echo esc_html( $bwcc_t['ok'] ); ?></button>
				<button type="button" class="bwcc-btn bwcc-btn--secondary" data-bwcc-action="settings" aria-haspopup="dialog"><?php echo esc_html( $bwcc_t['settings'] ); ?></button>
			</div>
			<?php if ( $args['close_button'] ) : ?>
				<button type="button" class="bwcc-close" data-bwcc-action="close" aria-label="<?php esc_attr_e( 'Close and reject optional cookies', 'beziworld-cookie-consent' ); ?>"><span aria-hidden="true">&times;</span></button>
			<?php endif; ?>
		</div>
	</dialog>

	<dialog id="bwcc-prefs" class="bwcc-prefs" aria-labelledby="bwcc-prefs-title">
		<div class="bwcc-prefs__inner">
			<div class="bwcc-prefs__head">
				<h2 id="bwcc-prefs-title" class="bwcc-prefs__title" tabindex="-1"><?php esc_html_e( 'Cookie settings', 'beziworld-cookie-consent' ); ?></h2>
				<button type="button" class="bwcc-close" data-bwcc-action="prefs-close" aria-label="<?php esc_attr_e( 'Close the settings', 'beziworld-cookie-consent' ); ?>"><span aria-hidden="true">&times;</span></button>
			</div>
			<div class="bwcc-prefs__body">
				<p><?php esc_html_e( 'Choose which cookies and similar technologies we may use. Necessary ones are always on. You can change or withdraw your consent here at any time; withdrawing deletes the cookies of the category.', 'beziworld-cookie-consent' ); ?></p>
				<p class="bwcc-gpc" data-bwcc-gpc hidden><?php esc_html_e( 'Your browser sends a Global Privacy Control signal. Marketing is off by default.', 'beziworld-cookie-consent' ); ?></p>
				<?php foreach ( $args['categories'] as $bwcc_id => $bwcc_cat ) : ?>
					<section class="bwcc-cat" aria-labelledby="bwcc-cat-<?php echo esc_attr( $bwcc_id ); ?>">
						<div class="bwcc-cat__head">
							<h3 id="bwcc-cat-<?php echo esc_attr( $bwcc_id ); ?>" class="bwcc-cat__title"><?php echo esc_html( $bwcc_cat['label'] ); ?></h3>
							<label class="bwcc-switch">
								<input type="checkbox" role="switch" data-bwcc-cat="<?php echo esc_attr( $bwcc_id ); ?>" aria-labelledby="bwcc-cat-<?php echo esc_attr( $bwcc_id ); ?>" aria-describedby="bwcc-cat-<?php echo esc_attr( $bwcc_id ); ?>-desc"<?php echo $bwcc_cat['required'] ? ' checked disabled' : ''; ?>>
								<span class="bwcc-switch__track" aria-hidden="true"></span>
								<span class="bwcc-switch__text"><?php echo $bwcc_cat['required'] ? esc_html__( 'Always on', 'beziworld-cookie-consent' ) : ''; ?></span>
							</label>
						</div>
						<p id="bwcc-cat-<?php echo esc_attr( $bwcc_id ); ?>-desc" class="bwcc-cat__desc"><?php echo esc_html( $bwcc_cat['description'] ); ?></p>
						<?php if ( ! empty( $bwcc_cat['services'] ) ) : ?>
							<details class="bwcc-cat__details">
								<summary>
									<?php
									/* translators: %d: number of services. */
									echo esc_html( sprintf( _n( '%d service', '%d services', count( $bwcc_cat['services'] ), 'beziworld-cookie-consent' ), count( $bwcc_cat['services'] ) ) );
									?>
								</summary>
								<?php foreach ( $bwcc_cat['services'] as $bwcc_service ) : ?>
									<div class="bwcc-service">
										<p class="bwcc-service__name"><strong><?php echo esc_html( $bwcc_service['name'] ); ?></strong>
											<?php if ( '' !== $bwcc_service['provider'] ) : ?>
												<span class="bwcc-service__provider">&middot; <?php echo esc_html( $bwcc_service['provider'] ); ?></span>
											<?php endif; ?>
										</p>
										<?php if ( '' !== $bwcc_service['description'] ) : ?>
											<p class="bwcc-service__desc"><?php echo esc_html( $bwcc_service['description'] ); ?></p>
										<?php endif; ?>
										<?php if ( '' !== $bwcc_service['country'] || '' !== $bwcc_service['privacy'] ) : ?>
											<p class="bwcc-service__meta">
												<?php if ( '' !== $bwcc_service['country'] ) : ?>
													<?php
													/* translators: %s: country codes. */
													echo esc_html( sprintf( __( 'Data processed in: %s', 'beziworld-cookie-consent' ), $bwcc_service['country'] ) );
													?>
												<?php endif; ?>
												<?php if ( '' !== $bwcc_service['privacy'] ) : ?>
													<a href="<?php echo esc_url( $bwcc_service['privacy'] ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy of the provider', 'beziworld-cookie-consent' ); ?></a>
												<?php endif; ?>
											</p>
										<?php endif; ?>
										<?php if ( ! empty( $bwcc_service['cookies'] ) ) : ?>
											<table class="bwcc-table">
												<thead><tr><th scope="col"><?php esc_html_e( 'Cookie', 'beziworld-cookie-consent' ); ?></th><th scope="col"><?php esc_html_e( 'Lifetime', 'beziworld-cookie-consent' ); ?></th><th scope="col"><?php esc_html_e( 'Purpose', 'beziworld-cookie-consent' ); ?></th></tr></thead>
												<tbody>
													<?php foreach ( $bwcc_service['cookies'] as $bwcc_cookie ) : ?>
														<tr><td><code><?php echo esc_html( $bwcc_cookie['name'] ); ?></code></td><td><?php echo esc_html( $bwcc_cookie['duration'] ); ?></td><td><?php echo esc_html( $bwcc_cookie['purpose'] ); ?></td></tr>
													<?php endforeach; ?>
												</tbody>
											</table>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
							</details>
						<?php endif; ?>
					</section>
				<?php endforeach; ?>
				<p class="bwcc-prefs__id" data-bwcc-id-wrap hidden><?php esc_html_e( 'Your consent ID:', 'beziworld-cookie-consent' ); ?> <code data-bwcc-id></code></p>
			</div>
			<div class="bwcc-prefs__actions">
				<button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-action="reject"><?php echo esc_html( $bwcc_t['reject'] ); ?></button>
				<button type="button" class="bwcc-btn bwcc-btn--secondary" data-bwcc-action="save"><?php echo esc_html( $bwcc_t['save'] ); ?></button>
				<button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-action="accept"><?php echo esc_html( $bwcc_t['accept'] ); ?></button>
			</div>
		</div>
	</dialog>
</div>
<template id="bwcc-placeholder-tpl"><div class="bwcc-placeholder bwcc-placeholder--generic" data-bwcc-placeholder data-bwcc-dynamic><span class="bwcc-placeholder__art" aria-hidden="true"></span><div class="bwcc-placeholder__body"><p class="bwcc-placeholder__text"><?php esc_html_e( 'This external content is blocked until you consent to the cookies it needs.', 'beziworld-cookie-consent' ); ?></p><p class="bwcc-placeholder__actions"><button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-load><?php esc_html_e( 'Load and accept', 'beziworld-cookie-consent' ); ?></button> <button type="button" class="bwcc-linkbtn" data-bwcc-open><?php esc_html_e( 'Cookie settings', 'beziworld-cookie-consent' ); ?></button></p></div></div></template>
