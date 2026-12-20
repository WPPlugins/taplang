<?php
defined( 'ABSPATH' ) || exit;

/** @var \WP_Term $term */
/** @var string $taxonomy */
/** @var \TapLang\Core\Language[] $languages */
/** @var array<string,int> $translations */
/** @var string $term_lang */
?>
<tr class="form-field taplang-term-row">
	<th scope="row"><?php esc_html_e( 'TapLang – Translations', 'taplang' ); ?></th>
	<td>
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

						<?php if ( $taplang_code === $term_lang ) : ?>
							<span class="taplang-metabox__status taplang-metabox__status--current">
								<?php esc_html_e( '← Current', 'taplang' ); ?>
							</span>
						<?php elseif ( isset( $translations[ $taplang_code ] ) ) :
							$taplang_t_id = $translations[ $taplang_code ];
							?>
							<a href="<?php echo esc_url( (string) get_edit_term_link( $taplang_t_id, $taxonomy ) ); ?>" class="button button-small">
								<?php esc_html_e( 'Edit', 'taplang' ); ?>
							</a>
						<?php else : ?>
							<button type="button"
								class="button button-small taplang-create-btn"
								data-kind="term"
								data-object-id="<?php echo esc_attr( (string) $term->term_id ); ?>"
								data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
								data-target-lang="<?php echo esc_attr( $taplang_code ); ?>"
								data-lang-name="<?php echo esc_attr( $taplang_language->native_name ); ?>"
								data-redirect="1">
								+ <?php esc_html_e( 'Create', 'taplang' ); ?>
							</button>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>

			<?php
			// Tłumaczyć da się tylko wtedy, gdy w grupie jest inny term niż ten edytowany.
			// Termu w języku domyślnym nie tłumaczymy — to on jest źródłem dla pozostałych.
			$taplang_has_source = false;
			if ( $term_lang !== $default_lang ) {
				foreach ( $translations as $taplang_t_lang => $taplang_t_id ) {
					if ( $taplang_t_lang !== $term_lang && (int) $taplang_t_id !== $term->term_id ) {
						$taplang_has_source = true;
						break;
					}
				}
			}
			?>
			<?php if ( $taplang_has_source ) : ?>
				<p>
					<button type="button"
						class="button button-small taplang-translate-term-btn"
						data-term-id="<?php echo esc_attr( (string) $term->term_id ); ?>"
						data-taxonomy="<?php echo esc_attr( $taxonomy ); ?>"
						data-persist="0"
						data-fill="1">
						<span class="dashicons dashicons-translation"></span>
						<?php esc_html_e( 'Translate this term', 'taplang' ); ?>
					</button>
					<span class="description">
						<?php esc_html_e( 'Fills in the name and description fields — save to make it permanent.', 'taplang' ); ?>
					</span>
				</p>
			<?php endif; ?>

			<p>
				<label for="taplang_term_language"><strong><?php esc_html_e( 'Language of this term:', 'taplang' ); ?></strong></label><br>
				<?php wp_nonce_field( 'taplang_save_term_lang', 'taplang_term_lang_nonce' ); ?>
				<select name="taplang_term_language" id="taplang_term_language">
					<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
						<option value="<?php echo esc_attr( $taplang_code ); ?>" <?php selected( $taplang_code, $term_lang ); ?>>
							<?php echo esc_html( $taplang_language->native_name ); ?>
						</option>
					<?php endforeach; ?>
				</select>
			</p>
		<?php endif; ?>
	</td>
</tr>
