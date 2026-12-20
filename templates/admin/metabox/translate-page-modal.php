<?php
/**
 * Confirmation modal for "Translate this page" in the classic metabox.
 * The field list and counter are filled in by JS (assets/js/post-list.js)
 * after fetching GET /taplang/v1/translatable-fields/{source_post_id} —
 * the same endpoint used by "Changes in original" and the Gutenberg panel.
 */

defined( 'ABSPATH' ) || exit;

/** @var \WP_Post $post */
?>
<div class="taplang-modal taplang-translate-page-modal" role="dialog" aria-modal="true"
	aria-label="<?php esc_attr_e( 'Translate the whole page', 'taplang' ); ?>" hidden>
	<div class="taplang-modal__backdrop" data-taplang-close></div>
	<div class="taplang-modal__dialog">
		<div class="taplang-modal__header">
			<h2><?php esc_html_e( 'Translate the whole page', 'taplang' ); ?></h2>
			<button type="button" class="button-link taplang-modal__close" data-taplang-close
				aria-label="<?php esc_attr_e( 'Close', 'taplang' ); ?>">
				<span class="dashicons dashicons-no-alt"></span>
			</button>
		</div>

		<div class="taplang-modal__body">
			<p class="taplang-translate-page__count"></p>
			<p class="taplang-translate-page__warning" style="color:#d63638;">
				<?php esc_html_e( 'The existing content of this translation will be overwritten by machine translation.', 'taplang' ); ?>
			</p>

			<ul class="taplang-translate-page__list taplang-changes__list"></ul>

			<div class="taplang-progress" hidden>
				<progress class="taplang-progress__bar" value="0" max="1"></progress>
				<p class="taplang-progress__text"></p>
				<p class="taplang-progress__result" hidden></p>
			</div>
		</div>

		<div class="taplang-modal__footer">
			<button type="button" class="button button-primary taplang-translate-page-confirm">
				<?php esc_html_e( 'Translate this page', 'taplang' ); ?>
			</button>
			<button type="button" class="button taplang-translate-page-retry" hidden>
				<?php esc_html_e( 'Retry remaining', 'taplang' ); ?>
			</button>
			<button type="button" class="button button-link" data-taplang-close>
				<?php esc_html_e( 'Cancel', 'taplang' ); ?>
			</button>
		</div>
	</div>
</div>
