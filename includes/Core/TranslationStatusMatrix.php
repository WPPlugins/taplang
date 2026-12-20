<?php

namespace TapLang\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Czysta logika przeglądu statusu tłumaczeń: z surowych wierszy zapytania
 * (oryginał × relacja tłumaczenia) buduje po jednej komórce na parę
 * oryginał × język docelowy, z jednym stanem, plus agregaty dla kafelków
 * i tabeli języków. Bez wywołań WordPressa — testowalna bez bazy.
 */
final class TranslationStatusMatrix {

	public const MISSING      = 'missing';
	public const UNTRANSLATED = 'untranslated';
	public const OUTDATED     = 'outdated';
	public const UNPUBLISHED  = 'unpublished';
	public const DONE         = 'done';

	/** Stany w kolejności priorytetu (i wyświetlania). */
	public const STATES = [ self::MISSING, self::UNTRANSLATED, self::OUTDATED, self::UNPUBLISHED, self::DONE ];

	/** Widok „do zrobienia” = wszystko poza DONE. */
	public const VIEW_TODO = 'todo';

	/** Widok „do przetłumaczenia” = brak tłumaczenia + nieprzetłumaczona kopia. */
	public const VIEW_TRANSLATE = 'translate';

	/** Widoki listy (i kafelków) — każdy poza „do zrobienia” to jedna kategoria pracy. */
	public const VIEWS = [ self::VIEW_TODO, self::VIEW_TRANSLATE, self::OUTDATED, self::UNPUBLISHED, self::DONE ];

	/**
	 * @param array<int,array<string,mixed>> $rows               wiersze z TranslationStatusQuery::fetch_rows()
	 * @param string[]                       $target_langs       aktywne języki poza domyślnym, w kolejności wyświetlania
	 * @param string[]                       $non_viewable_types typy treści bez publicznego widoku — ich publikacja nie ma znaczenia
	 * @return array{
	 *     sources_total:int,
	 *     sources_complete:int,
	 *     totals:array<string,int>,
	 *     per_language:array<string,array<string,int>>,
	 *     cells:array<int,array{source_id:int,type:string,lang:string,translation_id:int,translation_status:string,state:string,ts:int}>
	 * }
	 */
	public static function build( array $rows, array $target_langs, array $non_viewable_types = [] ): array {
		$empty_counts = array_fill_keys( self::STATES, 0 );

		$result = [
			'sources_total'    => 0,
			'sources_complete' => 0,
			'totals'           => $empty_counts,
			'per_language'     => array_fill_keys( $target_langs, $empty_counts ),
			'cells'            => [],
		];

		if ( empty( $target_langs ) ) {
			return $result;
		}

		$sources = [];
		foreach ( $rows as $row ) {
			$source_id = (int) $row['source_id'];

			if ( ! isset( $sources[ $source_id ] ) ) {
				$sources[ $source_id ] = [
					'type'       => (string) $row['post_type'],
					'status'     => (string) $row['source_status'],
					'ts'         => self::gmt_to_timestamp( $row['source_modified'] ?? null ),
					'candidates' => [],
				];
			}

			$lang = (string) ( $row['lang'] ?? '' );
			if ( null === ( $row['rel_id'] ?? null ) || ! in_array( $lang, $target_langs, true ) ) {
				continue;
			}

			$sources[ $source_id ]['candidates'][ $lang ][] = $row;
		}

		foreach ( $sources as $source_id => $source ) {
			$publication_matters = ! in_array( $source['type'], $non_viewable_types, true );
			$complete            = true;

			foreach ( $target_langs as $lang ) {
				$winner = self::pick_winner( $source['candidates'][ $lang ] ?? [] );
				$state  = self::classify( $winner, $source['status'], $publication_matters );

				$ts = in_array( $state, [ self::MISSING, self::OUTDATED ], true )
					? $source['ts']
					: self::gmt_to_timestamp( $winner['translation_modified'] ?? null );

				$result['cells'][] = [
					'source_id'          => $source_id,
					'type'               => $source['type'],
					'lang'               => $lang,
					'translation_id'     => self::MISSING === $state ? 0 : (int) $winner['translation_id'],
					'translation_status' => self::MISSING === $state ? '' : (string) $winner['translation_status'],
					'state'              => $state,
					'ts'                 => $ts,
				];

				++$result['totals'][ $state ];
				++$result['per_language'][ $lang ][ $state ];

				if ( self::DONE !== $state ) {
					$complete = false;
				}
			}

			++$result['sources_total'];
			if ( $complete ) {
				++$result['sources_complete'];
			}
		}

		return $result;
	}

	/**
	 * Wiersz relacji, który reszta wtyczki uznaje za tłumaczenie w danym języku.
	 * PostRelationManager::get_all_translations() buduje mapę język → post z wierszy
	 * grupy bez sortowania, więc przy duplikatach wygrywa ostatni (najwyższe id) —
	 * niezależnie od tego, czy jego post jeszcze istnieje. Tu musi być tak samo,
	 * inaczej „Brak” w przeglądzie nie zgadzałby się z tym, czy klonowanie zadziała.
	 *
	 * @param array<int,array<string,mixed>> $candidates
	 * @return array<string,mixed>|null
	 */
	public static function pick_winner( array $candidates ): ?array {
		$winner = null;
		foreach ( $candidates as $candidate ) {
			if ( null === $winner || (int) $candidate['rel_id'] > (int) $winner['rel_id'] ) {
				$winner = $candidate;
			}
		}
		return $winner;
	}

	/** @param array<string,mixed>|null $winner */
	public static function classify( ?array $winner, string $source_status, bool $publication_matters ): string {
		$translation_status = (string) ( $winner['translation_status'] ?? '' );

		if ( null === $winner || empty( $winner['translation_id'] ) || '' === $translation_status || 'trash' === $translation_status ) {
			return self::MISSING;
		}

		$sync_status = (string) ( $winner['sync_status'] ?? '' );

		if ( 'needs_update' === $sync_status ) {
			return self::OUTDATED;
		}

		// 'draft' (klon bez tłumaczenia maszynowego), pusta lub nieznana wartość —
		// tak samo traktuje je metabox tłumaczeń.
		if ( 'translated' !== $sync_status ) {
			return self::UNTRANSLATED;
		}

		if ( $publication_matters && ! self::is_live( $translation_status, $source_status ) ) {
			return self::UNPUBLISHED;
		}

		return self::DONE;
	}

	/**
	 * Tłumaczenie jest „na żywo”, gdy jest opublikowane albo ma ten sam status co
	 * oryginał (zaplanowane razem z zaplanowanym, prywatne razem z prywatnym).
	 */
	public static function is_live( string $translation_status, string $source_status ): bool {
		return 'publish' === $translation_status || $translation_status === $source_status;
	}

	/**
	 * Lista wierszy do wyświetlenia: filtr języka/typu, widok (jeden z VIEWS),
	 * sortowanie od najnowszych i paginacja. Liczniki widoków uwzględniają filtry
	 * języka i typu, żeby zgadzały się z tym, co pokaże kliknięcie.
	 *
	 * @param array<int,array<string,mixed>> $cells
	 * @return array{items:array<int,array<string,mixed>>,total:int,page:int,pages:int,view_counts:array<string,int>}
	 */
	public static function items( array $cells, string $view, string $lang = '', string $type = '', int $page = 1, int $per_page = 20 ): array {
		$filtered = array_values(
			array_filter(
				$cells,
				static fn( array $cell ): bool => ( '' === $lang || $cell['lang'] === $lang ) && ( '' === $type || $cell['type'] === $type )
			)
		);

		$view_counts = array_fill_keys( self::VIEWS, 0 );
		foreach ( $filtered as $cell ) {
			foreach ( self::VIEWS as $counted_view ) {
				if ( self::in_view( $cell['state'], $counted_view ) ) {
					++$view_counts[ $counted_view ];
				}
			}
		}

		$in_view = array_values(
			array_filter( $filtered, static fn( array $cell ): bool => self::in_view( $cell['state'], $view ) )
		);

		// usort jest stabilny (PHP 8) — komórki jednego oryginału zostają w kolejności języków.
		usort(
			$in_view,
			static fn( array $a, array $b ): int => [ $b['ts'], $b['source_id'] ] <=> [ $a['ts'], $a['source_id'] ]
		);

		$per_page = max( 1, $per_page );
		$total    = count( $in_view );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		$page     = min( max( 1, $page ), $pages );

		return [
			'items'       => array_slice( $in_view, ( $page - 1 ) * $per_page, $per_page ),
			'total'       => $total,
			'page'        => $page,
			'pages'       => $pages,
			'view_counts' => $view_counts,
		];
	}

	public static function in_view( string $state, string $view ): bool {
		return match ( $view ) {
			self::VIEW_TODO      => self::DONE !== $state,
			self::VIEW_TRANSLATE => self::MISSING === $state || self::UNTRANSLATED === $state,
			default              => $state === $view,
		};
	}

	/**
	 * Uzupełnia brakujące daty GMT z dat lokalnych. Nowo wstawiony szkic (np. świeży
	 * klon tłumaczenia) ma w WordPressie post_modified_gmt = '0000-00-00 00:00:00'
	 * aż do pierwszej aktualizacji — bez tego wiersz nie miałby żadnej daty.
	 *
	 * @param array<int,array<string,mixed>> $rows
	 * @param callable(string):string        $local_to_gmt np. get_gmt_from_date()
	 * @return array<int,array<string,mixed>>
	 */
	public static function fill_missing_gmt( array $rows, callable $local_to_gmt ): array {
		foreach ( $rows as &$row ) {
			foreach ( [ 'source_modified', 'translation_modified' ] as $field ) {
				$local = (string) ( $row[ $field . '_local' ] ?? '' );
				if ( 0 === self::gmt_to_timestamp( $row[ $field ] ?? null ) && 0 !== self::gmt_to_timestamp( $local ) ) {
					$row[ $field ] = (string) $local_to_gmt( $local );
				}
			}
		}
		unset( $row );

		return $rows;
	}

	/** Zaokrąglenie w dół — 99,6% nie może wyglądać jak komplet. */
	public static function percent( int $done, int $total ): int {
		return $total > 0 ? (int) floor( $done * 100 / $total ) : 0;
	}

	public static function gmt_to_timestamp( ?string $gmt ): int {
		if ( null === $gmt || '' === $gmt || str_starts_with( $gmt, '0000-00-00' ) ) {
			return 0;
		}
		$ts = strtotime( $gmt . ' UTC' );
		return false === $ts ? 0 : $ts;
	}
}
