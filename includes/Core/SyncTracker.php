<?php

namespace TapLang\Core;

use TapLang\Database\SyncStateTable;
use TapLang\Translation\Contracts\StructuredFieldProviderInterface;
use TapLang\Translation\FieldProviderRegistry;
use TapLang\Translation\PostTranslator;

defined( 'ABSPATH' ) || exit;

/**
 * Śledzi, które pola tłumaczenia rozjechały się z aktualną treścią oryginału.
 * Przechowuje snapshot (hash + wartość) każdego przetłumaczalnego pola źródła
 * w chwili ostatniej synchronizacji tłumaczenia.
 */
class SyncTracker {

	/** @return array<string,string> field_id => wartość źródłowa */
	public function collect_source_fields( int $source_post_id ): array {
		return array_map( static fn( array $leaf ): string => $leaf['value'], $this->collect_source_leaves( $source_post_id ) );
	}

	/**
	 * Pola źródła razem z danymi providera. Liście z `copy` to wartości nietekstowe
	 * (patrz StructuredFieldProviderInterface).
	 *
	 * @return array<string,array{value:string,copy?:bool}> field_id => dane pola
	 */
	public function collect_source_leaves( int $source_post_id ): array {
		$source = get_post( $source_post_id );
		if ( ! $source ) {
			return [];
		}

		// Te same kategorie, które PostTranslator faktycznie przetłumaczy — pole wyłączone
		// z tłumaczenia (np. treść strony z Elementora) nie może wisieć na liście zmian.
		$categories = PostTranslator::translatable_fields( $source );

		$fields = [];
		foreach ( PostTranslator::CORE_FIELD_KEYS as $category => $column ) {
			if ( in_array( $category, $categories, true ) && ! empty( $source->$column ) ) {
				$fields[ $column ] = [ 'value' => (string) $source->$column ];
			}
		}

		foreach ( FieldProviderRegistry::for_post( $source_post_id ) as $provider_id => $provider ) {
			if ( ! in_array( $provider_id, $categories, true ) ) {
				continue;
			}
			foreach ( $provider->collect( $source_post_id ) as $leaf_id => $leaf ) {
				$fields[ $provider_id . ':' . $leaf_id ] = [ 'value' => (string) ( $leaf['value'] ?? '' ) ] + $leaf;
			}
		}

		return $fields;
	}

	/**
	 * Zapisuje bieżący stan WSZYSTKICH pól źródła jako punkt synchronizacji dla danego
	 * tłumaczenia. Wołane po pełnym tłumaczeniu (klonowanie, "Przetłumacz całą stronę")
	 * oraz po ręcznym zapisaniu tłumaczenia przez użytkownika.
	 *
	 * @param string[] $except pola, których tłumaczenie nie dostało — zachowują poprzedni
	 *                         punkt synchronizacji (albo jego brak) i zostają na liście zmian
	 */
	public function snapshot( int $translation_post_id, int $source_post_id, array $except = [] ): void {
		$fields = $this->collect_source_fields( $source_post_id );
		$kept   = empty( $except ) ? [] : array_intersect_key( $this->stored_rows( $translation_post_id ), array_flip( $except ) );

		SyncStateTable::delete_by_translation( $translation_post_id );

		foreach ( $fields as $field_key => $value ) {
			if ( isset( $kept[ $field_key ] ) ) {
				SyncStateTable::upsert( $translation_post_id, $source_post_id, $field_key, (string) $kept[ $field_key ]['source_hash'], (string) $kept[ $field_key ]['source_value'] );
			} elseif ( ! in_array( $field_key, $except, true ) ) {
				SyncStateTable::upsert( $translation_post_id, $source_post_id, $field_key, md5( $value ), $value );
			}
		}
	}

	/**
	 * Zapisuje punkt synchronizacji tylko dla WYBRANYCH pól (np. po "Zaktualizuj to pole") —
	 * w przeciwieństwie do snapshot() nie dotyka pól, które nie zostały właśnie przetłumaczone,
	 * więc reszta listy zmian pozostaje widoczna.
	 *
	 * @param string[] $field_keys
	 */
	public function snapshot_fields( int $translation_post_id, int $source_post_id, array $field_keys ): void {
		if ( empty( $field_keys ) ) {
			return;
		}

		$fields = $this->collect_source_fields( $source_post_id );

		foreach ( $field_keys as $field_key ) {
			if ( ! isset( $fields[ $field_key ] ) ) {
				continue;
			}
			SyncStateTable::upsert( $translation_post_id, $source_post_id, $field_key, md5( $fields[ $field_key ] ), $fields[ $field_key ] );
		}
	}

	/**
	 * Pola, które trzeba pokazać na liście „Zmiany w oryginale”.
	 *
	 * Tekst: źródło zmieniło się od synchronizacji albo pole nigdy nie było zsynchronizowane.
	 * Liczy się też tekst, którego tłumaczenie nie ma, choć snapshot mówi „aktualne” — z brakującego
	 * wiersza albo zgubiony przez wersje do 1.8.3 (patrz translation_state()).
	 *
	 * Wartość kopiowana (`copy`): tylko gdy tłumaczenie faktycznie ma inną. Różnica przy
	 * niezmienionym źródle to świadomy wybór tłumacza (np. zrzut ekranu w innym języku).
	 *
	 * @param array<string,array{value:string,copy?:bool}>|null $source_leaves wynik collect_source_leaves()
	 *        dla źródła tego tłumaczenia, jeśli wołający już go ma — przy wielu tłumaczeniach
	 *        jednego źródła oszczędza ponowny (drogi, m.in. ACF) odczyt wszystkich pól
	 * @return array<string,array{old:string,new:string,copy:bool}> dla `copy` stara wartość
	 *         to ta, którą ma teraz tłumaczenie (ją zastąpi aktualizacja)
	 */
	public function get_changed_fields( int $translation_post_id, ?array $source_leaves = null ): array {
		$source_post_id = (int) get_post_meta( $translation_post_id, '_taplang_source_post_id', true );
		if ( ! $source_post_id ) {
			return [];
		}

		$source_leaves ??= $this->collect_source_leaves( $source_post_id );
		$stored          = $this->stored_rows( $translation_post_id );
		[ $target, $missing, $lost ] = $this->translation_state( $translation_post_id, $source_leaves, $stored );

		$changed = [];

		foreach ( $source_leaves as $field_key => $leaf ) {
			$value     = $leaf['value'];
			$row       = $stored[ $field_key ] ?? null;
			$is_synced = null !== $row && md5( $value ) === $row['source_hash'];

			if ( ! empty( $leaf['copy'] ) ) {
				// Wartość z brakującego wiersza przyjdzie razem z wierszem. Brak snapshotu
				// przy pustym źródle = tłumaczenie ma coś własnego, nie ma czego kopiować.
				if ( $is_synced || isset( $missing[ $field_key ] ) || self::is_same( $value, $target[ $field_key ] ?? null ) || ( null === $row && '' === $value ) ) {
					continue;
				}

				$changed[ $field_key ] = [
					'old'  => $target[ $field_key ] ?? '',
					'new'  => $value,
					'copy' => true,
				];
				continue;
			}

			// Krótsza lista wierszy zaakceptowana przez tłumacza („Zostaw jak jest”) nie ma
			// liczby wierszy na liście zmian — wtedy teksty z tych wierszy też nie wracają.
			$is_missing = isset( $lost[ $field_key ] ) || isset( $missing[ $field_key ], $changed[ $missing[ $field_key ] ] );
			if ( $is_synced && ! $is_missing ) {
				continue;
			}

			$changed[ $field_key ] = [
				'old'  => $is_synced ? '' : (string) ( $row['source_value'] ?? '' ),
				'new'  => $value,
				'copy' => false,
			];
		}

		return $changed;
	}

	/**
	 * Pola, które zapisuje pełne tłumaczenie: wszystkie teksty (także z wierszy, których
	 * brakuje) i te wartości kopiowane, co do których nie ma wątpliwości — tłumaczenie ma
	 * pusto, ma za mało wierszy albo źródło zmieniło się od synchronizacji. Wartość inna
	 * niż w oryginale bez śladu synchronizacji może być własną wersją tłumacza, więc
	 * czeka na decyzję na liście zmian.
	 *
	 * @param array<string,array{value:string,copy?:bool}> $source_leaves
	 * @return string[]
	 */
	public function full_translation_fields( int $translation_post_id, array $source_leaves ): array {
		$stored               = $this->stored_rows( $translation_post_id );
		[ $target, $missing ] = $this->translation_state( $translation_post_id, $source_leaves, $stored );
		$too_short            = array_flip( $missing );

		$fields = [];
		foreach ( $source_leaves as $field_key => $leaf ) {
			if ( empty( $leaf['copy'] ) ) {
				$fields[] = $field_key;
				continue;
			}

			$current = $target[ $field_key ] ?? null;
			if ( isset( $missing[ $field_key ] ) || self::is_same( $leaf['value'], $current ) ) {
				continue;
			}

			$has_changed = isset( $stored[ $field_key ] ) && md5( $leaf['value'] ) !== $stored[ $field_key ]['source_hash'];
			if ( $has_changed || null === $current || '' === $current || isset( $too_short[ $field_key ] ) ) {
				$fields[] = $field_key;
			}
		}

		return $fields;
	}

	/**
	 * Teksty źródła, których tłumaczenie nie ma: z brakujących wierszy i zgubione przez
	 * wersje do 1.8.3.
	 *
	 * @param array<string,array{value:string,copy?:bool}> $source_leaves
	 * @return string[]
	 */
	public function texts_absent_in_translation( int $translation_post_id, array $source_leaves ): array {
		[ , $missing, $lost ] = $this->translation_state( $translation_post_id, $source_leaves, $this->stored_rows( $translation_post_id ) );

		return array_keys( array_filter( array_intersect_key( $source_leaves, $missing + $lost ), static fn( array $leaf ): bool => empty( $leaf['copy'] ) ) );
	}

	/** @return array<string,array<string,mixed>> field_id => wiersz taplang_sync_state */
	private function stored_rows( int $translation_post_id ): array {
		return array_column( SyncStateTable::find_by_translation( $translation_post_id ), null, 'field_key' );
	}

	/**
	 * Co tłumaczenie ma teraz w polach providerów ze strukturą.
	 *
	 * Trzeci element to teksty puste na tłumaczeniu, gdy snapshot pochodzi z wersji do 1.8.3.
	 * Tamta przy każdym ręcznym zapisie tłumaczenia oznaczała wszystko jako aktualne, więc
	 * „zsynchronizowane” niczego nie dowodzi (np. cena dopisana w oryginale razem ze zmianą
	 * statusu na „płatne”). Poznać ją po tym, że nie zapisywała pól kopiowanych.
	 *
	 * @param array<string,array{value:string,copy?:bool}> $source_leaves
	 * @param array<string,array<string,mixed>>            $stored wynik stored_rows()
	 * @return array{0:array<string,string>,1:array<string,string>,2:array<string,true>} [ field_id => wartość
	 *         na tłumaczeniu, field_id => field_id liczby wierszy, w których brakuje miejsca na to pole,
	 *         field_id => true ]
	 */
	private function translation_state( int $translation_post_id, array $source_leaves, array $stored ): array {
		$values  = [];
		$missing = [];
		$lost    = [];

		foreach ( FieldProviderRegistry::all() as $provider_id => $provider ) {
			if ( ! $provider instanceof StructuredFieldProviderInterface ) {
				continue;
			}

			$prefix = $provider_id . ':';
			$own    = [];
			foreach ( $source_leaves as $field_key => $leaf ) {
				if ( str_starts_with( (string) $field_key, $prefix ) ) {
					$own[ substr( (string) $field_key, strlen( $prefix ) ) ] = $leaf;
				}
			}
			if ( empty( $own ) ) {
				continue;
			}

			$target = $provider->collect( $translation_post_id );
			foreach ( $target as $leaf_id => $leaf ) {
				$values[ $prefix . $leaf_id ] = (string) ( $leaf['value'] ?? '' );
			}
			foreach ( $provider->missing_leaves( $own, $target ) as $leaf_id => $rows_id ) {
				$missing[ $prefix . $leaf_id ] = $prefix . $rows_id;
			}

			$copied = [];
			$texts  = [];
			foreach ( $own as $leaf_id => $leaf ) {
				if ( empty( $leaf['copy'] ) ) {
					$texts[ $prefix . $leaf_id ] = true;
				} else {
					$copied[ $prefix . $leaf_id ] = true;
				}
			}
			if ( ! empty( $copied ) && ! array_intersect_key( $copied, $stored ) ) {
				$lost += array_diff_key( $texts, $values, $missing );
			}
		}

		return [ $values, $missing, $lost ];
	}

	/**
	 * Pole nigdy niezapisane na tłumaczeniu (null) zachowuje się jak puste albo wyłączone —
	 * np. pole dodane do motywu później, zapisane dotąd tylko w oryginale.
	 */
	private static function is_same( string $source_value, ?string $translation_value ): bool {
		return null === $translation_value
			? '' === $source_value || '0' === $source_value
			: $source_value === $translation_value;
	}

	public function is_outdated( int $translation_post_id ): bool {
		return ! empty( $this->get_changed_fields( $translation_post_id ) );
	}

	/** @return array<string,int> lang_code => liczba zmienionych pól */
	public function get_outdated_summary( int $source_post_id ): array {
		$relation_manager = new PostRelationManager();
		$translations      = $relation_manager->get_all_translations( $source_post_id );
		$summary           = [];

		foreach ( $translations as $lang => $translation_id ) {
			if ( (int) $translation_id === $source_post_id ) {
				continue;
			}
			$changed = $this->get_changed_fields( (int) $translation_id );
			if ( ! empty( $changed ) ) {
				$summary[ $lang ] = count( $changed );
			}
		}

		return $summary;
	}
}
