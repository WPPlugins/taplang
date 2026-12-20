<?php
defined( 'ABSPATH' ) || exit;

/** @var \TapLang\Core\Language[]             $languages */
/** @var array<string,int>                     $translations */
/** @var string                                $post_lang */
/** @var \WP_Post                              $post */
/** @var int                                   $source_post_id */
/** @var array<int,array{key:string,label:string,diff_html:string}> $rows */
/** @var bool                                  $template_mismatch */
?>
<div class="taplang-metabox">
	<?php if ( empty( $languages ) ) : ?>
		<p>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=taplang-onboarding' ) ); ?>">
				<?php esc_html_e( 'Configure languages →', 'taplang' ); ?>
			</a>
		</p>
	<?php else : ?>
		<ul class="taplang-metabox__list">
			<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
				<li class="taplang-metabox__item">
					<span class="taplang-metabox__lang-name">
						<?php echo esc_html( $taplang_language->native_name ); ?>
						<code><?php echo esc_html( strtoupper( $taplang_code ) ); ?></code>
					</span>

					<?php if ( $taplang_code === $post_lang ) : ?>
						<span class="taplang-metabox__status taplang-metabox__status--current">
							<?php esc_html_e( '← Current', 'taplang' ); ?>
						</span>

					<?php elseif ( isset( $translations[ $taplang_code ] ) ) :
						$taplang_t_id     = $translations[ $taplang_code ];
						// Oryginał nie ma statusu tłumaczenia — bez tego opublikowany wpis wyglądał na szkic.
						$taplang_t_status = $taplang_t_id === $source_post_id ? 'source' : get_post_meta( $taplang_t_id, '_taplang_translation_status', true );
						$taplang_t_state  = get_post_status( $taplang_t_id );
						?>
						<span class="taplang-metabox__status taplang-metabox__status--<?php echo esc_attr( $taplang_t_status ?: 'draft' ); ?>">
							<?php
							$taplang_labels = [
								'source'       => __( 'Original', 'taplang' ),
								'draft'        => __( 'Draft', 'taplang' ),
								'translated'   => __( 'Translated', 'taplang' ),
								'needs_update' => __( 'Needs update', 'taplang' ),
							];
							echo esc_html( $taplang_labels[ $taplang_t_status ] ?? __( 'Draft', 'taplang' ) );
							?>
						</span>
						<a href="<?php echo esc_url( \TapLang\Helpers\LanguageHelper::get_edit_url( $taplang_t_id ) ); ?>" class="button button-small">
							<?php esc_html_e( 'Edit', 'taplang' ); ?>
						</a>

					<?php else : ?>
						<button type="button"
							class="button button-small taplang-create-btn"
							data-kind="post"
							data-object-id="<?php echo esc_attr( (string) ( $source_post_id ?: $post->ID ) ); ?>"
							data-target-lang="<?php echo esc_attr( $taplang_code ); ?>"
							data-lang-name="<?php echo esc_attr( $taplang_language->native_name ); ?>">
							+ <?php esc_html_e( 'Create', 'taplang' ); ?>
						</button>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ul>

		<div class="taplang-metabox__current-lang">
			<label for="taplang_post_language">
				<strong><?php esc_html_e( 'Language of this post:', 'taplang' ); ?></strong>
			</label>
			<?php wp_nonce_field( 'taplang_save_post_lang', 'taplang_post_lang_nonce' ); ?>
			<select name="taplang_post_language" id="taplang_post_language">
				<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
					<option value="<?php echo esc_attr( $taplang_code ); ?>" <?php selected( $taplang_code, $post_lang ); ?>>
						<?php echo esc_html( $taplang_language->native_name ); ?>
					</option>
				<?php endforeach; ?>
			</select>
		</div>

		<?php
		$taplang_default_lang = (string) get_option( 'taplang_default_language', '' );
		if ( $post_lang && $post_lang !== $taplang_default_lang ) :
		?>
		<div class="taplang-metabox__translate-actions" style="margin-top:8px;display:flex;flex-direction:column;gap:6px;">
			<?php if ( $source_post_id ) : ?>
				<button type="button"
					class="button button-small button-primary taplang-translate-page-btn"
					data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>"
					data-source-post-id="<?php echo esc_attr( (string) $source_post_id ); ?>">
					<?php esc_html_e( 'Translate this page', 'taplang' ); ?>
				</button>
				<?php require TAPLANG_DIR . 'templates/admin/metabox/translate-page-modal.php'; ?>
			<?php endif; ?>
			<button type="button"
				class="button button-small taplang-translate-title-btn"
				data-source-lang="<?php echo esc_attr( $taplang_default_lang ); ?>"
				data-target-lang="<?php echo esc_attr( $post_lang ); ?>">
				<?php esc_html_e( 'Translate title', 'taplang' ); ?>
			</button>
		</div>
		<?php endif; ?>

		<?php if ( $source_post_id ) : ?>
			<?php require TAPLANG_DIR . 'templates/admin/metabox/changes-panel.php'; ?>
		<?php endif; ?>
	<?php endif; ?>
</div>
