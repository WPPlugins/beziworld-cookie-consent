<?php
/**
 * Settings form fields.
 *
 * @package Beziworld\CookieConsent
 */

namespace Beziworld\CookieConsent\Admin;

use Beziworld\CookieConsent\Settings\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Renders settings forms from the schema with the Beziworld Admin UI kit,
 * saved through admin-post.php one section at a time.
 */
class Fields {

	public const ACTION = 'bwcc_save_settings';

	/**
	 * Opens a settings form.
	 *
	 * @param string   $tab    Tab to return to.
	 * @param string[] $keys   Setting keys saved by the form.
	 * @param string   $extra  Extra query arguments of the return URL (section).
	 */
	public static function open_form( string $tab, array $keys, string $extra = '' ): void {
		$keys = array_values( array_intersect( $keys, array_keys( Schema::defaults() ) ) );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="bwcc-settings-form">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="bwcc_tab" value="' . esc_attr( $tab ) . '">';
		echo '<input type="hidden" name="bwcc_section" value="' . esc_attr( $extra ) . '">';
		echo '<input type="hidden" name="bwcc_keys" value="' . esc_attr( implode( ',', $keys ) ) . '">';
		wp_nonce_field( self::nonce_action( $tab, $extra, $keys ) );
	}

	/**
	 * Closes a settings form with the save bar.
	 */
	public static function close_form(): void {
		echo '<div class="bw-savebar"><button type="submit" class="bw-btn bw-btn--primary">' . esc_html__( 'Save changes', 'beziworld-cookie-consent' ) . '</button></div>';
		echo '</form>';
	}

	/**
	 * Keys of a schema section.
	 *
	 * @param string $section Section id.
	 * @return string[]
	 */
	public static function section_keys( string $section ): array {
		$keys = array();
		foreach ( Schema::fields() as $key => $field ) {
			if ( ( $field['section'] ?? '' ) === $section ) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

	/**
	 * Renders a table of fields.
	 *
	 * @param string[] $keys Setting keys.
	 */
	public static function table( array $keys ): void {
		$fields = Schema::fields();
		echo '<table class="form-table" role="presentation"><tbody>';
		foreach ( $keys as $key ) {
			if ( isset( $fields[ $key ] ) ) {
				self::row( $key, $fields[ $key ] );
			}
		}
		echo '</tbody></table>';
	}

	/**
	 * Prints one field row.
	 *
	 * @param string               $id    Setting key.
	 * @param array<string, mixed> $field Definition.
	 */
	public static function row( string $id, array $field ): void {
		$value   = bwcc()->settings()->get( $id );
		$name    = 'bwcc[' . $id . ']';
		$input   = 'bwcc-field-' . $id;
		$type    = (string) $field['type'];
		$label   = (string) $field['label'];
		$desc_id = $input . '-desc';
		$desc    = (string) ( $field['description'] ?? '' );
		$aria    = '' !== $desc ? $desc_id : '';

		echo '<tr class="bwcc-row bwcc-row--' . esc_attr( $id ) . '"><th scope="row">';
		if ( 'bool' === $type ) {
			echo esc_html( $label );
		} else {
			echo '<label for="' . esc_attr( $input ) . '">' . esc_html( $label ) . '</label>';
		}
		echo '</th><td>';

		switch ( $type ) {
			case 'bool':
				printf(
					'<input type="hidden" name="%1$s" value="0"><label class="bw-switch"><input type="checkbox" id="%2$s" name="%1$s" value="1" data-bwcc-field="%3$s"%4$s%5$s><span class="bw-switch__track" aria-hidden="true"></span><span class="bwcc-switch-label" data-on="%6$s" data-off="%7$s">%8$s</span></label>',
					esc_attr( $name ),
					esc_attr( $input ),
					esc_attr( $id ),
					checked( (bool) $value, true, false ),
					'' !== $aria ? ' aria-describedby="' . esc_attr( $aria ) . '"' : '',
					esc_attr__( 'On', 'beziworld-cookie-consent' ),
					esc_attr__( 'Off', 'beziworld-cookie-consent' ),
					esc_html( $value ? __( 'On', 'beziworld-cookie-consent' ) : __( 'Off', 'beziworld-cookie-consent' ) )
				);
				break;
			case 'select':
			case 'preset':
				$options = 'preset' === $type ? bwcc()->get( 'presets' )->labels() : (array) $field['options'];
				echo '<select class="bw-select" id="' . esc_attr( $input ) . '" name="' . esc_attr( $name ) . '" data-bwcc-field="' . esc_attr( $id ) . '"' . ( '' !== $aria ? ' aria-describedby="' . esc_attr( $aria ) . '"' : '' ) . '>';
				foreach ( $options as $key => $text ) {
					echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( (string) $value, (string) $key, false ) . '>' . esc_html( (string) $text ) . '</option>';
				}
				echo '</select>';
				break;
			case 'page':
				wp_dropdown_pages(
					array(
						'name'              => esc_attr( $name ),
						'id'                => esc_attr( $input ),
						'class'             => 'bw-select',
						'selected'          => (int) $value,
						'show_option_none'  => esc_html__( 'Not set', 'beziworld-cookie-consent' ),
						'option_none_value' => '0',
					)
				);
				break;
			case 'int':
				printf(
					'<span class="bwcc-number"><input type="number" class="bw-input bw-input--num" id="%1$s" name="%2$s" value="%3$s" data-bwcc-field="%4$s"%5$s%6$s%7$s>%8$s</span>',
					esc_attr( $input ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( $id ),
					isset( $field['min'] ) ? ' min="' . esc_attr( (string) $field['min'] ) . '"' : '',
					isset( $field['max'] ) ? ' max="' . esc_attr( (string) $field['max'] ) . '"' : '',
					'' !== $aria ? ' aria-describedby="' . esc_attr( $aria ) . '"' : '',
					! empty( $field['suffix'] ) ? '<span class="bwcc-suffix">' . esc_html( (string) $field['suffix'] ) . '</span>' : ''
				);
				break;
			case 'color':
				$picker = preg_match( '/^#[0-9a-fA-F]{6}/', (string) $value, $match ) ? substr( $match[0], 0, 7 ) : '#000000';
				printf(
					'<span class="bwcc-color-control"><input type="color" class="bwcc-color" value="%1$s" data-bwcc-color-picker="%2$s" aria-label="%3$s"><input type="text" class="bw-input bwcc-color-value" id="%2$s" name="%4$s" value="%5$s" data-bwcc-field="%6$s" spellcheck="false"%7$s></span>',
					esc_attr( $picker ),
					esc_attr( $input ),
					esc_attr( sprintf( /* translators: %s: colour field label. */ __( 'Open colour picker for %s', 'beziworld-cookie-consent' ), $label ) ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( $id ),
					'' !== $aria ? ' aria-describedby="' . esc_attr( $aria ) . '"' : ''
				);
				break;
			case 'proxies':
			case 'textarea':
				echo '<textarea class="bw-textarea" id="' . esc_attr( $input ) . '" name="' . esc_attr( $name ) . '" rows="4" data-bwcc-field="' . esc_attr( $id ) . '" placeholder="' . esc_attr( (string) ( $field['placeholder'] ?? '' ) ) . '"' . ( '' !== $aria ? ' aria-describedby="' . esc_attr( $aria ) . '"' : '' ) . '>' . esc_textarea( (string) $value ) . '</textarea>';
				break;
			default:
				printf(
					'<input type="text" class="bw-input" id="%1$s" name="%2$s" value="%3$s" placeholder="%4$s" data-bwcc-field="%5$s"%6$s>',
					esc_attr( $input ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					esc_attr( (string) ( $field['placeholder'] ?? '' ) ),
					esc_attr( $id ),
					'' !== $aria ? ' aria-describedby="' . esc_attr( $aria ) . '"' : ''
				);
		}

		if ( '' !== $desc ) {
			echo '<p class="description" id="' . esc_attr( $desc_id ) . '">' . esc_html( $desc ) . '</p>';
		}
		echo '</td></tr>';
	}

	/**
	 * Saves a settings form.
	 */
	public static function save(): void {
		if ( ! current_user_can( \Beziworld\CookieConsent\Plugin::capability() ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'beziworld-cookie-consent' ), 403 );
		}
		if ( bwcc()->settings()->is_shared() && ! current_user_can( 'manage_network_options' ) ) {
			wp_die( esc_html__( 'These settings are shared from the main site and can only be changed by a network administrator.', 'beziworld-cookie-consent' ), 403 );
		}
		$tab     = isset( $_POST['bwcc_tab'] ) ? sanitize_key( wp_unslash( $_POST['bwcc_tab'] ) ) : 'banner';
		$section = isset( $_POST['bwcc_section'] ) ? sanitize_key( wp_unslash( $_POST['bwcc_section'] ) ) : '';
		$keys    = isset( $_POST['bwcc_keys'] ) ? array_filter( array_map( 'sanitize_key', explode( ',', sanitize_text_field( wp_unslash( $_POST['bwcc_keys'] ) ) ) ) ) : array();
		$keys    = array_values( array_intersect( $keys, array_keys( Schema::defaults() ) ) );
		check_admin_referer( self::nonce_action( $tab, $section, $keys ) );
		if ( ! current_user_can( 'manage_options' ) ) {
			$keys = array_diff( $keys, array( 'delete_on_uninstall' ) );
		}
		// Cleaned on read; Settings::update() then validates each whitelisted value against its field definition.
		$input = isset( $_POST['bwcc'] ) && is_array( $_POST['bwcc'] ) ? map_deep( wp_unslash( $_POST['bwcc'] ), 'sanitize_textarea_field' ) : array();
		$saved = bwcc()->settings()->update( (array) $input, $keys );
		bwcc()->get( 'rules' )->flush();

		$args = array( 'bwcc_notice' => $saved ? 'saved' : 'savefail' );
		if ( '' !== $section ) {
			$args['section'] = $section;
		}
		wp_safe_redirect( AdminPage::url( $tab, $args ) );
		exit;
	}

	/**
	 * Nonce action bound to the exact form context and field whitelist.
	 *
	 * @param string   $tab     Return tab.
	 * @param string   $section Return section.
	 * @param string[] $keys    Setting keys.
	 */
	protected static function nonce_action( string $tab, string $section, array $keys ): string {
		return self::ACTION . '|' . sanitize_key( $tab ) . '|' . sanitize_key( $section ) . '|' . implode( ',', array_map( 'sanitize_key', $keys ) );
	}
}
