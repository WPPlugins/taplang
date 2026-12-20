<?php
/**
 * Modal „Utwórz tłumaczenie” — wspólny dla wszystkich przycisków `.taplang-create-btn`
 * (kolumna „Tłumaczenia”, metaboks wpisu, ekran termu, Przegląd, menu).
 * Obsługa: assets/js/create-translation.js.
 */

defined( 'ABSPATH' ) || exit;

/** @var bool $taplang_can_translate provider tłumaczenia maszynowego jest ustawiony */
?>
<div class="taplang-modal taplang-create-modal" role="dialog" aria-modal="true"
	aria-labelledby="taplang-create-modal-title" hidden>
	<div class="taplang-modal__backdrop" data-taplang-close></div>
	<div class="taplang-modal__dialog">
		<div class="taplang-modal__header">
			<h2 id="taplang-create-modal-title"></h2>
			<button type="button" class="button-link taplang-modal__close" data-taplang-close
				aria-label="<?php esc_attr_e( 'Close', 'taplang' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>

		<div class="taplang-modal__body">
			<p class="taplang-create-modal__intro">
				<?php esc_html_e( 'The translation is created as a copy of the original. Choose whether to machine-translate it right away.', 'taplang' ); ?>
			</p>
			<p class="description taplang-create-modal__no-provider"<?php echo $taplang_can_translate ? ' hidden' : ''; ?>>
				<?php
				printf(
					/* translators: %s: link to the settings page */
					esc_html__( 'Machine translation is off — choose a translation provider in %s.', 'taplang' ),
					'<a href="' . esc_url( admin_url( 'admin.php?page=' . \TapLang\Admin\SettingsPage::SLUG ) ) . '">' . esc_html__( 'Settings', 'taplang' ) . '</a>'
				);
				?>
			</p>

			<div class="taplang-progress" hidden>
				<progress class="taplang-progress__bar" value="0" max="1"></progress>
				<p class="taplang-progress__text"></p>
				<p class="taplang-progress__result" hidden></p>
			</div>
		</div>

		<div class="taplang-modal__footer">
			<button type="button" class="button button-primary taplang-create-modal__translate">
				<span class="dashicons dashicons-translation" aria-hidden="true"></span>
				<?php esc_html_e( 'Create and translate', 'taplang' ); ?>
			</button>
			<button type="button" class="button taplang-create-modal__copy">
				<?php esc_html_e( 'Create a copy to translate manually', 'taplang' ); ?>
			</button>
			<button type="button" class="button taplang-create-modal__retry" hidden>
				<?php esc_html_e( 'Retry remaining', 'taplang' ); ?>
			</button>
			<button type="button" class="button button-link" data-taplang-close>
				<?php esc_html_e( 'Cancel', 'taplang' ); ?>
			</button>
		</div>
	</div>
</div>
