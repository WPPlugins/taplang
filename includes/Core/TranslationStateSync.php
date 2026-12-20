<?php

namespace TapLang\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Aktualizuje status tłumaczenia po edycji posta — wywoływane zarówno przy
 * standardowym zapisie (`post_updated`), jak i przez integracje, których wtyczka
 * zapisuje pola poza rdzeniowym zapisem posta (np. ACF na `acf/save_post`).
 */
class TranslationStateSync {

	private static int $suspended = 0;

	/**
	 * Wykonuje $callback z wyłączoną synchronizacją. Zapisy samego TapLanga
	 * (wp_update_post() w trakcie tłumaczenia) to nie „tłumacz zsynchronizował się
	 * ręcznie” — bez tego aktualizacja jednego pola robiłaby pełny snapshot i czyściła
	 * całą listę zmian. PostTranslator sam zapisuje właściwy snapshot po tłumaczeniu.
	 *
	 * @template T
	 * @param callable():T $callback
	 * @return T
	 */
	public static function suspended( callable $callback ): mixed {
		++self::$suspended;

		try {
			return $callback();
		} finally {
			--self::$suspended;
		}
	}

	public function sync( int $post_id ): void {
		if ( self::$suspended > 0 ) {
			return;
		}

		$relation_manager = new PostRelationManager();
		$tracker          = new SyncTracker();
		$source_post_id   = (int) get_post_meta( $post_id, '_taplang_source_post_id', true );

		if ( $source_post_id ) {
			/**
			 * Czy zapis tłumaczenia oznacza je jako zsynchronizowane z oryginałem
			 * (pełny snapshot, lista zmian znika). Integracja może to wyłączyć — np.
			 * Elementor, gdzie zapis to często drobna poprawka, a listę zmian czyszczą
			 * dopiero jawne akcje panelu („Przetłumacz zaznaczone”, „Zostaw jak jest”).
			 *
			 * @param bool $sync    domyślnie true
			 * @param int  $post_id tłumaczenie
			 */
			if ( ! apply_filters( 'taplang_sync_translation_on_save', true, $post_id ) ) {
				update_post_meta( $post_id, '_taplang_translation_status', $tracker->is_outdated( $post_id ) ? 'needs_update' : 'translated' );
				return;
			}

			// Edytowany post jest tłumaczeniem — uznajemy, że tłumacz zsynchronizował się z oryginałem.
			$tracker->snapshot( $post_id, $source_post_id );
			update_post_meta( $post_id, '_taplang_translation_status', 'translated' );
			return;
		}

		// Edytowany post może być oryginałem — sprawdź, które jego tłumaczenia realnie się rozjechały.
		foreach ( $relation_manager->get_all_translations( $post_id ) as $translation_id ) {
			$translation_id = (int) $translation_id;
			if ( $translation_id === $post_id ) {
				continue;
			}
			if ( $tracker->is_outdated( $translation_id ) ) {
				update_post_meta( $translation_id, '_taplang_translation_status', 'needs_update' );
			}
		}
	}
}
