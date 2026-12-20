<?php
/**
 * Modal „Zmiany w oryginale”: lista zmienionych pól z diffem, wybór pól do
 * ponownego tłumaczenia i pasek postępu. Wspólny dla metaboksu tłumaczenia
 * (changes-panel.php) i panelu TapLang w edytorze Elementora.
 */

defined( 'ABSPATH' ) || exit;

/** @var array<int,array{key:string,label:string,diff_html:string}> $rows */

$taplang_count = count( $rows );
?>
		<div class="taplang-modal" role="dialog" aria-modal="true"
			aria-label="<?php esc_attr_e( 'Changes in original', 'taplang' ); ?>" hidden>
			<div class="taplang-modal__backdrop" data-taplang-close></div>
			<div class="taplang-modal__dialog">
				<div class="taplang-modal__header">
					<h2><?php esc_html_e( 'Changes in original', 'taplang' ); ?></h2>
					<button type="button" class="button-link taplang-modal__close" data-taplang-close
						aria-label="<?php esc_attr_e( 'Close', 'taplang' ); ?>">
						<span class="dashicons dashicons-no-alt"></span>
					</button>
				</div>

				<div class="taplang-modal__body">
					<p>
						<?php
						printf(
							/* translators: %d: number of changed fields */
							esc_html( _n( 'The original has changed in %d field since this translation was last updated. Select the fields you want to re-translate:', 'The original has changed in %d fields since this translation was last updated. Select the fields you want to re-translate:', $taplang_count, 'taplang' ) ),
							esc_html( (string) $taplang_count )
						);
						?>
					</p>

					<ul class="taplang-changes__list">
						<?php foreach ( $rows as $taplang_row ) : ?>
							<li class="taplang-changes__item" data-field-key="<?php echo esc_attr( $taplang_row['key'] ); ?>">
								<label class="taplang-changes__label">
									<input type="checkbox" class="taplang-changes__checkbox" checked>
									<strong><?php echo esc_html( $taplang_row['label'] ); ?></strong>
									<span class="taplang-changes__status" aria-hidden="true"></span>
								</label>
								<div class="taplang-changes__diff">
									<?php echo wp_kses_post( $taplang_row['diff_html'] ); ?>
								</div>
							</li>
						<?php endforeach; ?>
					</ul>

					<div class="taplang-progress" hidden>
						<progress class="taplang-progress__bar" value="0" max="<?php echo esc_attr( (string) $taplang_count ); ?>"></progress>
						<p class="taplang-progress__text"></p>
						<p class="taplang-progress__result" hidden></p>
					</div>
				</div>

				<div class="taplang-modal__footer">
					<button type="button" class="button button-primary taplang-changes-translate-selected">
						<?php esc_html_e( 'Translate selected', 'taplang' ); ?>
					</button>
					<button type="button" class="button taplang-changes-mark-synced">
						<?php esc_html_e( 'Leave as is', 'taplang' ); ?>
					</button>
					<button type="button" class="button taplang-changes-retry" hidden>
						<?php esc_html_e( 'Retry remaining', 'taplang' ); ?>
					</button>
					<button type="button" class="button button-link" data-taplang-close>
						<?php esc_html_e( 'Close', 'taplang' ); ?>
					</button>
				</div>
			</div>
		</div>
