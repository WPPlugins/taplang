<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Core\SyncTracker;
use TapLang\Frontend\QueryLanguageScope;
use TapLang\Helpers\LanguageHelper;

defined( 'ABSPATH' ) || exit;

class PostListColumns {

	private PostRelationManager $relation_manager;
	private SyncTracker $sync_tracker;

	public function __construct( private readonly LanguageManager $language_manager ) {
		$this->relation_manager = new PostRelationManager();
		$this->sync_tracker     = new SyncTracker();
	}

	/** @param array<string,string> $columns
	 *  @return array<string,string> */
	public function render_language_filter( string $post_type ): void {
		// Obiekty tłumaczone w miejscu nie mają języka — filtr po języku nic by nie znalazł.
		if ( LanguageHelper::is_inplace_post_type( $post_type ) ) {
			return;
		}

		$languages = $this->language_manager->get_languages();
		if ( empty( $languages ) ) {
			return;
		}
		$current = sanitize_key( $_GET['taplang_lang_filter'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		echo '<select name="taplang_lang_filter">';
		echo '<option value="">' . esc_html__( 'All languages', 'taplang' ) . '</option>';
		foreach ( $languages as $code => $language ) {
			printf(
				'<option value="%s"%s>%s (%s)</option>',
				esc_attr( $code ),
				selected( $code, $current, false ),
				esc_html( $language->native_name ),
				esc_html( strtoupper( $code ) )
			);
		}
		echo '</select>';

		$outdated_checked = ! empty( $_GET['taplang_outdated'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		printf(
			'<label style="margin:0 8px;vertical-align:middle;"><input type="checkbox" name="taplang_outdated" value="1"%s> %s</label>',
			checked( $outdated_checked, true, false ),
			esc_html__( 'Needs update only', 'taplang' )
		);
	}

	public function filter_admin_query_by_language( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() ) {
			return;
		}

		$post_type = $query->get( 'post_type' );
		if ( is_string( $post_type ) && LanguageHelper::is_inplace_post_type( $post_type ) ) {
			return;
		}

		$meta_query = (array) $query->get( 'meta_query' );

		$lang = sanitize_key( $_GET['taplang_lang_filter'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $lang ) {
			// Wpis bez przypisanego języka (nigdy nietłumaczony) to treść w języku domyślnym —
			// bez niego filtr chował właśnie to, co czeka na pierwsze tłumaczenie.
			$meta_query[] = (string) get_option( 'taplang_default_language', '' ) === $lang
				? QueryLanguageScope::meta_clause( $lang )
				: [
					'key'     => '_taplang_language_code',
					'value'   => $lang,
					'compare' => '=',
				];
		}

		if ( ! empty( $_GET['taplang_outdated'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$meta_query[] = [
				'key'     => '_taplang_translation_status',
				'value'   => 'needs_update',
				'compare' => '=',
			];
		}

		if ( ! empty( $meta_query ) ) {
			$query->set( 'meta_query', $meta_query ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}
	}

	public function add_columns( array $columns ): array {
		return LanguageBadges::insert_column( $columns, 'taplang_translations', __( 'Translations', 'taplang' ) );
	}

	public function render_column( string $column, int $post_id ): void {
		if ( 'taplang_translations' !== $column ) {
			return;
		}

		$languages = $this->language_manager->get_languages();
		if ( empty( $languages ) ) {
			echo '<span class="taplang-not-configured">' . esc_html__( 'Configure languages', 'taplang' ) . '</span>';
			return;
		}

		$translations = $this->relation_manager->get_all_translations( $post_id );
		$post_lang    = $this->relation_manager->get_post_language( $post_id );
		$default_lang = (string) get_option( 'taplang_default_language', '' );

		// Brakujące tłumaczenie zawsze powstaje z oryginału grupy, nie z innego tłumaczenia.
		$source_id = $translations[ $default_lang ] ?? 0;
		$source_id = $source_id && get_post( $source_id ) ? (int) $source_id : $post_id;

		// Kolumna pokazuje stan całej grupy — ten sam w każdym jej wierszu;
		// język bieżącego wiersza ma obwódkę. Oryginał (język domyślny) idzie pierwszy.
		$items = [];
		if ( isset( $languages[ $default_lang ] ) ) {
			$items[] = $this->source_item( $default_lang, $languages[ $default_lang ]->native_name, (int) ( $translations[ $default_lang ] ?? 0 ), $post_id, $post_lang );
		}

		foreach ( $languages as $code => $language ) {
			if ( $code === $default_lang ) {
				continue;
			}

			$items[] = $this->item( (string) $code, $language->native_name, $translations[ $code ] ?? 0, $code === $post_lang, $source_id );
		}

		echo wp_kses_post( LanguageBadges::render( $items ) );
	}

	/** @return array<string,mixed> */
	private function source_item( string $code, string $lang_name, int $source_id, int $post_id, ?string $post_lang ): array {
		$source = $source_id ? get_post( $source_id ) : null;

		// Wpis w języku domyślnym bez żadnych tłumaczeń nie ma jeszcze wiersza w tabeli relacji,
		// a wpis bez przypisanego języka traktujemy jak oryginał.
		$is_self = $source_id === $post_id || ( ! $source_id && ( ! $post_lang || $post_lang === $code ) );

		if ( $is_self && ! $source instanceof \WP_Post ) {
			$source = get_post( $post_id );
		}

		if ( ! $source instanceof \WP_Post || 'trash' === $source->post_status ) {
			return [
				'code'   => $code,
				'status' => TranslationStatus::MISSING,
				/* translators: %s: language name */
				'title'  => sprintf( __( 'Create translation: %s', 'taplang' ), $lang_name ),
				'create' => [
					'kind'      => 'post',
					'id'        => $post_id,
					'lang_name' => $lang_name,
				],
			];
		}

		return [
			'code'   => $code,
			'status' => TranslationStatus::SOURCE,
			'title'  => $lang_name . ': ' . TranslationStatus::label( TranslationStatus::SOURCE ),
			'url'    => LanguageHelper::get_edit_url( $source->ID ),
			'self'   => $is_self,
		];
	}

	/** @return array<string,mixed> */
	private function item( string $code, string $lang_name, int $translation_id, bool $is_self, int $source_id ): array {
		$t_post = $translation_id ? get_post( $translation_id ) : null;

		if ( ! $t_post instanceof \WP_Post || 'trash' === $t_post->post_status ) {
			return [
				'code'   => $code,
				'status' => TranslationStatus::MISSING,
				/* translators: %s: language name */
				'title'  => sprintf( __( 'Create translation: %s', 'taplang' ), $lang_name ),
				'create' => [
					'kind'      => 'post',
					'id'        => $source_id,
					'lang_name' => $lang_name,
				],
			];
		}

		// Wpis w języku dodatkowym bez oryginału (napisany od razu w tym języku) — nie ma czego porównywać.
		$is_translation = (bool) get_post_meta( $t_post->ID, '_taplang_source_post_id', true );
		$changed        = $is_translation ? count( $this->sync_tracker->get_changed_fields( $t_post->ID ) ) : 0;
		$status         = TranslationStatus::for_clone(
			true,
			$is_translation ? (string) get_post_meta( $t_post->ID, '_taplang_translation_status', true ) : '',
			$changed
		);

		if ( TranslationStatus::OUTDATED === $status ) {
			$label = sprintf(
				/* translators: %d: number of changed fields */
				_n( 'Original changed (%d field)', 'Original changed (%d fields)', $changed, 'taplang' ),
				$changed
			);
		} elseif ( TranslationStatus::PARTIAL === $status ) {
			$label = __( 'Not translated yet', 'taplang' );
		} elseif ( ! $is_translation ) {
			$label = __( 'Original', 'taplang' );
		} else {
			$label = TranslationStatus::label( $status );
		}

		$is_draft = 'publish' !== $t_post->post_status;
		if ( $is_draft ) {
			$label .= ' · ' . __( 'To publish', 'taplang' );
		}

		return [
			'code'   => $code,
			'status' => $status,
			'title'  => $lang_name . ': ' . $label,
			'url'    => LanguageHelper::get_edit_url( $t_post->ID ),
			'self'   => $is_self,
			'draft'  => $is_draft,
		];
	}
}
