<?php

namespace TapLang\CLI;

use TapLang\Core\ContentCloner;
use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;
use TapLang\Core\TranslationQueue;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	return;
}

/**
 * Zarządzaj tłumaczeniami TapLang z linii poleceń.
 *
 * ## EXAMPLES
 *
 *     wp taplang languages list
 *     wp taplang translate post 123 --lang=en
 *     wp taplang clone post 123 --lang=en --auto-translate
 *     wp taplang status post 123
 */
class TapLangCommand {

	private LanguageManager $language_manager;

	public function __construct() {
		$this->language_manager = new LanguageManager();
	}

	/**
	 * Wyświetla listę aktywnych języków.
	 *
	 * ## EXAMPLES
	 *
	 *     wp taplang languages list
	 *
	 * @subcommand languages list
	 */
	public function languages_list(): void {
		$languages = $this->language_manager->get_languages();
		$default   = get_option( 'taplang_default_language', '' );

		$rows = [];
		foreach ( $languages as $code => $lang ) {
			$rows[] = [
				'code'        => $code,
				'name'        => $lang->native_name,
				'locale'      => $lang->locale,
				'default'     => $code === $default ? 'yes' : 'no',
				'url_slug'    => $lang->url_slug,
			];
		}

		\WP_CLI\Utils\format_items( 'table', $rows, [ 'code', 'name', 'locale', 'default', 'url_slug' ] );
	}

	/**
	 * Klonuje post do nowego języka.
	 *
	 * ## OPTIONS
	 *
	 * <post_id>
	 * : ID postu do sklonowania.
	 *
	 * --lang=<lang>
	 * : Kod języka docelowego (np. en, de).
	 *
	 * [--auto-translate]
	 * : Czy automatycznie tłumaczyć przez API.
	 *
	 * ## EXAMPLES
	 *
	 *     wp taplang clone 123 --lang=en --auto-translate
	 *
	 * @subcommand clone
	 */
	public function clone_post( array $args, array $assoc_args ): void {
		$post_id       = (int) ( $args[0] ?? 0 );
		$target_lang   = sanitize_key( $assoc_args['lang'] ?? '' );
		$auto_translate = isset( $assoc_args['auto-translate'] );

		if ( ! $post_id || ! $target_lang ) {
			\WP_CLI::error( 'Wymagane: post_id i --lang=<lang>' );
		}

		$cloner      = new ContentCloner( new PostRelationManager(), new TranslationService() );
		$new_post_id = $cloner->clone_post( $post_id, $target_lang, $auto_translate );

		if ( is_wp_error( $new_post_id ) ) {
			\WP_CLI::error( $new_post_id->get_error_message() );
		}

		\WP_CLI::success( "Utworzono tłumaczenie (ID: {$new_post_id}) dla języka '{$target_lang}'." );
	}

	/**
	 * Wyświetla status tłumaczeń dla postu.
	 *
	 * ## EXAMPLES
	 *
	 *     wp taplang status 123
	 *
	 * @subcommand status
	 */
	public function status( array $args ): void {
		$post_id = (int) ( $args[0] ?? 0 );
		if ( ! $post_id ) {
			\WP_CLI::error( 'Podaj ID postu.' );
		}

		$manager      = new PostRelationManager();
		$translations = $manager->get_all_translations( $post_id );

		if ( empty( $translations ) ) {
			\WP_CLI::warning( 'Brak tłumaczeń dla tego postu.' );
			return;
		}

		$rows = [];
		foreach ( $translations as $lang => $t_id ) {
			$rows[] = [
				'lang'   => $lang,
				'post_id' => $t_id,
				'status' => get_post_status( $t_id ),
				'trans_status' => get_post_meta( $t_id, '_taplang_translation_status', true ) ?: 'unknown',
			];
		}

		\WP_CLI\Utils\format_items( 'table', $rows, [ 'lang', 'post_id', 'status', 'trans_status' ] );
	}

	/**
	 * Kolejkuje masowe tłumaczenie całej witryny na wskazane języki.
	 *
	 * ## OPTIONS
	 *
	 * --lang=<lang>
	 * : Kod języka docelowego (można podać kilka po przecinku, np. en,de).
	 *
	 * [--post-type=<post-type>]
	 * : Typy treści (domyślnie: post,page).
	 *
	 * [--taxonomies=<taxonomies>]
	 * : Taksonomie do przetłumaczenia (np. category,post_tag).
	 *
	 * [--menus=<menus>]
	 * : ID menu nawigacyjnych do przetłumaczenia, po przecinku.
	 *
	 * [--process]
	 * : Od razu przetwórz zakolejkowane zadania (wielokrotnie, aż kolejka będzie pusta lub padnie limit API).
	 *
	 * ## EXAMPLES
	 *
	 *     wp taplang bulk --lang=en,de --post-type=page --taxonomies=category --menus=2,5 --process
	 *
	 * @subcommand bulk
	 */
	public function bulk( array $args, array $assoc_args ): void {
		$langs      = array_filter( array_map( 'sanitize_key', explode( ',', (string) ( $assoc_args['lang'] ?? '' ) ) ) );
		$post_types = array_filter( array_map( 'sanitize_key', explode( ',', (string) ( $assoc_args['post-type'] ?? '' ) ) ) );
		$taxonomies = array_filter( array_map( 'sanitize_key', explode( ',', (string) ( $assoc_args['taxonomies'] ?? '' ) ) ) );
		$menu_ids   = array_filter( array_map( 'absint', explode( ',', (string) ( $assoc_args['menus'] ?? '' ) ) ) );

		if ( empty( $langs ) ) {
			\WP_CLI::error( 'Wymagane: --lang=<lang>' );
		}

		$queue  = new TranslationQueue();
		$result = $queue->enqueue_all( $langs, $post_types, true, $taxonomies, $menu_ids );

		\WP_CLI::success( sprintf( 'Dodano %d zadań do kolejki (batch: %s).', $result['queued'], $result['batch_id'] ) );

		if ( isset( $assoc_args['process'] ) ) {
			$this->drain_queue( $queue );
		}
	}

	/**
	 * Przetwarza kolejkę tłumaczeń.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<limit>]
	 * : Ile zadań przetworzyć na partię (domyślnie 50, przetwarzane aż kolejka będzie pusta lub padnie limit API).
	 *
	 * ## EXAMPLES
	 *
	 *     wp taplang queue process --limit=50
	 *
	 * @subcommand queue process
	 */
	public function queue_process( array $args, array $assoc_args ): void {
		$limit = (int) ( $assoc_args['limit'] ?? 50 );
		$this->drain_queue( new TranslationQueue(), $limit );
	}

	/**
	 * Skanuje aktywny motyw w poszukiwaniu stringów do tłumaczenia.
	 *
	 * ## EXAMPLES
	 *
	 *     wp taplang strings scan
	 *
	 * @subcommand strings scan
	 */
	public function strings_scan(): void {
		$stats = ( new \TapLang\Strings\StringScanner() )->scan_theme();

		\WP_CLI::success( sprintf( 'Znaleziono %d unikalnych stringów.', $stats['found'] ) );
	}

	/**
	 * Tłumaczy automatycznie nieprzetłumaczone stringi.
	 *
	 * ## OPTIONS
	 *
	 * --lang=<lang>
	 * : Kod języka docelowego.
	 *
	 * [--limit=<limit>]
	 * : Ile stringów przetłumaczyć (domyślnie 50). Uważaj na dzienny limit API.
	 *
	 * ## EXAMPLES
	 *
	 *     wp taplang strings translate --lang=en --limit=20
	 *
	 * @subcommand strings translate
	 */
	public function strings_translate( array $args, array $assoc_args ): void {
		$lang  = sanitize_key( $assoc_args['lang'] ?? '' );
		$limit = max( 1, (int) ( $assoc_args['limit'] ?? 50 ) );

		if ( '' === $lang || null === $this->language_manager->get_language( $lang ) ) {
			\WP_CLI::error( 'Wymagane: --lang=<kod aktywnego języka>' );
		}

		$result = \TapLang\Database\StringsTable::search(
			$lang,
			[
				'only_untranslated' => true,
				'per_page'          => $limit,
			]
		);

		if ( empty( $result['items'] ) ) {
			\WP_CLI::success( 'Brak nieprzetłumaczonych stringów.' );
			return;
		}

		$translator = new \TapLang\Strings\StringAutoTranslator();
		$done       = 0;
		$failed     = 0;

		$progress = \WP_CLI\Utils\make_progress_bar( 'Tłumaczenie', count( $result['items'] ) );

		foreach ( $result['items'] as $item ) {
			$outcome = $translator->translate_hash( (string) $item['string_hash'], $lang );

			if ( $outcome['ok'] ) {
				++$done;
			} else {
				++$failed;
				\WP_CLI::debug( sprintf( '%s → %s', (string) $item['source_text'], $outcome['message'] ) );
			}

			$progress->tick();
		}

		$progress->finish();

		\WP_CLI::success( sprintf( 'Przetłumaczono: %d, nieudane: %d.', $done, $failed ) );
	}

	private function drain_queue( TranslationQueue $queue, int $limit = 10 ): void {
		do {
			$result = $queue->process_batch( $limit );
			\WP_CLI::log( sprintf( 'Przetworzono: %d (sukces: %d, błąd: %d)', $result['processed'], $result['done'], $result['failed'] ) );

			if ( 'api_limit' === $result['stopped_reason'] ) {
				\WP_CLI::warning( 'Osiągnięto dzienny limit API MyMemory — pozostałe zadania zostają w kolejce (pending).' );
				return;
			}
		} while ( $result['processed'] > 0 );

		\WP_CLI::success( 'Kolejka przetworzona.' );
	}
}

\WP_CLI::add_command( 'taplang', 'TapLang\\CLI\\TapLangCommand' );
