<?php

namespace TapLang\Integrations\Seo;

use TapLang\Core\LanguageManager;
use TapLang\Core\Loader;
use TapLang\Frontend\HiddenLanguageSitemap;
use TapLang\InPlace\SeoTexts;

defined( 'ABSPATH' ) || exit;

/**
 * Yoast SEO.
 *
 * Tłumaczenie meta, SEO obiektów tłumaczonych w miejscu i mapa witryny bez języków
 * niepublicznych.
 */
class YoastIntegration extends AbstractSeoIntegration {

	public function get_id(): string {
		return 'yoast';
	}

	public function get_label(): string {
		return __( 'Yoast SEO', 'taplang' );
	}

	public function get_description(): string {
		return __( 'Translates the SEO title, meta description, and Open Graph/Twitter text saved by Yoast.', 'taplang' );
	}

	public function is_available(): bool {
		return defined( 'WPSEO_VERSION' );
	}

	public function register( Loader $loader ): void {
		$sitemap = new HiddenLanguageSitemap( new LanguageManager() );
		$loader->add_filter( 'wpseo_exclude_from_sitemap_by_post_ids', $sitemap, 'exclude_posts' );
		$loader->add_filter( 'wpseo_exclude_from_sitemap_by_term_ids', $sitemap, 'exclude_terms' );

		// Produkty i inne obiekty tłumaczone w miejscu (nazwy filtrów sprawdzone w Yoast 27).
		$seo = new SeoTexts(
			$this->get_label(),
			static fn( int $id ): string => (string) get_post_meta( $id, '_yoast_wpseo_title', true ),
			static fn( int $id ): string => (string) get_post_meta( $id, '_yoast_wpseo_metadesc', true ),
			static fn( string $text, int $id ): string => function_exists( 'wpseo_replace_vars' ) ? (string) wpseo_replace_vars( $text, get_post( $id ) ) : $text
		);
		$loader->add_filter( 'taplang_inplace_post_fields', $seo, 'add_fields', 20, 2 );
		foreach ( [ 'wpseo_title', 'wpseo_opengraph_title', 'wpseo_twitter_title' ] as $hook ) {
			$loader->add_filter( $hook, $seo, 'title', 20 );
		}
		foreach ( [ 'wpseo_metadesc', 'wpseo_opengraph_desc', 'wpseo_twitter_description' ] as $hook ) {
			$loader->add_filter( $hook, $seo, 'description', 20 );
		}
	}

	protected function get_meta_map(): array {
		return [
			'_yoast_wpseo_title'                    => __( 'SEO title', 'taplang' ),
			'_yoast_wpseo_metadesc'                 => __( 'Meta description', 'taplang' ),
			'_yoast_wpseo_opengraph-title'          => __( 'Open Graph title', 'taplang' ),
			'_yoast_wpseo_opengraph-description'    => __( 'Open Graph description', 'taplang' ),
			'_yoast_wpseo_twitter-title'            => __( 'Twitter title', 'taplang' ),
			'_yoast_wpseo_twitter-description'      => __( 'Twitter description', 'taplang' ),
			'_yoast_wpseo_bctitle'                  => __( 'Breadcrumb title', 'taplang' ),
			'_yoast_wpseo_focuskw'                  => __( 'Focus keyword', 'taplang' ),
		];
	}

	protected function get_skipped_meta_keys(): array {
		// Punktacja czytelności i SEO liczona dla treści oryginału.
		return [
			'_yoast_wpseo_linkdex',
			'_yoast_wpseo_content_score',
			'_yoast_wpseo_estimated-reading-time-minutes',
		];
	}
}
