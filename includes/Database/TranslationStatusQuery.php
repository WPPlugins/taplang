<?php

namespace TapLang\Database;

defined( 'ABSPATH' ) || exit;

/**
 * Jedno zapytanie zbierające wszystko, czego potrzebuje przegląd statusu tłumaczeń:
 * oryginały włączonych typów treści razem z ich tłumaczeniami w aktywnych językach
 * i statusem synchronizacji każdego tłumaczenia. Klasyfikacja wierszy żyje
 * w Core\TranslationStatusMatrix.
 */
class TranslationStatusQuery {

	/**
	 * Oryginał = post bez `_taplang_source_post_id`, w języku domyślnym albo bez
	 * przypisanego języka (ten sam zbiór, który kolejkuje masowe tłumaczenie).
	 * Oryginał bez żadnej relacji daje jeden wiersz z NULL-ami w kolumnach
	 * tłumaczenia; tłumaczenia w nieaktywnych językach odpadają już w JOIN-ie.
	 * Status synchronizacji pochodzi z podzapytania, więc zdublowane wiersze meta
	 * nie mnożą wyniku.
	 *
	 * @param string[] $post_types
	 * @param string[] $source_statuses
	 * @param string[] $target_langs
	 * @return array<int,array<string,mixed>>
	 */
	public static function fetch_rows( array $post_types, array $source_statuses, array $target_langs, string $default_lang ): array {
		global $wpdb;

		if ( empty( $post_types ) || empty( $source_statuses ) || empty( $target_langs ) ) {
			return [];
		}

		$relations = PostRelationsTable::table_name();
		$in        = static fn( array $values ): string => implode( ', ', array_fill( 0, count( $values ), '%s' ) );

		// $sql to wyłącznie literały i placeholdery %i/%s (listy IN budowane z samych '%s') —
		// realne wartości trafiają do $wpdb->prepare() przez $params, w tej samej kolejności.
		$sql = 'SELECT s.ID AS source_id, s.post_type, s.post_status AS source_status,'
			. ' s.post_modified_gmt AS source_modified, s.post_modified AS source_modified_local,'
			. ' rt.id AS rel_id, rt.language_code AS lang,'
			. ' t.ID AS translation_id, t.post_status AS translation_status,'
			. ' t.post_modified_gmt AS translation_modified, t.post_modified AS translation_modified_local,'
			. ' ( SELECT tm.meta_value FROM %i tm WHERE tm.post_id = t.ID AND tm.meta_key = %s LIMIT 1 ) AS sync_status'
			. ' FROM %i s'
			. ' LEFT JOIN %i rs ON rs.post_id = s.ID'
			. ' LEFT JOIN %i rt ON rt.group_id = rs.group_id AND rt.post_id <> s.ID AND rt.language_code IN (' . $in( $target_langs ) . ')'
			. ' LEFT JOIN %i t ON t.ID = rt.post_id'
			. ' WHERE s.post_type IN (' . $in( $post_types ) . ')'
			. ' AND s.post_status IN (' . $in( $source_statuses ) . ')'
			. " AND NOT EXISTS ( SELECT 1 FROM %i ms WHERE ms.post_id = s.ID AND ms.meta_key = %s AND ms.meta_value NOT IN ('', '0') )"
			. " AND NOT EXISTS ( SELECT 1 FROM %i ml WHERE ml.post_id = s.ID AND ml.meta_key = %s AND ml.meta_value NOT IN ('', %s) )"
			. ' ORDER BY s.ID ASC, rt.id ASC';

		$params = array_merge(
			[ $wpdb->postmeta, '_taplang_translation_status', $wpdb->posts, $relations, $relations ],
			array_values( $target_langs ),
			[ $wpdb->posts ],
			array_values( $post_types ),
			array_values( $source_statuses ),
			[ $wpdb->postmeta, '_taplang_source_post_id', $wpdb->postmeta, '_taplang_language_code', $default_lang ]
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $sql niesie wyłącznie placeholdery, prepare() dostaje pełny szablon + komplet $params
		return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ) ?: [];
	}
}
