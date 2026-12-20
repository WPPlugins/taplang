<?php defined( 'ABSPATH' ) || exit; ?>
<div class="taplang-wizard">
	<div class="taplang-wizard__header">
		<div class="taplang-wizard__logo">
			<span class="taplang-logo-text">Tap<strong>Lang</strong></span>
		</div>
		<h1><?php esc_html_e( 'Plugin setup', 'taplang' ); ?></h1>
	</div>

	<div class="taplang-wizard__progress">
		<?php
		$taplang_steps = [
			1 => __( 'Default language', 'taplang' ),
			2 => __( 'Target languages', 'taplang' ),
			3 => __( 'Translation API', 'taplang' ),
		];
		foreach ( $taplang_steps as $taplang_num => $taplang_label ) :
			$taplang_class = 'taplang-step';
			if ( $taplang_num < $step ) {
				$taplang_class .= ' is-completed';
			} elseif ( $taplang_num === $step ) {
				$taplang_class .= ' is-active';
			}
			?>
			<div class="<?php echo esc_attr( $taplang_class ); ?>">
				<span class="taplang-step__number"><?php echo $taplang_num < $step ? '✓' : esc_html( $taplang_num ); ?></span>
				<span class="taplang-step__label"><?php echo esc_html( $taplang_label ); ?></span>
			</div>
			<?php if ( $taplang_num < 3 ) : ?>
				<div class="taplang-step__connector <?php echo $taplang_num < $step ? 'is-completed' : ''; ?>"></div>
			<?php endif; ?>
		<?php endforeach; ?>
	</div>

	<div class="taplang-wizard__body">
		<?php
		$taplang_step_template = TAPLANG_DIR . "templates/admin/onboarding/step-{$step}.php";
		if ( file_exists( $taplang_step_template ) ) {
			require $taplang_step_template;
		}
		?>
	</div>
</div>
