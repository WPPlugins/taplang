<?php

namespace TapLang\Core;

defined( 'ABSPATH' ) || exit;

class Language {

	public function __construct(
		public readonly string $code,
		public readonly string $name,
		public readonly string $native_name,
		public readonly string $locale,
		public readonly string $flag_url,
		public readonly string $direction = 'ltr',
		public readonly string $url_slug = '',
		public readonly bool $is_public = true,
	) {}

	/** @return array<string,string|bool> */
	public function to_array(): array {
		return [
			'code'        => $this->code,
			'name'        => $this->name,
			'native_name' => $this->native_name,
			'locale'      => $this->locale,
			'flag_url'    => $this->flag_url,
			'direction'   => $this->direction,
			'url_slug'    => $this->url_slug ?: $this->code,
			'is_public'   => $this->is_public,
		];
	}

	public static function from_array( array $data ): self {
		return new self(
			code:        $data['code'],
			name:        $data['name'],
			native_name: $data['native_name'],
			locale:      $data['locale'],
			flag_url:    $data['flag_url'] ?? '',
			direction:   $data['direction'] ?? 'ltr',
			url_slug:    $data['url_slug'] ?? $data['code'],
			// Brak klucza = język zapisany przed wprowadzeniem tej opcji, czyli publiczny.
			is_public:   (bool) ( $data['is_public'] ?? true ),
		);
	}

	public static function get_country_code( string $lang ): string {
		$map = [
			'en' => 'gb', 'uk' => 'ua', 'zh' => 'cn', 'ar' => 'sa',
			'nb' => 'no', 'he' => 'il', 'ja' => 'jp', 'ko' => 'kr',
			'sv' => 'se', 'da' => 'dk', 'el' => 'gr', 'cs' => 'cz',
			// Bez tego 'et' (estoński) trafiał na flagę Etiopii.
			'et' => 'ee',
		];
		return $map[ $lang ] ?? $lang;
	}

	/**
	 * Flagi trzymamy wyłącznie lokalnie w assets/flags — żadnych zapytań do obcego
	 * CDN-a ze stron odwiedzających. Dla kodu spoza kompletu dołączonego do wtyczki
	 * zwracamy pusty string zamiast wołać zewnętrzne API.
	 */
	public static function get_flag_url( string $lang ): string {
		$country = self::get_country_code( $lang );

		if ( defined( 'TAPLANG_DIR' ) && is_readable( TAPLANG_DIR . 'assets/flags/' . $country . '.svg' ) ) {
			return TAPLANG_URL . 'assets/flags/' . $country . '.svg';
		}

		return '';
	}

	public static function get_flag_img( string $lang, string $extra_style = '' ): string {
		$url = self::get_flag_url( $lang );

		if ( '' === $url ) {
			return '';
		}

		$style = 'vertical-align:middle;margin-right:4px;' . $extra_style;
		return '<img src="' . esc_url( $url ) . '" width="16" height="12" alt="" style="' . esc_attr( $style ) . '">';
	}

	/** @return array<string,array<string,string>> */
	public static function get_predefined(): array {
		return [
			'pl' => [ 'name' => 'Polish',     'native_name' => 'Polski',       'locale' => 'pl_PL', 'direction' => 'ltr' ],
			'en' => [ 'name' => 'English',    'native_name' => 'English',       'locale' => 'en_US', 'direction' => 'ltr' ],
			'de' => [ 'name' => 'German',     'native_name' => 'Deutsch',       'locale' => 'de_DE', 'direction' => 'ltr' ],
			'fr' => [ 'name' => 'French',     'native_name' => 'Français',      'locale' => 'fr_FR', 'direction' => 'ltr' ],
			'es' => [ 'name' => 'Spanish',    'native_name' => 'Español',       'locale' => 'es_ES', 'direction' => 'ltr' ],
			'it' => [ 'name' => 'Italian',    'native_name' => 'Italiano',      'locale' => 'it_IT', 'direction' => 'ltr' ],
			'pt' => [ 'name' => 'Portuguese', 'native_name' => 'Português',     'locale' => 'pt_PT', 'direction' => 'ltr' ],
			'nl' => [ 'name' => 'Dutch',      'native_name' => 'Nederlands',    'locale' => 'nl_NL', 'direction' => 'ltr' ],
			'ru' => [ 'name' => 'Russian',    'native_name' => 'Русский',       'locale' => 'ru_RU', 'direction' => 'ltr' ],
			'uk' => [ 'name' => 'Ukrainian',  'native_name' => 'Українська',    'locale' => 'uk',    'direction' => 'ltr' ],
			'cs' => [ 'name' => 'Czech',      'native_name' => 'Čeština',       'locale' => 'cs_CZ', 'direction' => 'ltr' ],
			'sk' => [ 'name' => 'Slovak',     'native_name' => 'Slovenčina',    'locale' => 'sk_SK', 'direction' => 'ltr' ],
			'hu' => [ 'name' => 'Hungarian',  'native_name' => 'Magyar',        'locale' => 'hu_HU', 'direction' => 'ltr' ],
			'ro' => [ 'name' => 'Romanian',   'native_name' => 'Română',        'locale' => 'ro_RO', 'direction' => 'ltr' ],
			'sv' => [ 'name' => 'Swedish',    'native_name' => 'Svenska',       'locale' => 'sv_SE', 'direction' => 'ltr' ],
			'da' => [ 'name' => 'Danish',     'native_name' => 'Dansk',         'locale' => 'da_DK', 'direction' => 'ltr' ],
			'fi' => [ 'name' => 'Finnish',    'native_name' => 'Suomi',         'locale' => 'fi',    'direction' => 'ltr' ],
			'nb' => [ 'name' => 'Norwegian',  'native_name' => 'Norsk',         'locale' => 'nb_NO', 'direction' => 'ltr' ],
			'ar' => [ 'name' => 'Arabic',     'native_name' => 'العربية',       'locale' => 'ar',    'direction' => 'rtl' ],
			'he' => [ 'name' => 'Hebrew',     'native_name' => 'עברית',         'locale' => 'he_IL', 'direction' => 'rtl' ],
			'ja' => [ 'name' => 'Japanese',   'native_name' => '日本語',         'locale' => 'ja',    'direction' => 'ltr' ],
			'zh' => [ 'name' => 'Chinese',    'native_name' => '中文',           'locale' => 'zh_CN', 'direction' => 'ltr' ],
			'ko' => [ 'name' => 'Korean',     'native_name' => '한국어',         'locale' => 'ko_KR', 'direction' => 'ltr' ],
			'tr' => [ 'name' => 'Turkish',    'native_name' => 'Türkçe',        'locale' => 'tr_TR', 'direction' => 'ltr' ],
			'el' => [ 'name' => 'Greek',      'native_name' => 'Ελληνικά',      'locale' => 'el',    'direction' => 'ltr' ],
			'bg' => [ 'name' => 'Bulgarian',  'native_name' => 'Български',     'locale' => 'bg_BG', 'direction' => 'ltr' ],
			'hr' => [ 'name' => 'Croatian',   'native_name' => 'Hrvatski',      'locale' => 'hr',    'direction' => 'ltr' ],
			'lt' => [ 'name' => 'Lithuanian', 'native_name' => 'Lietuvių',      'locale' => 'lt_LT', 'direction' => 'ltr' ],
			'lv' => [ 'name' => 'Latvian',    'native_name' => 'Latviešu',      'locale' => 'lv',    'direction' => 'ltr' ],
			'et' => [ 'name' => 'Estonian',   'native_name' => 'Eesti',         'locale' => 'et',    'direction' => 'ltr' ],
		];
	}
}
