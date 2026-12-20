<?php
defined( 'ABSPATH' ) || exit;

/** @var \TapLang\Core\Language[]        $languages */
/** @var string                           $default */
/** @var string                           $target */
/** @var string                           $group */
/** @var string                           $search */
/** @var bool                             $only_untranslated */
/** @var array<array<string,mixed>>       $items */
/** @var int                              $total */
/** @var int                              $total_pages */
/** @var int                              $page_number */
/** @var int                              $per_page */
/** @var string[]                         $groups */
/** @var array{total:int,translated:int}  $counts */
/** @var string[]                        $option_keys */
?>
<div class="wrap taplang-strings">
	<h1><?php esc_html_e( 'TapLang – String Translations', 'taplang' ); ?></h1>

	<p class="description" style="max-width:820px;">
		<?php esc_html_e( 'Texts hardcoded in the theme and plugins (buttons, labels, footer) are not stored in the database, so post translation does not cover them. Translate them here once, and TapLang will swap them on the front end for every language other than the default.', 'taplang' ); ?>
	</p>

	<?php
	// phpcs:disable WordPress.Security.NonceVerification.Recommended -- komunikaty po przekierowaniu
	if ( isset( $_GET['scanned'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			printf(
				/* translators: %d: number of strings found */
				esc_html__( 'Scan complete — %d strings found in the theme.', 'taplang' ),
				(int) $_GET['scanned']
			);
			?>
		</p></div>
	<?php endif; ?>

	<?php if ( isset( $_GET['saved'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			printf(
				/* translators: %d: number of translations saved */
				esc_html__( 'Translations saved: %d.', 'taplang' ),
				(int) $_GET['saved']
			);
			?>
		</p></div>
	<?php endif; ?>

	<?php if ( isset( $_GET['collected'] ) ) : ?>
		<div class="notice notice-success is-dismissible"><p>
			<?php
			printf(
				/* translators: %d: number of texts loaded from options */
				esc_html__( 'Loaded %d texts from theme and plugin options.', 'taplang' ),
				(int) $_GET['collected']
			);
			?>
		</p></div>
	<?php endif; ?>

	<?php if ( ! empty( $_GET['rejected'] ) ) : ?>
		<div class="notice notice-error is-dismissible"><p>
			<?php
			printf(
				/* translators: %d: number of rejected translations */
				esc_html__( 'Rejected %d translations — they lost a placeholder (e.g. %%s) present in the original.', 'taplang' ),
				(int) $_GET['rejected']
			);
			?>
		</p></div>
	<?php endif; ?>
	<?php // phpcs:enable ?>

	<?php if ( count( $languages ) < 2 || '' === $target ) : ?>
		<div class="notice notice-warning"><p>
			<?php esc_html_e( 'Add at least one language other than the default to translate strings.', 'taplang' ); ?>
		</p></div>
	</div>
	<?php return; ?>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
		<?php wp_nonce_field( 'taplang_scan_strings' ); ?>
		<input type="hidden" name="action" value="taplang_scan_strings">
		<input type="hidden" name="lang" value="<?php echo esc_attr( $target ); ?>">
		<p>
			<button type="submit" class="button">
				<?php esc_html_e( 'Scan theme', 'taplang' ); ?>
			</button>
			<span class="description">
				<?php esc_html_e( 'Searches the PHP files of the active theme (and parent theme) for texts to translate.', 'taplang' ); ?>
			</span>
		</p>
	</form>

	<div class="taplang-option-keys card" style="max-width:820px;padding:12px 16px;margin-bottom:16px;">
		<h2 style="margin-top:0;"><?php esc_html_e( 'Theme and plugin options', 'taplang' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Texts entered on custom settings pages (e.g. "Footer settings") live in the wp_options table, so the theme scan does not see them. Specify the option keys, and TapLang will pull their values into the list below and swap them on the front end. A key can end with an asterisk — options_* covers an entire ACF options page.', 'taplang' ); ?>
		</p>
		<p class="description">
			<?php esc_html_e( 'When automatic translation is enabled, the value of each option listed here is sent to the configured translation provider. Only add options that hold user-facing text, never ones containing API keys, passwords or other secrets.', 'taplang' ); ?>
		</p>

		<?php if ( ! empty( $option_keys ) ) : ?>
			<ul class="taplang-option-keys__list">
				<?php foreach ( $option_keys as $taplang_option_key ) : ?>
					<li>
						<code><?php echo esc_html( $taplang_option_key ); ?></code>
						<a href="<?php echo esc_url(
							wp_nonce_url(
								admin_url( 'admin-post.php?action=taplang_remove_option_key&key=' . rawurlencode( $taplang_option_key ) . '&lang=' . rawurlencode( $target ) ),
								'taplang_option_keys'
							)
						); ?>" class="taplang-option-keys__remove"><?php esc_html_e( 'remove', 'taplang' ); ?></a>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php else : ?>
			<p><em><?php esc_html_e( 'No option has been specified yet.', 'taplang' ); ?></em></p>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="taplang-option-keys__form">
			<?php wp_nonce_field( 'taplang_option_keys' ); ?>
			<input type="hidden" name="action" value="taplang_add_option_key">
			<input type="hidden" name="lang" value="<?php echo esc_attr( $target ); ?>">
			<input type="text" name="key" id="taplang-option-key" class="regular-text"
				list="taplang-option-suggestions" autocomplete="off"
				placeholder="<?php esc_attr_e( 'e.g. footer_settings or options_*', 'taplang' ); ?>">
			<datalist id="taplang-option-suggestions"></datalist>
			<button type="submit" class="button"><?php esc_html_e( 'Add option', 'taplang' ); ?></button>
			<span class="description"><?php esc_html_e( 'Start typing — we\'ll suggest keys already in the database.', 'taplang' ); ?></span>
		</form>

		<?php if ( ! empty( $option_keys ) ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:8px;">
				<?php wp_nonce_field( 'taplang_collect_options' ); ?>
				<input type="hidden" name="action" value="taplang_collect_options">
				<input type="hidden" name="lang" value="<?php echo esc_attr( $target ); ?>">
				<button type="submit" class="button button-primary">
					<?php esc_html_e( 'Load option values', 'taplang' ); ?>
				</button>
				<span class="description">
					<?php esc_html_e( 'Adds the current texts from these options to the list (the "options" group). Repeat after every settings change.', 'taplang' ); ?>
				</span>
			</form>
		<?php endif; ?>
	</div>

	<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="taplang-strings-filters">
		<input type="hidden" name="page" value="taplang-strings">

		<label for="taplang-strings-lang"><?php esc_html_e( 'Language:', 'taplang' ); ?></label>
		<select name="lang" id="taplang-strings-lang">
			<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
				<?php if ( $taplang_code === $default ) { continue; } ?>
				<option value="<?php echo esc_attr( $taplang_code ); ?>" <?php selected( $taplang_code, $target ); ?>>
					<?php echo esc_html( $taplang_language->native_name ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<label for="taplang-strings-group"><?php esc_html_e( 'Group:', 'taplang' ); ?></label>
		<select name="group" id="taplang-strings-group">
			<option value=""><?php esc_html_e( 'All', 'taplang' ); ?></option>
			<?php foreach ( $groups as $taplang_group_option ) : ?>
				<option value="<?php echo esc_attr( $taplang_group_option ); ?>" <?php selected( $taplang_group_option, $group ); ?>>
					<?php echo esc_html( '' !== $taplang_group_option ? $taplang_group_option : __( '(no domain)', 'taplang' ) ); ?>
				</option>
			<?php endforeach; ?>
		</select>

		<label>
			<input type="checkbox" name="untranslated" value="1" <?php checked( $only_untranslated ); ?>>
			<?php esc_html_e( 'Untranslated only', 'taplang' ); ?>
		</label>

		<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>"
			placeholder="<?php esc_attr_e( 'Search in texts…', 'taplang' ); ?>">

		<button type="submit" class="button"><?php esc_html_e( 'Filter', 'taplang' ); ?></button>

		<span class="description" style="margin-left:10px;">
			<?php
			printf(
				/* translators: 1: number of translated strings, 2: total number of strings */
				esc_html__( 'Translated: %1$d of %2$d', 'taplang' ),
				(int) $counts['translated'],
				(int) $counts['total']
			);
			?>
		</span>
	</form>

	<div id="taplang-strings-app"
		data-nonce="<?php echo esc_attr( wp_create_nonce( 'taplang_strings' ) ); ?>"
		data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
		data-lang="<?php echo esc_attr( $target ); ?>">

		<p>
			<button type="button" class="button button-primary" id="taplang-strings-translate-selected">
				<?php esc_html_e( 'Auto-translate selected', 'taplang' ); ?>
			</button>
			<button type="button" class="button" id="taplang-strings-stop" hidden>
				<?php esc_html_e( 'Stop', 'taplang' ); ?>
			</button>
		</p>

		<div class="taplang-strings-progress" style="max-width:500px;margin-bottom:12px;" hidden>
			<div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px;">
				<span id="taplang-strings-progress-text"></span>
				<span id="taplang-strings-progress-pct"></span>
			</div>
			<div style="background:#f0f0f1;border-radius:2px;height:10px;overflow:hidden;">
				<div id="taplang-strings-progress-bar" style="height:100%;width:0;background:#2271b1;transition:width .3s;"></div>
			</div>
			<p id="taplang-strings-progress-note" class="description" style="margin-top:6px;"></p>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'taplang_save_strings' ); ?>
			<input type="hidden" name="action" value="taplang_save_strings">
			<input type="hidden" name="lang" value="<?php echo esc_attr( $target ); ?>">
			<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $page_number ); ?>">

			<table class="wp-list-table widefat fixed striped taplang-strings-table">
				<thead>
					<tr>
						<td class="check-column"><input type="checkbox" id="taplang-strings-check-all"></td>
						<th style="width:38%;"><?php esc_html_e( 'Original', 'taplang' ); ?></th>
						<th style="width:12%;"><?php esc_html_e( 'Group', 'taplang' ); ?></th>
						<th><?php esc_html_e( 'Translation', 'taplang' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $items ) ) : ?>
						<tr>
							<td colspan="4">
								<?php esc_html_e( 'No strings yet. Click "Scan theme" to discover them.', 'taplang' ); ?>
							</td>
						</tr>
					<?php endif; ?>

					<?php
					foreach ( $items as $taplang_item ) :
						$taplang_hash       = (string) $taplang_item['string_hash'];
						$taplang_source     = (string) $taplang_item['source_text'];
						$taplang_translated = (string) ( $taplang_item['translated'] ?? '' );
						$taplang_multiline  = strlen( $taplang_source ) > 80 || str_contains( $taplang_source, "\n" );
						?>
						<tr data-hash="<?php echo esc_attr( $taplang_hash ); ?>">
							<th scope="row" class="check-column">
								<input type="checkbox" class="taplang-string-check" value="<?php echo esc_attr( $taplang_hash ); ?>">
							</th>
							<td>
								<code style="white-space:pre-wrap;"><?php echo esc_html( $taplang_source ); ?></code>
								<?php if ( '' !== (string) $taplang_item['context'] ) : ?>
									<br><span class="description"><?php echo esc_html( sprintf( /* translators: %s: gettext context */ __( 'context: %s', 'taplang' ), (string) $taplang_item['context'] ) ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<span class="description"><?php echo esc_html( (string) $taplang_item['string_group'] ); ?></span>
							</td>
							<td>
								<?php if ( $taplang_multiline ) : ?>
									<textarea name="translations[<?php echo esc_attr( $taplang_hash ); ?>]" rows="3"
										class="large-text taplang-string-value"><?php echo esc_textarea( $taplang_translated ); ?></textarea>
								<?php else : ?>
									<input type="text" name="translations[<?php echo esc_attr( $taplang_hash ); ?>]"
										class="large-text taplang-string-value" value="<?php echo esc_attr( $taplang_translated ); ?>">
								<?php endif; ?>
								<p class="taplang-string-actions" style="margin:4px 0 0;">
									<button type="button" class="button-link taplang-string-translate">
										<?php esc_html_e( 'Translate', 'taplang' ); ?>
									</button>
									<?php if ( 'auto' === (string) ( $taplang_item['status'] ?? '' ) ) : ?>
										<span class="description"><?php esc_html_e( '— automatic', 'taplang' ); ?></span>
									<?php endif; ?>
									<span class="taplang-string-message" style="color:#d63638;"></span>
								</p>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav"><div class="tablenav-pages">
					<?php
					echo wp_kses_post(
						(string) paginate_links(
							[
								'base'      => add_query_arg( 'paged', '%#%' ),
								'format'    => '',
								'total'     => $total_pages,
								'current'   => $page_number,
								'prev_text' => '&laquo;',
								'next_text' => '&raquo;',
							]
						)
					);
					?>
				</div></div>
			<?php endif; ?>

			<?php submit_button( __( 'Save translations', 'taplang' ) ); ?>
		</form>
	</div>
</div>
