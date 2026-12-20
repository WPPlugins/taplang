<?php defined( 'ABSPATH' ) || exit; ?>
<form method="post" action="" class="taplang-wizard__form">
	<?php wp_nonce_field( 'taplang_onboarding', 'taplang_onboarding_nonce' ); ?>
	<input type="hidden" name="taplang_step_action" value="step3">

	<div class="taplang-wizard__step-content">
		<h2><?php esc_html_e( 'Step 3: Set up the translation API', 'taplang' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'TapLang uses the free MyMemory API for automatic translation. Provide your email address to get a higher limit (1000 instead of 100 requests per day).', 'taplang' ); ?>
		</p>

		<div class="taplang-notice taplang-notice--info">
			<p>
				<strong><?php esc_html_e( 'Free limit:', 'taplang' ); ?></strong>
				<?php esc_html_e( 'Without email: 100 translations/day • With email: 1000 translations/day', 'taplang' ); ?>
			</p>
		</div>

		<div class="taplang-field">
			<label for="mymemory_email">
				<strong><?php esc_html_e( 'Email address (optional):', 'taplang' ); ?></strong>
			</label>
			<input
				type="email"
				id="mymemory_email"
				name="mymemory_email"
				class="regular-text"
				placeholder="you@email.com"
				value="<?php echo esc_attr( get_option( 'taplang_mymemory_email', get_option( 'admin_email', '' ) ) ); ?>"
			>
			<p class="description">
				<?php
				printf(
					/* translators: %s: link to MyMemory */
					esc_html__( 'Your email is sent to %s solely to identify the API user. It never reaches TapLang servers.', 'taplang' ),
					'<a href="https://mymemory.translated.net/" target="_blank" rel="noopener">MyMemory</a>'
				);
				?>
			</p>
		</div>
	</div>

	<div class="taplang-wizard__actions">
		<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=taplang-onboarding&back=1' ), 'taplang_onboarding_back' ) ); ?>" class="button button-secondary">
			← <?php esc_html_e( 'Back', 'taplang' ); ?>
		</a>
		<button type="submit" class="button button-primary button-large">
			<?php esc_html_e( 'Finish setup ✓', 'taplang' ); ?>
		</button>
	</div>
</form>
