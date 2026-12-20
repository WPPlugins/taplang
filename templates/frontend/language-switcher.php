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
$taplang_list_class     = 'taplang-switcher' . ( $taplang_is_theme_style ? ' menu' : '' );

$taplang_flag_mode  = \TapLang\Frontend\LanguageSwitcher::resolve_flag_mode( $args );
$taplang_show_flag  = 'none' !== $taplang_flag_mode;
$taplang_show_code  = in_array( $taplang_flag_mode, [ 'none', 'flag_code' ], true );
$taplang_show_names = in_array( $taplang_flag_mode, [ 'none', 'flag_name' ], true )
	&& 'yes' === ( $args['show_names'] ?? 'yes' );
?>
<ul class="<?php echo esc_attr( $taplang_list_class ); ?>">
	<?php foreach ( $languages as $taplang_code => $taplang_language ) :
		$taplang_is_current = $taplang_code === $current_lang->code;

		$taplang_url = $urls[ $taplang_code ] ?? null;

		$taplang_item_class = 'taplang-switcher__item';
		if ( $taplang_is_current ) {
			$taplang_item_class .= ' taplang-switcher__item--current' . ( $taplang_is_theme_style ? ' current-menu-item' : '' );
		}

		$taplang_is_link = $taplang_url && ! $taplang_is_current;
		?>
		<li class="<?php echo esc_attr( $taplang_item_class ); ?>">
			<?php if ( $taplang_is_link ) : ?>
				<a href="<?php echo esc_url( $taplang_url ); ?>" lang="<?php echo esc_attr( $taplang_code ); ?>" hreflang="<?php echo esc_attr( $taplang_code ); ?>"
					class="taplang-switcher__link"
					<?php if ( ! $taplang_show_code && ! $taplang_show_names ) : ?>
						title="<?php echo esc_attr( $taplang_language->native_name ); ?>"
					<?php endif; ?>>
			<?php else : ?>
				<span class="taplang-switcher__link<?php echo $taplang_is_current ? '' : ' taplang-switcher__link--no-translation'; ?>"
					aria-current="<?php echo $taplang_is_current ? 'true' : 'false'; ?>"
					<?php if ( ! $taplang_show_code && ! $taplang_show_names ) : ?>
						title="<?php echo esc_attr( $taplang_language->native_name ); ?>"
					<?php endif; ?>>
			<?php endif; ?>

				<?php if ( $taplang_show_flag ) : ?>
					<?php echo wp_kses( \TapLang\Frontend\LanguageSwitcher::flag_img( (string) $taplang_code ), \TapLang\Helpers\SecurityHelper::flag_allowed_html() ); ?>
				<?php endif; ?>
				<?php if ( $taplang_show_code ) : ?>
					<span class="taplang-switcher__code"><?php echo esc_html( strtoupper( (string) $taplang_code ) ); ?></span>
				<?php endif; ?>
				<?php if ( $taplang_show_names ) : ?>
					<span class="taplang-switcher__name"><?php echo esc_html( $taplang_language->native_name ); ?></span>
				<?php endif; ?>

			<?php echo $taplang_is_link ? '</a>' : '</span>'; ?>
		</li>
	<?php endforeach; ?>
</ul>
