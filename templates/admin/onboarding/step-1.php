<?php
defined( 'ABSPATH' ) || exit;

use TapLang\Core\Language;

$taplang_predefined = Language::get_predefined();
$taplang_saved      = get_option( 'taplang_onboarding_default_lang', get_locale() );
$taplang_saved_code = substr( $taplang_saved, 0, 2 );
?>
<form method="post" action="" class="taplang-wizard__form">
	<?php wp_nonce_field( 'taplang_onboarding', 'taplang_onboarding_nonce' ); ?>
	<input type="hidden" name="taplang_step_action" value="step1">

	<div class="taplang-wizard__step-content">
		<h2><?php esc_html_e( 'Step 1: Choose the default language', 'taplang' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'This is the language you create content in. It will be the source language for all translations.', 'taplang' ); ?>
		</p>

		<div class="taplang-field">
			<label for="default_language"><strong><?php esc_html_e( 'Default site language:', 'taplang' ); ?></strong></label>
			<select name="default_language" id="default_language" class="taplang-select" required>
				<option value=""><?php esc_html_e( '— choose a language —', 'taplang' ); ?></option>
				<?php foreach ( $taplang_predefined as $taplang_code => $taplang_lang ) : ?>
					<option value="<?php echo esc_attr( $taplang_code ); ?>" <?php selected( $taplang_code, $taplang_saved_code ); ?>>
						<?php echo esc_html( $taplang_lang['native_name'] . ' (' . $taplang_lang['name'] . ')' ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>
	</div>

	<div class="taplang-wizard__actions">
		<button type="submit" class="button button-primary button-large">
			<?php esc_html_e( 'Next →', 'taplang' ); ?>
		</button>
	</div>
</form>
