<?php
defined( 'ABSPATH' ) || exit;

/** @var \TapLang\Core\Language[]  $languages */
/** @var \TapLang\Core\Language    $current_lang */
/** @var array<string,string>       $urls  ['lang_code' => URL bieżącej strony w tym języku] */
/** @var array<string,mixed>        $args */

if ( empty( $languages ) ) {
	return;
}

$taplang_html = apply_filters( 'taplang_language_switcher_html', null, $languages, $current_lang, $urls );
if ( null !== $taplang_html ) {
	echo wp_kses_post( $taplang_html );
	return;
}

$taplang_is_theme_style = 'theme' === get_option( 'taplang_switcher_style', 'theme' );
$taplang_list_class     = 'taplang-switcher taplang-switcher--dropdown' . ( $taplang_is_theme_style ? ' menu' : '' );
$taplang_others         = array_filter( $languages, static fn( $taplang_code ) => $taplang_code !== $current_lang->code, ARRAY_FILTER_USE_KEY );

$taplang_flag_mode = \TapLang\Frontend\LanguageSwitcher::resolve_flag_mode( $args );

/** Wspólne wnętrze pozycji: flaga + kod + nazwa, wg wybranego trybu. */
$taplang_render_label = static function ( string $taplang_code, string $native_name ) use ( $taplang_flag_mode, $args ): void {
	echo wp_kses( \TapLang\Frontend\LanguageSwitcher::label_html( $taplang_code, $native_name, $taplang_flag_mode, $args ), \TapLang\Helpers\SecurityHelper::flag_allowed_html() );
};
?>
<ul class="<?php echo esc_attr( $taplang_list_class ); ?>">
	<li class="taplang-switcher__item taplang-switcher__item--current menu-item-has-children">
		<span class="taplang-switcher__link">
			<?php $taplang_render_label( $current_lang->code, $current_lang->native_name ); ?>
		</span>
		<?php if ( ! empty( $taplang_others ) ) : ?>
			<ul class="sub-menu">
				<?php foreach ( $taplang_others as $taplang_code => $taplang_language ) :
					$taplang_url = $urls[ $taplang_code ] ?? null;
					?>
					<li class="menu-item taplang-switcher__item">
						<?php if ( $taplang_url ) : ?>
							<a href="<?php echo esc_url( $taplang_url ); ?>" lang="<?php echo esc_attr( $taplang_code ); ?>" hreflang="<?php echo esc_attr( $taplang_code ); ?>"
								class="taplang-switcher__link">
								<?php $taplang_render_label( (string) $taplang_code, $taplang_language->native_name ); ?>
							</a>
						<?php else : ?>
							<span class="taplang-switcher__link taplang-switcher__link--no-translation">
								<?php $taplang_render_label( (string) $taplang_code, $taplang_language->native_name ); ?>
							</span>
						<?php endif; ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
	</li>
</ul>
