<?php
defined( 'ABSPATH' ) || exit;

/**
 * Pasek postępu jednego języka — wspólny dla strony „Przegląd” i widżetu w Kokpicie.
 *
 * @var array<string,int> $taplang_counts liczba komórek per stan (TranslationStatusMatrix::STATES)
 * @var int               $taplang_total  liczba oryginałów
 */

$taplang_view_labels = \TapLang\Admin\OverviewPage::view_labels();
$taplang_segments    = [
	\TapLang\Core\TranslationStatusMatrix::DONE           => $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::DONE ],
	\TapLang\Core\TranslationStatusMatrix::UNPUBLISHED    => $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::UNPUBLISHED ],
	\TapLang\Core\TranslationStatusMatrix::OUTDATED       => $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::OUTDATED ],
	\TapLang\Core\TranslationStatusMatrix::VIEW_TRANSLATE => $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::MISSING ] + $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::UNTRANSLATED ],
];
$taplang_done = $taplang_counts[ \TapLang\Core\TranslationStatusMatrix::DONE ];
?>
<div class="taplang-progress-row">
	<span class="taplang-stackbar">
		<?php
		foreach ( $taplang_segments as $taplang_segment => $taplang_count ) :
			if ( $taplang_count <= 0 || $taplang_total <= 0 ) {
				continue;
			}
			?>
			<span
				class="taplang-stackbar__seg taplang-stackbar__seg--<?php echo esc_attr( $taplang_segment ); ?>"
				style="width:<?php echo esc_attr( (string) round( $taplang_count * 100 / $taplang_total, 2 ) ); ?>%"
				title="<?php echo esc_attr( $taplang_view_labels[ $taplang_segment ] . ': ' . $taplang_count ); ?>"></span>
		<?php endforeach; ?>
	</span>
	<span class="taplang-stackbar__label"><?php echo esc_html( \TapLang\Core\TranslationStatusMatrix::percent( $taplang_done, $taplang_total ) . '% · ' . $taplang_done . '/' . $taplang_total ); ?></span>
</div>
