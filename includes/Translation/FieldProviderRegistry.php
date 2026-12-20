<?php

namespace TapLang\Translation;

use TapLang\Integrations\IntegrationRegistry;
use TapLang\Translation\Contracts\FieldProviderInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Jedno miejsce, w którym wtyczka pyta "jakie dodatkowe pola tego posta da się
 * przetłumaczyć". Korzystają z niego równolegle: PostTranslator (tłumaczenie),
 * SyncTracker (wykrywanie zmian), ChangesDiffRenderer (etykiety) oraz REST
 * (lista pól dla paska postępu) — dzięki temu nowy provider wpina się wszędzie naraz.
 *
 * Wszyscy providerzy pochodzą z integracji (patrz IntegrationRegistry) — w tym ACF,
 * mimo że pola ACF nie zależą od żadnej OSOBNEJ wtyczki poza samym ACF-em. Dzięki
 * temu ACF jest widoczny i wyłączalny na ekranie "Integracje" tak samo jak reszta.
 */
class FieldProviderRegistry {

	/** @var FieldProviderInterface[]|null id => provider */
	private static ?array $cache = null;

	/**
	 * Dostępni providerzy (wtyczka obecna, integracja niewyłączona).
	 *
	 * @return FieldProviderInterface[] id => provider
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$providers = [];

		foreach ( IntegrationRegistry::instance()->field_providers() as $provider ) {
			$providers[] = $provider;
		}

		/**
		 * Pozwala dorzucić lub usunąć providera pól bez pełnej integracji.
		 *
		 * @param FieldProviderInterface[] $providers
		 */
		$providers = apply_filters( 'taplang_field_providers', $providers );

		$indexed = [];
		foreach ( (array) $providers as $provider ) {
			if ( $provider instanceof FieldProviderInterface && $provider->is_available() ) {
				$indexed[ $provider->get_id() ] = $provider;
			}
		}

		self::$cache = $indexed;

		return self::$cache;
	}

	/**
	 * Providerzy mający cokolwiek do roboty przy tym poście.
	 *
	 * @return FieldProviderInterface[] id => provider
	 */
	public static function for_post( int $post_id ): array {
		return array_filter(
			self::all(),
			static fn( FieldProviderInterface $p ): bool => $p->supports( $post_id )
		);
	}

	public static function get( string $id ): ?FieldProviderInterface {
		return self::all()[ $id ] ?? null;
	}

	/** @return string[] identyfikatory providerów = kategorie pól w `$fields_to_translate` */
	public static function ids(): array {
		return array_keys( self::all() );
	}

	/**
	 * Klucze postmeta, których ContentCloner nie powinien kopiować 1:1 —
	 * providerzy zapisują je sami (przetłumaczone) albo są bezsensowne na kopii.
	 *
	 * Liczą się też providerzy integracji wyłączonych przez użytkownika: wyłączenie
	 * integracji wyłącza tłumaczenie jej pól, a nie poprawność kopii — np. skopiowany
	 * cache CSS Elementora wskazuje plik, który dla nowego posta nie istnieje.
	 *
	 * @return string[]
	 */
	public static function skipped_meta_keys(): array {
		$providers = array_merge( IntegrationRegistry::instance()->available_field_providers(), array_values( self::all() ) );

		$keys = [];
		foreach ( $providers as $provider ) {
			if ( $provider instanceof FieldProviderInterface && $provider->is_available() ) {
				$keys = array_merge( $keys, $provider->get_skipped_meta_keys() );
			}
		}
		return array_values( array_unique( $keys ) );
	}

	/** Wyłącznie dla testów oraz po zmianie ustawień integracji. */
	public static function reset(): void {
		self::$cache = null;
	}
}
