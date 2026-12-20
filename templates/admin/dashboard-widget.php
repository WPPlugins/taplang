<?php
defined( 'ABSPATH' ) || exit;

/** @var array<string,\TapLang\Core\Language> $languages  aktywne języki poza domyślnym */
/** @var array<string,\WP_Post_Type>            $post_types włączone typy treści */
/** @var bool                                   $needs_setup kreator nieukończony, brak języka docelowego */
/** @var array<string,mixed>                    $status     TranslationStatusMatrix::build() */
/** @var array<int,array<string,mixed>>         $recent     ostatnio zmienione oryginały (udekorowane) */

$taplang_view_labels  = \TapLang\Admin\OverviewPage::view_labels();
$taplang_settings_url = admin_url( 'admin.php?page=taplang-settings' );
$taplang_totals       = $status['totals'];
$taplang_tiles        = [
	\TapLang\Core\TranslationStatusMatrix::VIEW_TRANSLATE => $taplang_totals[ \TapLang\Core\TranslationStatusMatrix::MISSING ] + $taplang_totals[ \TapLang\Core\TranslationStatusMatrix::UNTRANSLATED ],
	\TapLang\Core\TranslationStatusMatrix::OUTDATED       => $taplang_totals[ \TapLang\Core\TranslationStatusMatrix::OUTDATED ],
	\TapLang\Core\TranslationStatusMatrix::UNPUBLISHED    => $taplang_totals[ \TapLang\Core\TranslationStatusMatrix::UNPUBLISHED ],
];
?>
<div class="taplang-dashboard-widget">
	<?php if ( empty( $languages ) ) : ?>
		<p>
			<?php esc_html_e( 'Add at least one language other than the default one to see the translation status.', 'taplang' ); ?>
			<?php if ( $needs_setup ) : ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=taplang-onboarding' ) ); ?>"><?php esc_html_e( 'Run the setup wizard →', 'taplang' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( $taplang_settings_url ); ?>"><?php esc_html_e( 'Configure languages →', 'taplang' ); ?></a>
			<?php endif; ?>
		</p>
	<?php elseif ( empty( $post_types ) ) : ?>
		<p>
			<?php esc_html_e( 'No content types are enabled for translation.', 'taplang' ); ?>
			<a href="<?php echo esc_url( $taplang_settings_url ); ?>"><?php esc_html_e( 'Settings', 'taplang' ); ?></a>
		</p>
	<?php else : ?>
		<div class="taplang-overview__tiles">
			<a class="taplang-overview__tile taplang-overview__tile--done" href="<?php echo esc_url( \TapLang\Admin\OverviewPage::url( [ 'view' => \TapLang\Core\TranslationStatusMatrix::DONE ] ) ); ?>">
				<span class="taplang-overview__tile-label"><?php esc_html_e( 'Fully translated', 'taplang' ); ?></span>
				<span class="taplang-overview__tile-value">
					<?php echo esc_html( (string) $status['sources_complete'] ); ?><small> / <?php echo esc_html( (string) $status['sources_total'] ); ?></small>
				</span>
			</a>
			<?php foreach ( $taplang_tiles as $taplang_tile_view => $taplang_tile_count ) : ?>
				<a class="taplang-overview__tile taplang-overview__tile--<?php echo esc_attr( $taplang_tile_view ); ?><?php echo $taplang_tile_count > 0 ? '' : ' taplang-overview__tile--zero'; ?>"
					href="<?php echo esc_url( \TapLang\Admin\OverviewPage::url( [ 'view' => $taplang_tile_view ] ) ); ?>">
					<span class="taplang-overview__tile-label"><?php echo esc_html( $taplang_view_labels[ $taplang_tile_view ] ); ?></span>
					<span class="taplang-overview__tile-value"><?php echo esc_html( (string) $taplang_tile_count ); ?></span>
				</a>
			<?php endforeach; ?>
		</div>

		<ul class="taplang-dashboard-widget__langs">
			<?php
			foreach ( $languages as $taplang_code => $taplang_language ) :
				$taplang_counts = $status['per_language'][ $taplang_code ];
				$taplang_total  = $status['sources_total'];
				?>
				<li class="taplang-dashboard-widget__lang">
					<a href="<?php echo esc_url( \TapLang\Admin\OverviewPage::url( [ 'lang' => $taplang_code ] ) ); ?>">
						<?php echo wp_kses( \TapLang\Core\Language::get_flag_img( (string) $taplang_code ), \TapLang\Helpers\SecurityHelper::flag_allowed_html() ); ?>
						<?php echo esc_html( $taplang_language->native_name ); ?>
					</a>
					<?php require TAPLANG_DIR . 'templates/admin/overview/language-progress.php'; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<h3><?php esc_html_e( 'Recently changed originals', 'taplang' ); ?></h3>
		<?php if ( empty( $recent ) ) : ?>
			<p class="taplang-overview__muted"><?php esc_html_e( 'No translation is waiting for an update.', 'taplang' ); ?></p>
		<?php else : ?>
			<ul class="taplang-dashboard-widget__recent">
				<?php
				foreach ( $recent as $taplang_item ) :
					$taplang_detail = [];
					if ( null !== $taplang_item['changed_count'] ) {
						$taplang_detail[] = 0 === $taplang_item['changed_count']
							? __( 'No differences any more', 'taplang' )
							: sprintf(
								/* translators: %d: number of fields changed in the original */
								_n( '%d field changed', '%d fields changed', $taplang_item['changed_count'], 'taplang' ),
								$taplang_item['changed_count']
							);
					}
					if ( $taplang_item['ts'] > 0 ) {
						/* translators: %s: human-readable time difference, e.g. "3 days" */
						$taplang_detail[] = sprintf( __( '%s ago', 'taplang' ), human_time_diff( $taplang_item['ts'] ) );
					}
					?>
					<li>
						<span class="taplang-dashboard-widget__recent-title">
							<?php echo wp_kses( $taplang_item['flag_img'], \TapLang\Helpers\SecurityHelper::flag_allowed_html() ); ?>
							<?php if ( '' !== $taplang_item['translation_edit_url'] ) : ?>
								<a href="<?php echo esc_url( $taplang_item['translation_edit_url'] ); ?>"><?php echo esc_html( $taplang_item['title'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $taplang_item['title'] ); ?>
							<?php endif; ?>
						</span>
						<span class="taplang-overview__muted"><?php echo esc_html( implode( ' · ', $taplang_detail ) ); ?></span>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>

		<p class="taplang-dashboard-widget__footer">
			<a href="<?php echo esc_url( \TapLang\Admin\OverviewPage::url() ); ?>"><?php esc_html_e( 'See full overview →', 'taplang' ); ?></a>
		</p>
	<?php endif; ?>
</div>
