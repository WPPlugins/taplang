<?php
defined( 'ABSPATH' ) || exit;

/** @var \TapLang\Core\Language[]                 $languages */
/** @var string                                    $default */
/** @var \WP_Post_Type[]                            $post_types */
/** @var \WP_Taxonomy[]                              $taxonomies */
/** @var \WP_Term[]                                  $menus */
/** @var array<string,\TapLang\Translation\Bulk\BulkSourceInterface[]> $sources */
/** @var array<string,int>                          $counts */
/** @var int                                        $usage_today */
/** @var int                                        $usage_limit */
?>
<div class="wrap taplang-bulk">
	<h1><?php esc_html_e( 'TapLang – Bulk Translation', 'taplang' ); ?></h1>

	<?php if ( count( $languages ) < 2 ) : ?>
		<div class="notice notice-warning"><p>
			<?php esc_html_e( 'Configure at least one additional language to run bulk translation.', 'taplang' ); ?>
		</p></div>
	</div>
	<?php return; ?>
	<?php endif; ?>

	<div id="taplang-bulk-app" data-nonce="<?php echo esc_attr( wp_create_nonce( 'taplang_bulk' ) ); ?>" data-ajax-url="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>">

		<h2><?php esc_html_e( 'Start new translation', 'taplang' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Target languages', 'taplang' ); ?></th>
				<td>
					<?php foreach ( $languages as $taplang_code => $taplang_language ) :
						if ( $taplang_code === $default ) continue;
						?>
						<label style="display:inline-block;margin-right:14px;">
							<input type="checkbox" class="taplang-bulk-lang" value="<?php echo esc_attr( $taplang_code ); ?>" checked>
							<?php echo esc_html( $taplang_language->native_name ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Content types', 'taplang' ); ?></th>
				<td>
					<?php foreach ( $post_types as $taplang_slug => $taplang_pt ) : ?>
						<label style="display:inline-block;margin-right:14px;">
							<input type="checkbox" class="taplang-bulk-post-type" value="<?php echo esc_attr( $taplang_slug ); ?>" checked>
							<?php echo esc_html( $taplang_pt->labels->name ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<?php if ( ! empty( $taxonomies ) ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Taxonomies', 'taplang' ); ?></th>
				<td>
					<?php foreach ( $taxonomies as $taplang_tax_slug => $taplang_tax ) : ?>
						<label style="display:inline-block;margin-right:14px;">
							<input type="checkbox" class="taplang-bulk-taxonomy" value="<?php echo esc_attr( $taplang_tax_slug ); ?>">
							<?php echo esc_html( $taplang_tax->labels->name ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<?php endif; ?>
			<?php if ( ! empty( $menus ) ) : ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Menus', 'taplang' ); ?></th>
				<td>
					<?php foreach ( $menus as $taplang_menu ) : ?>
						<label style="display:inline-block;margin-right:14px;">
							<input type="checkbox" class="taplang-bulk-menu" value="<?php echo esc_attr( (string) $taplang_menu->term_id ); ?>">
							<?php echo esc_html( $taplang_menu->name ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<?php endif; ?>
			<?php foreach ( $sources as $taplang_group => $taplang_group_sources ) : ?>
			<tr>
				<th scope="row"><?php echo esc_html( $taplang_group ); ?></th>
				<td>
					<?php foreach ( $taplang_group_sources as $taplang_source ) : ?>
						<label style="display:inline-block;margin-right:14px;">
							<input type="checkbox" class="taplang-bulk-source" value="<?php echo esc_attr( $taplang_source->get_id() ); ?>" checked>
							<?php echo esc_html( $taplang_source->get_label() ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
			<?php endforeach; ?>
			<tr>
				<th scope="row"><?php esc_html_e( 'Scope', 'taplang' ); ?></th>
				<td>
					<label>
						<input type="checkbox" id="taplang-bulk-only-missing" checked>
						<?php esc_html_e( 'Only missing or outdated translations', 'taplang' ); ?>
					</label>
					<?php if ( ! empty( $sources ) ) : ?>
						<p class="description"><?php esc_html_e( 'Integration items and theme texts are always filled in only where a translation is missing — texts already entered are never overwritten.', 'taplang' ); ?></p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<p>
			<button type="button" class="button button-primary" id="taplang-bulk-start">
				<?php esc_html_e( 'Start', 'taplang' ); ?>
			</button>
		</p>

		<h2><?php esc_html_e( 'Queue progress', 'taplang' ); ?></h2>
		<div class="taplang-bulk-usage" style="max-width:400px;margin-bottom:12px;">
			<div style="display:flex;justify-content:space-between;font-size:12px;color:#757575;margin-bottom:4px;">
				<span><?php esc_html_e( 'MyMemory API today:', 'taplang' ); ?></span>
				<span id="taplang-bulk-usage-text"><?php echo esc_html( $usage_today . ' / ' . $usage_limit ); ?></span>
			</div>
			<div style="background:#f0f0f1;border-radius:2px;height:6px;">
				<div id="taplang-bulk-usage-bar" style="height:100%;border-radius:2px;background:#2271b1;width:<?php echo esc_attr( (string) min( 100, (int) round( $usage_today / max( 1, $usage_limit ) * 100 ) ) ); ?>%;"></div>
			</div>
		</div>

		<div class="taplang-bulk-progress" style="max-width:500px;margin-bottom:12px;" hidden>
			<div style="display:flex;justify-content:space-between;font-size:12px;margin-bottom:4px;">
				<span id="taplang-bulk-progress-text"></span>
				<span id="taplang-bulk-progress-pct"></span>
			</div>
			<div style="background:#f0f0f1;border-radius:2px;height:10px;overflow:hidden;">
				<div id="taplang-bulk-progress-bar" style="height:100%;width:0;background:#2271b1;transition:width .3s;"></div>
			</div>
			<p id="taplang-bulk-progress-note" class="description" style="margin-top:6px;"></p>
		</div>

		<table class="wp-list-table widefat fixed striped" style="max-width:500px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Status', 'taplang' ); ?></th>
					<th><?php esc_html_e( 'Count', 'taplang' ); ?></th>
				</tr>
			</thead>
			<tbody id="taplang-bulk-counts">
				<?php foreach ( [ 'pending', 'running', 'done', 'failed', 'skipped' ] as $taplang_status ) : ?>
					<tr>
						<td><?php echo esc_html( $taplang_status ); ?></td>
						<td class="taplang-count-<?php echo esc_attr( $taplang_status ); ?>"><?php echo esc_html( (string) ( $counts[ $taplang_status ] ?? 0 ) ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<p style="margin-top:14px;">
			<button type="button" class="button button-primary" id="taplang-bulk-process-now"
				data-loading="<?php esc_attr_e( 'Processing…', 'taplang' ); ?>">
				<?php esc_html_e( 'Process now', 'taplang' ); ?>
			</button>
			<button type="button" class="button" id="taplang-bulk-stop" hidden>
				<?php esc_html_e( 'Stop', 'taplang' ); ?>
			</button>
			<button type="button" class="button" id="taplang-bulk-requeue-failed">
				<?php esc_html_e( 'Retry failed', 'taplang' ); ?>
			</button>
			<button type="button" class="button button-link-delete" id="taplang-bulk-clear">
				<?php esc_html_e( 'Clear completed', 'taplang' ); ?>
			</button>
		</p>

		<p class="description">
			<?php esc_html_e( 'The queue is also processed automatically every 5 minutes via WP-Cron. "Process now" processes batches back-to-back until the queue is empty, the daily API limit is reached, or you click "Stop" — useful when WP-Cron is disabled.', 'taplang' ); ?>
		</p>
	</div>
</div>
