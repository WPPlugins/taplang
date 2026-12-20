<?php
defined( 'ABSPATH' ) || exit;

/** @var string $taxonomy */
/** @var \TapLang\Core\Language[] $languages */
/** @var string $default_lang */
?>
<?php if ( ! empty( $languages ) ) : ?>
	<div class="form-field">
		<label for="taplang_term_language"><?php esc_html_e( 'Language (TapLang)', 'taplang' ); ?></label>
		<?php wp_nonce_field( 'taplang_save_term_lang', 'taplang_term_lang_nonce' ); ?>
		<select name="taplang_term_language" id="taplang_term_language">
			<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
				<option value="<?php echo esc_attr( $taplang_code ); ?>" <?php selected( $taplang_code, $default_lang ); ?>>
					<?php echo esc_html( $taplang_language->native_name ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description"><?php esc_html_e( 'Which language this term belongs to.', 'taplang' ); ?></p>
	</div>
<?php endif; ?>
