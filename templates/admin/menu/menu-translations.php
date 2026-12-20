<?php
defined( 'ABSPATH' ) || exit;

/** @var \WP_Term $menu */
/** @var \TapLang\Core\Language[] $languages */
/** @var array<string,int> $translations */
/** @var string $menu_lang */
/** @var string $default_lang */
/** @var bool $has_source */
?>
<div class="notice notice-info taplang-menu-panel">
	<h3 class="taplang-menu-panel__title">
		<?php
		printf(
			/* translators: %s: menu name */
			esc_html__( 'TapLang – translations for menu "%s"', 'taplang' ),
			esc_html( $menu->name )
		);
		?>
	</h3>

	<?php if ( empty( $languages ) ) : ?>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=taplang-onboarding' ) ); ?>">
				<?php esc_html_e( 'Configure languages →', 'taplang' ); ?>
			</a>
		</p>
	<?php else : ?>
		<ul class="taplang-metabox__list taplang-menu-panel__list">
			<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
				<li class="taplang-metabox__item">
					<span class="taplang-metabox__lang-name">
						<?php echo esc_html( $taplang_language->native_name ); ?>
						<code><?php echo esc_html( strtoupper( (string) $taplang_code ) ); ?></code>
					</span>

					<?php if ( $taplang_code === $menu_lang ) : ?>
						<span class="taplang-metabox__status taplang-metabox__status--current">
							<?php esc_html_e( '← Current', 'taplang' ); ?>
						</span>
					<?php elseif ( isset( $translations[ $taplang_code ] ) ) : ?>
						<a href="<?php echo esc_url( admin_url( 'nav-menus.php?action=edit&menu=' . (int) $translations[ $taplang_code ] ) ); ?>"
							class="button button-small">
							<?php esc_html_e( 'Edit', 'taplang' ); ?>
						</a>
					<?php else : ?>
						<button type="button"
							class="button button-small taplang-create-btn"
							data-kind="menu"
							data-object-id="<?php echo esc_attr( (string) $menu->term_id ); ?>"
							data-target-lang="<?php echo esc_attr( (string) $taplang_code ); ?>"
							data-lang-name="<?php echo esc_attr( $taplang_language->native_name ); ?>"
							data-redirect="1">
							+ <?php esc_html_e( 'Create', 'taplang' ); ?>
						</button>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<?php if ( $has_source ) : ?>
			<p>
				<button type="button" class="button button-secondary taplang-translate-menu-btn">
					<span class="dashicons dashicons-translation"></span>
					<?php esc_html_e( 'Translate all labels', 'taplang' ); ?>
				</button>
				<span class="description">
					<?php esc_html_e( 'Fills in the item fields — click "Save Menu" to make it permanent.', 'taplang' ); ?>
				</span>
			</p>
		<?php endif; ?>

		<p class="taplang-menu-panel__lang">
			<label for="taplang_menu_language"><strong><?php esc_html_e( 'Language of this menu:', 'taplang' ); ?></strong></label>
			<select name="taplang_menu_language" id="taplang_menu_language">
				<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
					<option value="<?php echo esc_attr( (string) $taplang_code ); ?>" <?php selected( $taplang_code, $menu_lang ); ?>>
						<?php echo esc_html( $taplang_language->native_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
			<?php wp_nonce_field( 'taplang_save_menu_lang', 'taplang_menu_lang_nonce' ); ?>
			<span class="description"><?php esc_html_e( 'Saved together with the menu.', 'taplang' ); ?></span>
		</p>
	<?php endif; ?>
</div>
