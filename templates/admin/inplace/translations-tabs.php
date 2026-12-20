<?php
/**
 * Zakładki tłumaczeń w miejscu (panel produktu, ekran termu): jedna na każdy język poza domyślnym.
 *
 * @var \TapLang\Core\Language[]                 $taplang_languages  kod => język
 * @var array<string,array>                       $taplang_fields     definicje z FieldRegistry
 * @var array<string,string>                      $taplang_source     pole => wartość źródłowa
 * @var \TapLang\Core\Language|null              $taplang_default
 * @var array<string,array<string,string>>        $taplang_values     kod => pole => tłumaczenie
 * @var array<string,string>                      $taplang_status     kod => status
 * @var array<string,string>                      $taplang_view_urls  kod => adres na froncie
 * @var string                                    $taplang_object_type
 * @var int                                       $taplang_object_id
 */

use TapLang\Core\Language;
use TapLang\Admin\TranslationStatus;
use TapLang\InPlace\TranslationStore;

defined( 'ABSPATH' ) || exit;

$taplang_first        = (string) array_key_first( $taplang_languages );
$taplang_default_code = $taplang_default ? strtoupper( $taplang_default->code ) : '';
?>
<div class="taplang-inplace" data-object-type="<?php echo esc_attr( $taplang_object_type ); ?>" data-object-id="<?php echo esc_attr( (string) $taplang_object_id ); ?>">
	<div class="taplang-inplace__tabs" role="tablist">
		<?php foreach ( $taplang_languages as $taplang_code => $taplang_language ) : ?>
			<button type="button" role="tab" class="taplang-inplace__tab<?php echo $taplang_code === $taplang_first ? ' is-active' : ''; ?>"
				id="taplang-inplace-tab-<?php echo esc_attr( $taplang_code ); ?>"
				aria-controls="taplang-inplace-<?php echo esc_attr( $taplang_code ); ?>"
				aria-selected="<?php echo $taplang_code === $taplang_first ? 'true' : 'false'; ?>"
				data-lang="<?php echo esc_attr( $taplang_code ); ?>">
				<?php echo wp_kses( Language::get_flag_img( $taplang_code ), \TapLang\Helpers\SecurityHelper::flag_allowed_html() ); ?>
				<span class="taplang-inplace__tab-name"><?php echo esc_html( $taplang_language->native_name ); ?></span>
				<span class="<?php echo esc_attr( TranslationStatus::css_class( $taplang_status[ $taplang_code ] ) ); ?>"><?php echo esc_html( TranslationStatus::label( $taplang_status[ $taplang_code ] ) ); ?></span>
			</button>
		<?php endforeach; ?>
	</div>

	<?php foreach ( $taplang_languages as $taplang_code => $taplang_language ) : ?>
		<?php $taplang_editor_prefix = 'taplang_i18n_' . preg_replace( '/[^a-z0-9_]/', '_', strtolower( $taplang_code ) ) . '_'; ?>
		<div class="taplang-inplace__panel<?php echo $taplang_code === $taplang_first ? ' is-active' : ''; ?>"
			id="taplang-inplace-<?php echo esc_attr( $taplang_code ); ?>" role="tabpanel"
			aria-labelledby="taplang-inplace-tab-<?php echo esc_attr( $taplang_code ); ?>"
			data-lang="<?php echo esc_attr( $taplang_code ); ?>">

			<div class="taplang-inplace__toolbar">
				<span class="description">
					<?php
					printf(
						/* translators: 1: language name, 2: default language code, e.g. PL */
						esc_html__( 'Empty fields show the original (%2$s) text in %1$s.', 'taplang' ),
						esc_html( $taplang_language->native_name ),
						esc_html( $taplang_default_code )
					);
					?>
				</span>
				<span class="taplang-inplace__actions" data-lang="<?php echo esc_attr( $taplang_code ); ?>"></span>
				<?php if ( ! empty( $taplang_view_urls[ $taplang_code ] ) ) : ?>
					<a class="button button-small" href="<?php echo esc_url( $taplang_view_urls[ $taplang_code ] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'taplang' ); ?></a>
				<?php endif; ?>
			</div>

			<?php if ( TranslationStore::STATUS_OUTDATED === $taplang_status[ $taplang_code ] ) : ?>
				<p class="taplang-inplace__outdated">
					<label>
						<input type="checkbox" name="taplang_i18n_mark_current[]" value="<?php echo esc_attr( $taplang_code ); ?>">
						<?php esc_html_e( 'The original changed after this translation. Mark the translation as up to date', 'taplang' ); ?>
					</label>
				</p>
			<?php endif; ?>

			<?php foreach ( $taplang_fields as $taplang_key => $taplang_field ) : ?>
				<?php
				$taplang_name   = 'taplang_i18n[' . $taplang_code . '][' . $taplang_key . ']';
				$taplang_id     = $taplang_editor_prefix . $taplang_key;
				$taplang_value  = (string) ( $taplang_values[ $taplang_code ][ $taplang_key ] ?? '' );
				$taplang_origin = (string) ( $taplang_source[ $taplang_key ] ?? '' );
				?>
				<div class="taplang-inplace__field taplang-inplace__field--<?php echo esc_attr( $taplang_field['type'] ); ?>" data-field="<?php echo esc_attr( $taplang_key ); ?>">
					<label class="taplang-inplace__label" for="<?php echo esc_attr( $taplang_id ); ?>"><?php echo esc_html( $taplang_field['label'] ); ?></label>

					<?php if ( 'editor' === $taplang_field['type'] ) : ?>
						<?php
						wp_editor(
							$taplang_value,
							$taplang_id,
							[
								'textarea_name' => $taplang_name,
								'textarea_rows' => 'content' === $taplang_key ? 12 : 5,
								'media_buttons' => 'content' === $taplang_key,
							]
						);
						?>
					<?php elseif ( 'textarea' === $taplang_field['type'] ) : ?>
						<textarea class="large-text" rows="4" id="<?php echo esc_attr( $taplang_id ); ?>" name="<?php echo esc_attr( $taplang_name ); ?>" placeholder="<?php echo esc_attr( wp_strip_all_tags( $taplang_origin ) ); ?>"><?php echo esc_textarea( $taplang_value ); ?></textarea>
					<?php else : ?>
						<input type="text" class="large-text" id="<?php echo esc_attr( $taplang_id ); ?>" name="<?php echo esc_attr( $taplang_name ); ?>"
							value="<?php echo esc_attr( 'slug' === $taplang_field['type'] ? rawurldecode( $taplang_value ) : $taplang_value ); ?>"
							placeholder="<?php echo esc_attr( $taplang_origin ); ?>">
						<?php if ( 'slug' === $taplang_field['type'] ) : ?>
							<p class="description"><?php esc_html_e( 'Leave empty to build it from the translated title.', 'taplang' ); ?></p>
						<?php endif; ?>
					<?php endif; ?>

					<?php if ( '' !== trim( $taplang_origin ) && in_array( $taplang_field['type'], [ 'editor', 'textarea' ], true ) ) : ?>
						<details class="taplang-inplace__source">
							<summary>
								<?php
								/* translators: %s: default language code, e.g. PL */
								printf( esc_html__( 'Original (%s)', 'taplang' ), esc_html( $taplang_default_code ) );
								?>
							</summary>
							<div class="taplang-inplace__source-body"><?php echo wp_kses_post( wpautop( $taplang_origin ) ); ?></div>
						</details>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
		</div>
	<?php endforeach; ?>
</div>
