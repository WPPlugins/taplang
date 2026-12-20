<?php

namespace TapLang\Integrations\Acf;

use TapLang\Core\ContentCloner;

defined( 'ABSPATH' ) || exit;

/**
 * Rekurencyjne zbieranie i zapisywanie tłumaczalnych wartości pól ACF —
 * w tym repeater, group, flexible content i clone — operując na field key
 * (nie na kluczach postmeta, które dla podpól nie istnieją bezpośrednio).
 */
class AcfFieldWalker {

	/** @var string[] */
	private static array $default_types = [ 'text', 'textarea', 'wysiwyg', 'url' ];

	/**
	 * Typy bez tekstu do tłumaczenia: wartość idzie z oryginału 1:1. Celowo bez pól
	 * wskazujących wpisy i termy — na tłumaczeniu prowadzą zwykle do innych obiektów.
	 *
	 * @var string[]
	 */
	private static array $copied_types = [
		'image',
		'file',
		'gallery',
		'select',
		'checkbox',
		'radio',
		'button_group',
		'true_false',
		'number',
		'range',
		'color_picker',
		'date_picker',
		'date_time_picker',
		'time_picker',
		'oembed',
		'google_map',
		'icon_picker',
	];

	/** Ostatni człon ścieżki liścia, który trzyma liczbę wierszy repeatera albo listę layoutów flexible. */
	public const ROWS = '#rows';

	/**
	 * Teksty do tłumaczenia oraz liście z `copy` (patrz StructuredFieldProviderInterface).
	 *
	 * @return array<string,array{top_key:string,path:array<int,string>,type:string,value:string,copy?:bool,raw?:mixed}>
	 */
	public static function collect( int $post_id ): array {
		if ( ! function_exists( 'get_field_objects' ) ) {
			return [];
		}

		return apply_filters( 'taplang_acf_fields', self::leaves( AcfRawValues::fields( $post_id ) ), $post_id );
	}

	/**
	 * Samo chodzenie po wartościach, bez czytania ich z bazy.
	 *
	 * @param array<array<string,mixed>> $field_objects definicje pól ACF z surową wartością w `value`
	 * @return array<string,array{top_key:string,path:array<int,string>,type:string,value:string,copy?:bool,raw?:mixed}>
	 */
	public static function leaves( array $field_objects ): array {
		$leaves = [];

		foreach ( $field_objects as $field ) {
			self::walk_field( $field, $field['key'], [], $leaves );
		}

		return $leaves;
	}

	/**
	 * Zapisuje przetłumaczone wartości na $post_id, jednym update_field() na pole nadrzędne.
	 *
	 * Bazą jest aktualna wartość pola na tłumaczeniu — dzięki temu kolejne wywołania
	 * (paczki przy „Przetłumacz całą stronę”) nadbudowują się na już zapisanych
	 * tłumaczeniach. Czego na tłumaczeniu brakuje (wiersz dodany w oryginale później,
	 * pole nigdy niezapisane), bierzemy ze źródła — patrz with_updates().
	 *
	 * @param array<string,string> $translated  ['leaf_id' => 'przetłumaczony tekst']; liście `copy` biorą wartość z $leaves
	 * @param array<string,array{top_key:string,path:array<int,string>,type:string,value:string,copy?:bool,raw?:mixed}> $leaves  wynik collect()
	 */
	public static function apply( int $post_id, int $source_post_id, array $translated, array $leaves ): void {
		if ( ! function_exists( 'update_field' ) ) {
			return;
		}

		$by_top = [];
		foreach ( $leaves as $leaf_id => $leaf ) {
			$is_copy = ! empty( $leaf['copy'] );
			if ( ! isset( $translated[ $leaf_id ] ) || ( ! $is_copy && '' === trim( (string) $translated[ $leaf_id ] ) ) ) {
				continue;
			}
			$by_top[ $leaf['top_key'] ][] = [
				'path'  => $leaf['path'],
				'value' => $is_copy ? ( $leaf['raw'] ?? null ) : $translated[ $leaf_id ],
			];
		}

		foreach ( $by_top as $top_key => $updates ) {
			$value = self::with_updates(
				AcfRawValues::value( $top_key, $post_id ),
				AcfRawValues::value( $top_key, $source_post_id ),
				$updates
			);

			// update_field() kończy się na update_metadata(), a ta robi wp_unslash().
			update_field( $top_key, ContentCloner::slash( $value ), $post_id );
		}
	}

	/**
	 * Wartość pola z tłumaczenia po wstawieniu zmian. Wiersze i pola, których
	 * tłumaczenie nie ma, dokłada ze źródła — wcześniej zmiana trafiająca w brakujący
	 * wiersz po cichu ginęła i moduł dodany w oryginale nigdy nie pojawiał się
	 * w tłumaczeniu. Wszystko inne na tłumaczeniu zostaje nietknięte.
	 *
	 * @param mixed $value  surowa wartość na tłumaczeniu
	 * @param mixed $source surowa wartość w oryginale
	 * @param array<int,array{path:array<int,string>,value:mixed}> $updates
	 */
	public static function with_updates( mixed $value, mixed $source, array $updates ): mixed {
		foreach ( $updates as $update ) {
			$value = self::set_at_path( $value, $source, $update['path'], $update['value'] );
		}

		return $value;
	}

	/** @param array<int,string> $path */
	private static function set_at_path( mixed $value, mixed $source, array $path, mixed $new_value ): mixed {
		if ( empty( $path ) ) {
			return $new_value;
		}

		$key = (string) array_shift( $path );

		if ( self::ROWS === $key ) {
			return self::with_source_rows( $value, $source );
		}

		if ( ctype_digit( $key ) ) {
			$value = self::with_row( $value, $source, (int) $key );
		} elseif ( ! is_array( $value ) ) {
			// Pusty link albo grupa nigdy niezapisana na tłumaczeniu.
			$value = $source;
		}

		if ( ! is_array( $value ) ) {
			return $value;
		}

		$source_value = is_array( $source ) ? ( $source[ $key ] ?? null ) : null;

		if ( ! array_key_exists( $key, $value ) ) {
			if ( ! is_array( $source ) || ! array_key_exists( $key, $source ) ) {
				return $value;
			}
			$value[ $key ] = $source_value;
		}

		$value[ $key ] = self::set_at_path( $value[ $key ], $source_value, $path, $new_value );

		return $value;
	}

	/**
	 * Wiersze tłumaczenia uzupełnione ze źródła tak, żeby istniał wiersz $index.
	 * Dokładamy też wszystkie wcześniejsze brakujące: ACF przy zapisie numeruje wiersze
	 * po kolei, więc dziura przesunęłaby nowy wiersz na cudze miejsce.
	 *
	 * @return array<int,mixed>
	 */
	private static function with_row( mixed $rows, mixed $source_rows, int $index ): array {
		$rows        = is_array( $rows ) ? $rows : [];
		$source_rows = is_array( $source_rows ) ? $source_rows : [];

		for ( $i = 0; $i <= $index; $i++ ) {
			if ( ! isset( $source_rows[ $i ] ) ) {
				continue;
			}

			// Inny layout w tym miejscu nie ma pola, które wstawiamy — zastępujemy cały wiersz.
			if ( ! isset( $rows[ $i ] ) || ( $i === $index && ! self::same_layout( $rows[ $i ], $source_rows[ $i ] ) ) ) {
				$rows[ $i ] = $source_rows[ $i ];
			}
		}

		return $rows;
	}

	/**
	 * Dokładnie tyle wierszy (i te same layouty) co w oryginale: wspólne zostają
	 * z tłumaczenia, brakujące dochodzą ze źródła, nadmiarowe znikają.
	 *
	 * @return array<int,mixed>
	 */
	private static function with_source_rows( mixed $rows, mixed $source_rows ): array {
		$result = [];

		foreach ( is_array( $source_rows ) ? $source_rows : [] as $index => $source_row ) {
			$row              = is_array( $rows ) ? ( $rows[ $index ] ?? null ) : null;
			$result[ $index ] = null !== $row && self::same_layout( $row, $source_row ) ? $row : $source_row;
		}

		return $result;
	}

	private static function same_layout( mixed $row, mixed $source_row ): bool {
		return ( is_array( $row ) ? ( $row['acf_fc_layout'] ?? '' ) : '' ) === ( is_array( $source_row ) ? ( $source_row['acf_fc_layout'] ?? '' ) : '' );
	}

	public static function is_translatable_type( string $type ): bool {
		return in_array( $type, (array) apply_filters( 'taplang_acf_translatable_types', self::$default_types ), true );
	}

	/**
	 * @param array<string,mixed> $field
	 * @param array<int,string>   $path
	 * @param array<string,mixed> $leaves
	 */
	private static function walk_field( array $field, string $top_key, array $path, array &$leaves ): void {
		$type = $field['type'] ?? '';

		switch ( $type ) {
			case 'repeater':
			case 'flexible_content':
				$rows = is_array( $field['value'] ?? null ) ? $field['value'] : [];
				// Przed wierszami: zmiana liczby wierszy musi zostać wstawiona, zanim trafią w nie teksty.
				self::add_copy( $leaves, $top_key, array_merge( $path, [ self::ROWS ] ), $type, self::rows_value( $type, $rows ) );
				foreach ( $rows as $row_index => $row ) {
					if ( ! is_array( $row ) ) {
						continue;
					}
					$row_path   = array_merge( $path, [ (string) $row_index ] );
					$sub_fields = self::index_sub_fields( self::row_sub_fields( $field, $row ) );

					foreach ( $row as $sub_name => $sub_value ) {
						if ( 'acf_fc_layout' === $sub_name ) {
							continue;
						}
						$sub_field = $sub_fields[ $sub_name ] ?? null;
						if ( null === $sub_field ) {
							continue;
						}
						$sub_field['value'] = $sub_value;
						self::walk_field( $sub_field, $top_key, array_merge( $row_path, [ (string) $sub_name ] ), $leaves );
					}
				}
				break;

			case 'group':
				$sub_fields = self::index_sub_fields( $field['sub_fields'] ?? [] );
				$row        = is_array( $field['value'] ?? null ) ? $field['value'] : [];
				foreach ( $row as $sub_name => $sub_value ) {
					$sub_field = $sub_fields[ $sub_name ] ?? null;
					if ( null === $sub_field ) {
						continue;
					}
					$sub_field['value'] = $sub_value;
					self::walk_field( $sub_field, $top_key, array_merge( $path, [ (string) $sub_name ] ), $leaves );
				}
				break;

			case 'clone':
				// Tryb "Group" — pole clone ma własną wartość zagnieżdżoną jak 'group'.
				// (Tryb "Seamless" nie tworzy pola typu 'clone' wcale — ACF scala
				// sklonowane pola bezpośrednio na poziomie nadrzędnym, więc trafiają
				// do domyślnej gałęzi jak zwykłe pola.)
				$sub_fields = self::index_sub_fields( $field['sub_fields'] ?? [] );
				$row        = is_array( $field['value'] ?? null ) ? $field['value'] : [];
				foreach ( $row as $sub_name => $sub_value ) {
					$sub_field = $sub_fields[ $sub_name ] ?? null;
					if ( null === $sub_field ) {
						continue;
					}
					$sub_field['value'] = $sub_value;
					self::walk_field( $sub_field, $top_key, array_merge( $path, [ (string) $sub_name ] ), $leaves );
				}
				break;

			case 'link':
				if ( is_array( $field['value'] ?? null ) && ! empty( $field['value']['title'] ) ) {
					$leaf_id            = self::leaf_id( $top_key, array_merge( $path, [ 'title' ] ) );
					$leaves[ $leaf_id ] = [
						'top_key' => $top_key,
						'path'    => array_merge( $path, [ 'title' ] ),
						'type'    => 'text',
						'value'   => (string) $field['value']['title'],
					];
				}
				break;

			default:
				$value = $field['value'] ?? null;
				if ( self::is_translatable_type( $type ) ) {
					if ( is_string( $value ) && '' !== $value ) {
						$leaf_id            = self::leaf_id( $top_key, $path );
						$leaves[ $leaf_id ] = [
							'top_key' => $top_key,
							'path'    => $path,
							'type'    => $type,
							'value'   => $value,
						];
					}
					break;
				}

				/**
				 * Typy pól ACF przenoszone z oryginału bez tłumaczenia i śledzone na liście
				 * zmian. Pola wskazujące wpisy lub termy dopisuj świadomie: kopia prowadzi
				 * do tego samego obiektu co w oryginale.
				 *
				 * @param string[] $types
				 */
				$copied_types = apply_filters( 'taplang_acf_copied_types', self::$copied_types );
				if ( in_array( $type, $copied_types, true ) ) {
					self::add_copy( $leaves, $top_key, $path, $type, self::copy_value( $type, $value ), $value );
				}
				break;
		}
	}

	/**
	 * Liście leżące w wierszach, których nie ma w tłumaczeniu (albo jest tam inny layout).
	 *
	 * @param array<string,array<string,mixed>> $leaves        liście oryginału
	 * @param array<string,array<string,mixed>> $target_leaves liście tłumaczenia
	 * @return array<string,string> leaf_id => leaf_id liścia z liczbą wierszy
	 */
	public static function missing( array $leaves, array $target_leaves ): array {
		$missing = [];

		foreach ( $leaves as $leaf_id => $leaf ) {
			$path = (array) ( $leaf['path'] ?? [] );

			foreach ( $path as $depth => $segment ) {
				if ( ! ctype_digit( (string) $segment ) ) {
					continue;
				}

				$rows_id = self::leaf_id( (string) $leaf['top_key'], array_merge( array_slice( $path, 0, $depth ), [ self::ROWS ] ) );
				if ( isset( $leaves[ $rows_id ] ) && ! self::has_row( (int) $segment, $leaves[ $rows_id ], (string) ( $target_leaves[ $rows_id ]['value'] ?? '' ) ) ) {
					$missing[ $leaf_id ] = $rows_id;
					break;
				}
			}
		}

		return $missing;
	}

	/** @param array<string,mixed> $source_rows liść z wierszami oryginału */
	private static function has_row( int $index, array $source_rows, string $target_value ): bool {
		if ( 'flexible_content' !== $source_rows['type'] ) {
			return $index < (int) $target_value;
		}

		$target_layouts = explode( ',', $target_value );

		return isset( $target_layouts[ $index ] ) && $target_layouts[ $index ] === ( explode( ',', (string) $source_rows['value'] )[ $index ] ?? '' );
	}

	/** @param array<mixed> $rows */
	private static function rows_value( string $type, array $rows ): string {
		return 'flexible_content' === $type
			? implode( ',', array_map( static fn( $row ): string => is_array( $row ) ? (string) ( $row['acf_fc_layout'] ?? '' ) : '', $rows ) )
			: (string) count( $rows );
	}

	/**
	 * Wartość kopiowana jako tekst do porównań. Formularz ACF zapisuje liczby jako
	 * tekst, a kod motywu bywa, że jako int — to ma być ta sama wartość.
	 */
	private static function copy_value( string $type, mixed $value ): string {
		if ( 'true_false' === $type ) {
			return empty( $value ) ? '0' : '1';
		}

		if ( is_array( $value ) ) {
			return empty( $value ) ? '' : (string) wp_json_encode( map_deep( $value, static fn( $item ) => is_scalar( $item ) ? (string) $item : $item ) );
		}

		$text = is_scalar( $value ) && false !== $value ? (string) $value : '';

		// Pusty obraz lub plik bywa zapisany jako 0.
		return '0' === $text && in_array( $type, [ 'image', 'file' ], true ) ? '' : $text;
	}

	/**
	 * @param array<string,mixed> $leaves
	 * @param array<int,string>   $path
	 */
	private static function add_copy( array &$leaves, string $top_key, array $path, string $type, string $value, mixed $raw = null ): void {
		$leaves[ self::leaf_id( $top_key, $path ) ] = [
			'top_key' => $top_key,
			'path'    => $path,
			'type'    => $type,
			'value'   => $value,
			'copy'    => true,
			'raw'     => $raw,
		];
	}

	/**
	 * Definicje podpól wiersza repeatera albo layoutu flexible. Layoutów szukamy po
	 * `name`, bo tablica `layouts` jest w ACF indeksowana kluczem (`layout_…`),
	 * a w wierszu zapisana jest nazwa — odczyt po indeksie po cichu gubił wszystkie
	 * teksty z Flexible Content.
	 *
	 * @param array<string,mixed> $field
	 * @param array<string,mixed> $row
	 * @return array<int,array<string,mixed>>
	 */
	public static function row_sub_fields( array $field, array $row ): array {
		if ( 'flexible_content' !== ( $field['type'] ?? '' ) ) {
			return (array) ( $field['sub_fields'] ?? [] );
		}

		foreach ( (array) ( $field['layouts'] ?? [] ) as $layout ) {
			if ( is_array( $layout ) && ( $layout['name'] ?? null ) === ( $row['acf_fc_layout'] ?? '' ) ) {
				return (array) ( $layout['sub_fields'] ?? [] );
			}
		}

		return [];
	}

	/**
	 * Indeksuje listę pól podrzędnych zarówno po field key, jak i po nazwie —
	 * surowa wartość (load_value, bez formatowania) kontenerów (repeater, group,
	 * flexible, clone) w ACF jest kluczowana KLUCZEM pola, nie nazwą; dopiero
	 * format_value() zamienia klucze na nazwy. collect() woła get_field_objects()
	 * z $format_value = false, więc dopasowanie tylko po nazwie po cichu gubiło
	 * każde podpole kontenera.
	 *
	 * @param array<int,array<string,mixed>> $sub_fields
	 * @return array<string,array<string,mixed>>
	 */
	private static function index_sub_fields( array $sub_fields ): array {
		$indexed = [];
		foreach ( $sub_fields as $sub_field ) {
			if ( ! is_array( $sub_field ) || empty( $sub_field['name'] ) ) {
				continue; // tab, message itp. — bez nazwy, nic do dopasowania
			}
			if ( isset( $sub_field['key'] ) ) {
				$indexed[ $sub_field['key'] ] = $sub_field;
			}
			$indexed[ $sub_field['name'] ] = $sub_field;
		}
		return $indexed;
	}

	private static function leaf_id( string $top_key, array $path ): string {
		return $top_key . ( empty( $path ) ? '' : ':' . implode( '.', $path ) );
	}
}
