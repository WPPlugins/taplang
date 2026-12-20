<?php
defined( 'ABSPATH' ) || exit;

/** @var array<string,\TapLang\Core\Language> $languages  aktywne języki poza domyślnym */
/** @var array<string,\WP_Post_Type>            $post_types włączone typy treści */
/** @var bool                                   $needs_setup kreator nieukończony, brak języka docelowego */
/** @var string                                 $view */
/** @var string                                 $lang */
/** @var string                                 $ptype */
/** @var bool                                   $onboarding_complete */
/** @var array<string,mixed>                    $status     TranslationStatusMatrix::build() */
/** @var array<string,mixed>                    $list       TranslationStatusMatrix::items() */
/** @var array<int,array<string,mixed>>         $items      wiersze bieżącej strony z TranslationStatusService::decorate() */
/** @var array<string,array<string,mixed>>      $permalink_bases  bazy adresów do tłumaczenia */
/** @var array<string,array<string,string>>     $permalink_values ich tłumaczenia */

$taplang_state_labels = \TapLang\Admin\OverviewPage::state_labels();
$taplang_view_labels  = \TapLang\Admin\OverviewPage::view_labels();
$taplang_totals       = $status['totals'];
$taplang_settings_url = admin_url( 'admin.php?page=taplang-settings' );
$taplang_tiles        = [
	\TapLang\Core\TranslationStatusMatrix::VIEW_TRANSLATE => $taplang_totals[ \TapLang\Core\TranslationStatusMatrix::MISSING ] + $taplang_totals[ \TapLang\Core\TranslationStatusMatrix::UNTRANSLATED ],
	\TapLang\Core\TranslationStatusMatrix::OUTDATED       => $taplang_totals[ \TapLang\Core\TranslationStatusMatrix::OUTDATED ],
	\TapLang\Core\TranslationStatusMatrix::UNPUBLISHED    => $taplang_totals[ \TapLang\Core\TranslationStatusMatrix::UNPUBLISHED ],
];
$taplang_datetime_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
?>
<div class="wrap taplang-overview">
	<h1><?php esc_html_e( 'TapLang – Translation overview', 'taplang' ); ?></h1>

	<?php if ( $onboarding_complete ) : ?>
		<div class="notice notice-success is-dismissible">
			<p>
				<?php esc_html_e( 'Setup complete. Below you can see what is left to translate.', 'taplang' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=taplang-bulk' ) ); ?>"><?php esc_html_e( 'Bulk Translate', 'taplang' ); ?></a>
				&middot;
				<a href="<?php echo esc_url( $taplang_settings_url ); ?>"><?php esc_html_e( 'Settings', 'taplang' ); ?></a>
			</p>
		</div>
	<?php endif; ?>

	<?php if ( empty( $languages ) ) : ?>
		<div class="notice notice-info inline">
			<p>
				<?php esc_html_e( 'Add at least one language other than the default one to see the translation status.', 'taplang' ); ?>
				<?php if ( $needs_setup ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=taplang-onboarding' ) ); ?>"><?php esc_html_e( 'Run the setup wizard →', 'taplang' ); ?></a>
				<?php else : ?>
					<a href="<?php echo esc_url( $taplang_settings_url ); ?>"><?php esc_html_e( 'Configure languages →', 'taplang' ); ?></a>
				<?php endif; ?>
			</p>
		</div>
	<?php elseif ( empty( $post_types ) ) : ?>
		<div class="notice notice-info inline">
			<p>
				<?php esc_html_e( 'No content types are enabled for translation.', 'taplang' ); ?>
				<a href="<?php echo esc_url( $taplang_settings_url ); ?>"><?php esc_html_e( 'Settings', 'taplang' ); ?></a>
			</p>
		</div>
	<?php else : ?>

		<div class="taplang-overview__tiles">
			<a class="taplang-overview__tile taplang-overview__tile--done" href="<?php echo esc_url( \TapLang\Admin\OverviewPage::url( [ 'view' => \TapLang\Core\TranslationStatusMatrix::DONE ] ) ); ?>">
				<span class="taplang-overview__tile-label"><?php esc_html_e( 'Fully translated', 'taplang' ); ?></span>
				<span class="taplang-overview__tile-value">
					<?php echo esc_html( (string) $status['sources_complete'] ); ?><small> / <?php echo esc_html( (string) $status['sources_total'] ); ?></small>
				</span>
				<span class="taplang-overview__tile-note">
					<?php echo esc_html( \TapLang\Core\TranslationStatusMatrix::percent( $status['sources_complete'], $status['sources_total'] ) . '%' ); ?>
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
		<p class="description">
			<?php esc_html_e( '“Fully translated” counts content available in every language; the other numbers count individual translations (one per content item and language).', 'taplang' ); ?>
		</p>

		<h2><?php esc_html_e( 'Languages', 'taplang' ); ?></h2>
		<div class="taplang-overview__scroll">
			<table class="widefat striped taplang-overview__languages">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Language', 'taplang' ); ?></th>
						<th scope="col" class="taplang-overview__col-progress"><?php esc_html_e( 'Progress', 'taplang' ); ?></th>
						<?php foreach ( [ \TapLang\Core\TranslationStatusMatrix::VIEW_TRANSLATE, \TapLang\Core\TranslationStatusMatrix::OUTDATED, \TapLang\Core\TranslationStatusMatrix::UNPUBLISHED, \TapLang\Core\TranslationStatusMatrix::DONE ] as $taplang_col_view ) : ?>
							<th scope="col" class="taplang-overview__col-num"><?php echo esc_html( $taplang_view_labels[ $taplang_col_view ] ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php
					foreach ( $languages as $taplang_code => $taplang_language ) :
						$taplang_counts  = $status['per_language'][ $taplang_code ];
						$taplang_total   = $status['sources_total'];
						$taplang_columns = [
							\TapLang\Core\TranslationStatusMatrix::VIEW_TRANSLATE => $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::MISSING ] + $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::UNTRANSLATED ],
							\TapLang\Core\TranslationStatusMatrix::OUTDATED       => $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::OUTDATED ],
							\TapLang\Core\TranslationStatusMatrix::UNPUBLISHED    => $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::UNPUBLISHED ],
							\TapLang\Core\TranslationStatusMatrix::DONE           => $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::DONE ],
						];
						?>
						<tr>
							<td>
								<?php echo wp_kses( \TapLang\Core\Language::get_flag_img( (string) $taplang_code ), \TapLang\Helpers\SecurityHelper::flag_allowed_html() ); ?>
								<strong><?php echo esc_html( $taplang_language->native_name ); ?></strong>
								<code><?php echo esc_html( strtoupper( (string) $taplang_code ) ); ?></code>
								<?php if ( ! $taplang_language->is_public ) : ?>
									<span class="taplang-overview__muted"><?php esc_html_e( 'hidden', 'taplang' ); ?></span>
								<?php endif; ?>
							</td>
							<td><?php require TAPLANG_DIR . 'templates/admin/overview/language-progress.php'; ?></td>
							<?php foreach ( $taplang_columns as $taplang_col_view => $taplang_col_count ) : ?>
								<td class="taplang-overview__col-num">
									<?php if ( $taplang_col_count > 0 ) : ?>
										<a href="<?php echo esc_url( \TapLang\Admin\OverviewPage::url( [ 'view' => $taplang_col_view, 'lang' => $taplang_code ] ) ); ?>"><?php echo esc_html( (string) $taplang_col_count ); ?></a>
									<?php else : ?>
										<span class="taplang-overview__muted">0</span>
									<?php endif; ?>
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php require TAPLANG_DIR . 'templates/admin/overview/permalink-bases.php'; ?>

		<h2 id="taplang-overview-list"><?php esc_html_e( 'Translations', 'taplang' ); ?></h2>

		<ul class="subsubsub">
			<?php
			$taplang_view_links = [];
			foreach ( \TapLang\Core\TranslationStatusMatrix::VIEWS as $taplang_list_view ) {
				$taplang_view_links[] = sprintf(
					'<li><a href="%s"%s>%s <span class="count">(%d)</span></a>',
					esc_url( \TapLang\Admin\OverviewPage::url( [ 'view' => $taplang_list_view, 'lang' => $lang, 'ptype' => $ptype ] ) ),
					$taplang_list_view === $view ? ' class="current" aria-current="page"' : '',
					esc_html( $taplang_view_labels[ $taplang_list_view ] ),
					(int) $list['view_counts'][ $taplang_list_view ]
				);
			}
			echo wp_kses_post( implode( ' |</li>', $taplang_view_links ) . '</li>' );
			?>
		</ul>

		<form method="get" class="taplang-overview__filters">
			<input type="hidden" name="page" value="<?php echo esc_attr( \TapLang\Admin\OverviewPage::SLUG ); ?>">
			<input type="hidden" name="view" value="<?php echo esc_attr( $view ); ?>">
			<select name="lang">
				<option value=""><?php esc_html_e( 'All languages', 'taplang' ); ?></option>
				<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
					<option value="<?php echo esc_attr( (string) $taplang_code ); ?>" <?php selected( $lang, (string) $taplang_code ); ?>>
						<?php echo esc_html( $taplang_language->native_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<select name="ptype">
				<option value=""><?php esc_html_e( 'All content types', 'taplang' ); ?></option>
				<?php foreach ( $post_types as $taplang_type_slug => $taplang_type_object ) : ?>
					<option value="<?php echo esc_attr( (string) $taplang_type_slug ); ?>" <?php selected( $ptype, (string) $taplang_type_slug ); ?>>
						<?php echo esc_html( $taplang_type_object->labels->name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<button type="submit" class="button"><?php esc_html_e( 'Filter', 'taplang' ); ?></button>
		</form>

		<div class="taplang-overview__scroll">
			<table class="widefat striped taplang-overview__items">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Content', 'taplang' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Language', 'taplang' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'taplang' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Details', 'taplang' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last change', 'taplang' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Actions', 'taplang' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr>
							<td colspan="6">
								<?php
								if ( 0 === $status['sources_total'] ) {
									esc_html_e( 'There is no published content of the enabled types yet.', 'taplang' );
								} elseif ( \TapLang\Core\TranslationStatusMatrix::VIEW_TODO === $view ) {
									esc_html_e( 'Everything is translated, published and up to date.', 'taplang' );
								} else {
									esc_html_e( 'Nothing in this view.', 'taplang' );
								}
								?>
							</td>
						</tr>
					<?php endif; ?>

					<?php
					foreach ( $items as $taplang_item ) :
						$taplang_state = $taplang_item['state'];

						$taplang_detail = '';
						if ( \TapLang\Core\TranslationStatusMatrix::UNTRANSLATED === $taplang_state ) {
							$taplang_detail = __( 'Copy of the original, not translated yet', 'taplang' );
						} elseif ( \TapLang\Core\TranslationStatusMatrix::OUTDATED === $taplang_state && null !== $taplang_item['changed_count'] ) {
							$taplang_detail = 0 === $taplang_item['changed_count']
								? __( 'No differences any more', 'taplang' )
								: sprintf(
									/* translators: %d: number of fields changed in the original */
									_n( '%d field changed', '%d fields changed', $taplang_item['changed_count'], 'taplang' ),
									$taplang_item['changed_count']
								);
						} elseif ( in_array( $taplang_state, [ \TapLang\Core\TranslationStatusMatrix::UNPUBLISHED, \TapLang\Core\TranslationStatusMatrix::DONE ], true ) ) {
							$taplang_detail = $taplang_item['status_label'];
						}

						$taplang_date_title = in_array( $taplang_state, [ \TapLang\Core\TranslationStatusMatrix::MISSING, \TapLang\Core\TranslationStatusMatrix::OUTDATED ], true )
							/* translators: %s: date and time */
							? __( 'Original modified: %s', 'taplang' )
							/* translators: %s: date and time */
							: __( 'Translation modified: %s', 'taplang' );
						?>
						<tr>
							<td>
								<?php if ( '' !== $taplang_item['source_edit_url'] ) : ?>
									<a href="<?php echo esc_url( $taplang_item['source_edit_url'] ); ?>"><strong><?php echo esc_html( $taplang_item['title'] ); ?></strong></a>
								<?php else : ?>
									<strong><?php echo esc_html( $taplang_item['title'] ); ?></strong>
								<?php endif; ?>
								<div class="taplang-overview__muted"><?php echo esc_html( $taplang_item['type_label'] ); ?></div>
							</td>
							<td>
								<?php echo wp_kses( $taplang_item['flag_img'], \TapLang\Helpers\SecurityHelper::flag_allowed_html() ); ?>
								<?php echo esc_html( $taplang_item['language_name'] ); ?>
							</td>
							<td>
								<span class="taplang-state-pill taplang-state-pill--<?php echo esc_attr( $taplang_state ); ?>">
									<?php echo esc_html( $taplang_state_labels[ $taplang_state ] ); ?>
								</span>
							</td>
							<td><?php echo esc_html( $taplang_detail ); ?></td>
							<td>
								<?php if ( $taplang_item['ts'] > 0 ) : ?>
									<span title="<?php echo esc_attr( sprintf( $taplang_date_title, wp_date( $taplang_datetime_format, $taplang_item['ts'] ) ) ); ?>">
										<?php
										/* translators: %s: human-readable time difference, e.g. "3 days" */
										echo esc_html( sprintf( __( '%s ago', 'taplang' ), human_time_diff( $taplang_item['ts'] ) ) );
										?>
									</span>
								<?php else : ?>
									<span class="taplang-overview__muted">—</span>
								<?php endif; ?>
							</td>
							<td>
								<?php if ( \TapLang\Core\TranslationStatusMatrix::MISSING === $taplang_state ) : ?>
									<button type="button"
										class="button button-small taplang-create-btn"
										data-kind="post"
										data-object-id="<?php echo esc_attr( (string) $taplang_item['source_id'] ); ?>"
										data-target-lang="<?php echo esc_attr( $taplang_item['lang'] ); ?>"
										data-lang-name="<?php echo esc_attr( $taplang_item['language_name'] ); ?>"
										title="<?php echo esc_attr( sprintf( /* translators: %s: language name */ __( 'Create translation: %s', 'taplang' ), $taplang_item['language_name'] ) ); ?>">
										+ <?php esc_html_e( 'Create', 'taplang' ); ?>
									</button>
								<?php elseif ( '' !== $taplang_item['translation_edit_url'] ) : ?>
									<a class="button button-small" href="<?php echo esc_url( $taplang_item['translation_edit_url'] ); ?>">
										<?php esc_html_e( 'Edit translation', 'taplang' ); ?>
									</a>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>

		<?php if ( $list['pages'] > 1 ) : ?>
			<div class="tablenav"><div class="tablenav-pages">
				<?php
				echo wp_kses_post(
					(string) paginate_links(
						[
							'base'      => add_query_arg( 'paged', '%#%' ),
							'format'    => '',
							'total'     => $list['pages'],
							'current'   => $list['page'],
							'prev_text' => '&laquo;',
							'next_text' => '&raquo;',
						]
					)
				);
				?>
			</div></div>
		<?php endif; ?>

	<?php endif; ?>
</div>
