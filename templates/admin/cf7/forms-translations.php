<?php
defined( 'ABSPATH' ) || exit;

/** @var \WP_Post[] $forms */
/** @var \TapLang\Admin\PostListColumns $list_columns */
?>
<div class="notice notice-info taplang-cf7-list-panel">
	<h3 class="taplang-cf7-list-panel__title">
		<?php esc_html_e( 'TapLang – form translations', 'taplang' ); ?>
	</h3>

	<table class="wp-list-table widefat fixed striped">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Form', 'taplang' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Translations', 'taplang' ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $forms as $taplang_form ) : ?>
				<tr>
					<td>
						<a href="<?php echo esc_url( \TapLang\Helpers\LanguageHelper::get_edit_url( $taplang_form->ID ) ); ?>">
							<strong><?php echo esc_html( $taplang_form->post_title ); ?></strong>
						</a>
					</td>
					<td>
						<?php $list_columns->render_column( 'taplang_translations', $taplang_form->ID ); ?>
					</td>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
