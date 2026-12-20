<?php

namespace TapLang\Integrations\Seo;

use TapLang\Core\LanguageManager;
use TapLang\Core\Loader;
use TapLang\Frontend\HiddenLanguageSitemap;
use TapLang\InPlace\SeoTexts;
use TapLang\Integrations\Contracts\BulkSourceProviderInterface;
use TapLang\Integrations\Contracts\IntegrationInterface;
use TapLang\Translation\Bulk\MissingMetaFieldsSource;

defined( 'ABSPATH' ) || exit;

/**
 * All in One SEO.
 *
 * Tytuł, opis i teksty Open Graph/Twittera tłumaczone przez providera pól; ustawienia
 * nietekstowe (robots, schema, obrazki) przechodzą z oryginału na nowe tłumaczenie.
 * Własny plik wpml-config.xml AIOSEO opisuje tylko meta-kopię, więc czytnik plików
 * go pomija.
 */
class AioseoIntegration implements IntegrationInterface, BulkSourceProviderInterface {

	public function get_id(): string {
		return 'aioseo';
	}

	public function get_label(): string {
		return __( 'All in One SEO', 'taplang' );
	}

	public function get_description(): string {
		return __( 'Translates the SEO title, meta description, and Open Graph/Twitter text saved by All in One SEO, and copies its robots, schema, and social image settings to new translations.', 'taplang' );
	}

	public function is_available(): bool {
		return ( new AioseoFieldProvider() )->is_available();
	}

	public function register( Loader $loader ): void {
		$loader->add_action( 'taplang_after_clone_post', $this, 'copy_settings', 10, 2 );

		$sitemap = new HiddenLanguageSitemap( new LanguageManager() );
		$loader->add_filter( 'aioseo_sitemap_exclude_posts', $sitemap, 'exclude_posts' );
		$loader->add_filter( 'aioseo_sitemap_exclude_terms', $sitemap, 'exclude_terms' );

		// Produkty i inne obiekty tłumaczone w miejscu (nazwy filtrów sprawdzone w AIOSEO 5.0).
		$seo = new SeoTexts(
			$this->get_label(),
			static fn( int $id ): string => AioseoFieldProvider::source_text( $id, 'title' ),
			static fn( int $id ): string => AioseoFieldProvider::source_text( $id, 'description' ),
			static fn( string $text, int $id ): string => function_exists( 'aioseo' ) ? (string) aioseo()->tags->replaceTags( $text, $id ) : $text
		);
		$loader->add_filter( 'taplang_inplace_post_fields', $seo, 'add_fields', 20, 2 );
		$loader->add_filter( 'aioseo_title', $seo, 'title', 20 );
		$loader->add_filter( 'aioseo_description', $seo, 'description', 20 );
		$loader->add_filter( 'aioseo_facebook_tags', $seo, 'social_tags', 20 );
		$loader->add_filter( 'aioseo_twitter_tags', $seo, 'social_tags', 20 );
	}

	public function get_field_providers(): array {
		return [ new AioseoFieldProvider() ];
	}

	public function get_bulk_sources(): array {
		return [
			new MissingMetaFieldsSource(
				new AioseoFieldProvider(),
				'seo_' . $this->get_id(),
				$this->get_label(),
				__( 'Empty SEO titles and descriptions in existing translations', 'taplang' )
			),
		];
	}

	/** Klon strony bez tekstów SEO też dostaje ustawienia robots/schema oryginału. */
	public function copy_settings( int $new_post_id, int $source_post_id ): void {
		AioseoFieldProvider::copy_row( $source_post_id, $new_post_id );
	}
}
