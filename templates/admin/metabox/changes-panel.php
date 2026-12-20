<?php
/**
 * Blok „Zmiany w oryginale" wewnątrz metaboksu TapLang – Tłumaczenia.
 * Renderowany tylko dla postów będących tłumaczeniem.
 */

defined( 'ABSPATH' ) || exit;

/** @var \WP_Post $post */
/** @var int $source_post_id */
/** @var array<int,array{key:string,label:string,diff_html:string}> $rows */
/** @var bool $template_mismatch */

$taplang_count = count( $rows );
?>
<div class="taplang-changes" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-source-post-id="<?php echo esc_attr( (string) $source_post_id ); ?>">

	<?php if ( $template_mismatch ) : ?>
		<p class="taplang-changes__template-warning">
			<span class="dashicons dashicons-warning"></span>
			<?php esc_html_e( 'This translation uses a different page template than the original — it may render with a different layout.', 'taplang' ); ?>
			<button type="button" class="button button-small taplang-sync-template-btn">
				<?php esc_html_e( 'Sync template with original', 'taplang' ); ?>
			</button>
		</p>
	<?php endif; ?>

	<?php if ( 0 === $taplang_count ) : ?>
		<p class="taplang-changes__empty">
			<span class="dashicons dashicons-yes-alt" style="color:#00a32a;"></span>
			<?php esc_html_e( 'Translation is up to date — the original has not changed since the last sync.', 'taplang' ); ?>
		</p>
	<?php else : ?>
		<p class="taplang-changes__summary">
			<button type="button" class="button button-primary taplang-changes-open">
				<span class="dashicons dashicons-image-rotate"></span>
				<?php
				printf(
					/* translators: %d: number of changed fields */
					esc_html( _n( 'Changes in original (%d)', 'Changes in original (%d)', $taplang_count, 'taplang' ) ),
					esc_html( (string) $taplang_count )
				);
				?>
			</button>
			<span class="description">
				<?php esc_html_e( 'View the differences and decide whether to translate them.', 'taplang' ); ?>
			</span>
		</p>

<?php require dirname( __DIR__ ) . '/partials/changes-modal.php'; ?>
	<?php endif; ?>
</div>
