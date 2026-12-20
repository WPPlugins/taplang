<?php
defined( 'ABSPATH' ) || exit;

use TapLang\Core\Language;

$taplang_predefined   = Language::get_predefined();
$taplang_default_code = (string) get_option( 'taplang_onboarding_default_lang', 'en' );
$taplang_saved_targets = (array) json_decode( (string) get_option( 'taplang_onboarding_target_langs', '[]' ), true );
?>
<form method="post" action="" class="taplang-wizard__form">
	<?php wp_nonce_field( 'taplang_onboarding', 'taplang_onboarding_nonce' ); ?>
	<input type="hidden" name="taplang_step_action" value="step2">

	<div class="taplang-wizard__step-content">
		<h2><?php esc_html_e( 'Step 2: Add target languages', 'taplang' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Select the languages you want to translate your site content into. You can add more languages later in the settings.', 'taplang' ); ?>
		</p>

		<div class="taplang-languages-grid">
			<?php foreach ( $taplang_predefined as $taplang_code => $taplang_lang ) :
				if ( $taplang_code === $taplang_default_code ) continue;
				$taplang_checked = in_array( $taplang_code, $taplang_saved_targets, true );
				?>
				<label class="taplang-lang-card <?php echo $taplang_checked ? 'is-checked' : ''; ?>">
					<input
						type="checkbox"
						name="target_languages[]"
						value="<?php echo esc_attr( $taplang_code ); ?>"
						<?php checked( $taplang_checked ); ?>
					>
					<span class="taplang-lang-card__flag"><?php echo wp_kses( Language::get_flag_img( $taplang_code, 'width:24px;height:18px;margin-right:0;' ), \TapLang\Helpers\SecurityHelper::flag_allowed_html() ); ?></span>
					<span class="taplang-lang-card__code"><?php echo esc_html( strtoupper( $taplang_code ) ); ?></span>
					<span class="taplang-lang-card__name"><?php echo esc_html( $taplang_lang['native_name'] ); ?></span>
					<span class="taplang-lang-card__subname"><?php echo esc_html( $taplang_lang['name'] ); ?></span>
				</label>
			<?php endforeach; ?>
		</div>
	</div>

	<div class="taplang-wizard__actions">
		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=taplang-onboarding&back=1' ), 'taplang_onboarding_back' ) ); ?>" class="button button-secondary">
			← <?php esc_html_e( 'Back', 'taplang' ); ?>
		</a>
		<button type="submit" class="button button-primary button-large">
			<?php esc_html_e( 'Next →', 'taplang' ); ?>
		</button>
	</div>
</form>
