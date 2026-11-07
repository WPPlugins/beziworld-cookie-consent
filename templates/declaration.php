<?php
/**
 * Cookie declaration (shortcode [bwcc_cookie_declaration] and block).
 *
 * Generated from the services found by the scanner and reviewed by the
 * administrator. Override by copying to
 * yourtheme/beziworld-cookie-consent/declaration.php.
 *
 * @package Beziworld\CookieConsent
 *
 * @var array<string, mixed> $args Template variables: categories, updated, show_button.
 */

defined( 'ABSPATH' ) || exit;
?>
<div class="bwcc-declaration">
	<p class="bwcc-declaration__intro">
		<?php esc_html_e( 'This page lists the cookies and similar technologies used on this website, grouped by purpose. Necessary cookies are set without consent; all others only with your consent, which you can change or withdraw at any time.', 'beziworld-cookie-consent' ); ?>
	</p>
	<?php if ( $args['show_button'] ) : ?>
		<p><button type="button" class="bwcc-btn bwcc-btn--primary" data-bwcc-open><?php esc_html_e( 'Change cookie settings', 'beziworld-cookie-consent' ); ?></button></p>
		<p class="bwcc-declaration__id" data-bwcc-declaration-id hidden><?php esc_html_e( 'Your consent ID:', 'beziworld-cookie-consent' ); ?> <code></code></p>
	<?php endif; ?>
	<?php foreach ( $args['categories'] as $bwcc_id => $bwcc_cat ) : ?>
		<section class="bwcc-declaration__cat" id="bwcc-declaration-<?php echo esc_attr( $bwcc_id ); ?>">
			<h3><?php echo esc_html( $bwcc_cat['label'] ); ?> <span class="bwcc-declaration__count">(<?php echo esc_html( (string) count( $bwcc_cat['services'] ) ); ?>)</span></h3>
			<p><?php echo esc_html( $bwcc_cat['description'] ); ?></p>
			<?php if ( empty( $bwcc_cat['services'] ) ) : ?>
				<p><em><?php esc_html_e( 'No services in this category.', 'beziworld-cookie-consent' ); ?></em></p>
			<?php else : ?>
				<div class="bwcc-declaration__scroll">
					<table class="bwcc-table bwcc-declaration__table">
						<thead>
							<tr>
								<th scope="col"><?php esc_html_e( 'Name', 'beziworld-cookie-consent' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Provider', 'beziworld-cookie-consent' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Purpose', 'beziworld-cookie-consent' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Lifetime', 'beziworld-cookie-consent' ); ?></th>
								<th scope="col"><?php esc_html_e( 'Country', 'beziworld-cookie-consent' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $bwcc_cat['services'] as $bwcc_service ) : ?>
								<?php
								$bwcc_rows = ! empty( $bwcc_service['cookies'] ) ? $bwcc_service['cookies'] : array(
									array(
										'name'     => '',
										'duration' => '',
										'purpose'  => $bwcc_service['description'],
									),
								);
								?>
								<?php foreach ( $bwcc_rows as $bwcc_index => $bwcc_cookie ) : ?>
									<tr>
										<td>
											<?php if ( '' !== $bwcc_cookie['name'] ) : ?>
												<code><?php echo esc_html( $bwcc_cookie['name'] ); ?></code>
											<?php endif; ?>
											<?php if ( 0 === $bwcc_index ) : ?>
												<div class="bwcc-declaration__service"><?php echo esc_html( $bwcc_service['name'] ); ?></div>
											<?php endif; ?>
										</td>
										<td>
											<?php if ( '' !== $bwcc_service['privacy'] ) : ?>
												<a href="<?php echo esc_url( $bwcc_service['privacy'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $bwcc_service['provider'] ); ?></a>
											<?php else : ?>
												<?php echo esc_html( $bwcc_service['provider'] ); ?>
											<?php endif; ?>
										</td>
										<td><?php echo esc_html( '' !== $bwcc_cookie['purpose'] ? $bwcc_cookie['purpose'] : $bwcc_service['description'] ); ?></td>
										<td><?php echo esc_html( $bwcc_cookie['duration'] ); ?></td>
										<td><?php echo esc_html( $bwcc_service['country'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>
			<?php endif; ?>
		</section>
	<?php endforeach; ?>
	<?php if ( '' !== $args['updated'] ) : ?>
		<p class="bwcc-declaration__updated">
			<?php
			/* translators: %s: date of the last scan. */
			echo esc_html( sprintf( __( 'Last checked: %s', 'beziworld-cookie-consent' ), $args['updated'] ) );
			?>
		</p>
	<?php endif; ?>
</div>
