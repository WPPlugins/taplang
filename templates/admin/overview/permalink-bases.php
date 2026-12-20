<?php
defined( 'ABSPATH' ) || exit;

/** @var array<string,\TapLang\Core\Language> $languages        aktywne języki poza domyślnym */
/** @var array<string,array<string,mixed>>     $permalink_bases  PermalinkBaseRegistry::all() */
/** @var array<string,array<string,string>>    $permalink_values PermalinkBaseStore::all() */

if ( empty( $permalink_bases ) || empty( $languages ) ) {
	return;
}

$taplang_bases_missing = 0;
foreach ( array_keys( $permalink_bases ) as $taplang_prefix ) {
	foreach ( array_keys( $languages ) as $taplang_code ) {
		if ( '' === ( $permalink_values[ $taplang_prefix ][ $taplang_code ] ?? '' ) ) {
			++$taplang_bases_missing;
		}
	}
}
?>
<h2 id="taplang-overview-bases"><?php esc_html_e( 'URL bases', 'taplang' ); ?></h2>
<p>
	<?php
	if ( $taplang_bases_missing > 0 ) {
		/* translators: %d: number of missing URL base translations */
		echo esc_html( sprintf( _n( '%d URL base translation is missing — addresses in that language use the original base.', '%d URL base translations are missing — addresses in those languages use the original base.', $taplang_bases_missing, 'taplang' ), $taplang_bases_missing ) );
	} else {
		esc_html_e( 'Every URL base is translated.', 'taplang' );
	}
	?>
	<a href="<?php echo esc_url( \TapLang\Permalinks\Admin\PermalinkBasesSettings::url() ); ?>"><?php esc_html_e( 'Edit in Settings → Permalinks →', 'taplang' ); ?></a>
</p>
<div class="taplang-overview__scroll">
	<table class="widefat striped taplang-overview__bases">
		<thead>
			<tr>
				<th scope="col"><?php esc_html_e( 'Used by', 'taplang' ); ?></th>
				<th scope="col"><?php esc_html_e( 'Original', 'taplang' ); ?></th>
				<?php foreach ( $languages as $taplang_code => $taplang_language ) : ?>
					<th scope="col">
						<?php echo wp_kses( \TapLang\Core\Language::get_flag_img( (string) $taplang_code ), \TapLang\Helpers\SecurityHelper::flag_allowed_html() ); ?>
						<?php echo esc_html( strtoupper( (string) $taplang_code ) ); ?>
					</th>
				<?php endforeach; ?>
			</tr>
		</thead>
		<tbody>
			<?php foreach ( $permalink_bases as $taplang_prefix => $taplang_entry ) : ?>
				<tr>
					<td>
						<strong><?php echo esc_html( implode( ', ', array_column( $taplang_entry['objects'], 'label' ) ) ); ?></strong>
						<div class="taplang-overview__muted"><?php echo esc_html( (string) $taplang_entry['group'] ); ?></div>
					</td>
					<td><code>/<?php echo esc_html( rawurldecode( (string) $taplang_prefix ) ); ?>/</code></td>
					<?php foreach ( array_keys( $languages ) as $taplang_code ) : ?>
						<?php $taplang_value = $permalink_values[ $taplang_prefix ][ $taplang_code ] ?? ''; ?>
						<td>
							<?php if ( '' !== $taplang_value ) : ?>
								<code>/<?php echo esc_html( rawurldecode( $taplang_value ) ); ?>/</code>
							<?php else : ?>
								<span class="taplang-state-pill taplang-state-pill--missing"><?php esc_html_e( 'No translation', 'taplang' ); ?></span>
							<?php endif; ?>
						</td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
		</tbody>
	</table>
</div>
