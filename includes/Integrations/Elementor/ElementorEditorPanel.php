<?php

namespace TapLang\Integrations\Elementor;

use TapLang\Admin\ChangesDiffRenderer;
use TapLang\Core\Loader;
use TapLang\Helpers\SecurityHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Panel „Zmiany w oryginale” w edytorze Elementora — dla tłumaczeń stron
 * zbudowanych w Elementorze. Tłumacz widzi tu (bez przechodzenia do edytora
 * WordPressa), że oryginał się zmienił, porównuje zmiany i tłumaczy wybrane pola.
 *
 * Modal z listą zmian (ten sam markup co w metaboksie tłumaczenia) otwiera się sam
 * po wejściu do edytora; potem otwiera go stały przycisk w rogu podglądu i sekcja
 * „TapLang” w Ustawieniach strony.
 *
 * Skrypty i style rejestrujemy w hookach `elementor/editor/*` — Elementor przed
 * nimi podmienia $wp_scripts/$wp_styles, więc wcześniejsze rejestracje giną.
 */
class ElementorEditorPanel {

	public const SECTION_ID = 'taplang_changes';

	/** Akcje żądań, w których Elementor buduje konfigurację edytora (strona edytora i jego AJAX). */
	private const EDITOR_ACTIONS = [ 'elementor', 'elementor_ajax' ];

	/** @var array<int,array<string,mixed>|null> post_id => dane panelu (liczenie diffów jest drogie) */
	private array $cache = [];

	public function register( Loader $loader ): void {
		$loader->add_action( 'elementor/editor/before_enqueue_scripts', $this, 'enqueue_scripts' );
		$loader->add_action( 'elementor/editor/after_enqueue_styles', $this, 'enqueue_styles' );
		$loader->add_action( 'elementor/editor/footer', $this, 'print_modal' );
		$loader->add_action( 'elementor/documents/register_controls', $this, 'register_controls' );
	}

	/**
	 * Dane panelu dla tłumaczenia albo null, gdy post nie jest tłumaczeniem strony
	 * z Elementora (oryginał, zwykła strona, brak źródła).
	 *
	 * @return array{postId:int,sourcePostId:int,sourceTitle:string,sourceEditUrl:string,rows:array<int,array{key:string,label:string,diff_html:string}>}|null
	 */
	public function panel_data( int $post_id ): ?array {
		if ( ! array_key_exists( $post_id, $this->cache ) ) {
			$this->cache[ $post_id ] = $this->build_panel_data( $post_id );
		}

		return $this->cache[ $post_id ];
	}

	public function enqueue_scripts(): void {
		$data = $this->panel_data( $this->editor_post_id() );
		if ( null === $data ) {
			return;
		}

		wp_register_script( 'taplang-translate-runner', TAPLANG_URL . 'assets/js/translate-runner.js', [], TAPLANG_VERSION, true );
		wp_enqueue_script(
			'taplang-elementor-changes',
			TAPLANG_URL . 'assets/js/elementor-changes.js',
			[ 'jquery', 'elementor-editor', 'taplang-translate-runner' ],
			self::asset_version( 'assets/js/elementor-changes.js' ),
			true
		);
		wp_localize_script( 'taplang-elementor-changes', 'tapLangElementor', $this->script_config( $data ) );
	}

	public function enqueue_styles(): void {
		if ( null === $this->panel_data( $this->editor_post_id() ) ) {
			return;
		}

		// Edytor Elementora nie ładuje stylów panelu WP — przyciski (`.wp-core-ui .button`)
		// i ikony bierzemy z rdzenia, a modal i listę zmian z naszego admin.css.
		wp_enqueue_style( 'dashicons' );
		wp_enqueue_style( 'buttons' );
		wp_enqueue_style( 'taplang-admin', TAPLANG_URL . 'assets/css/admin.css', [], TAPLANG_VERSION );
		wp_enqueue_style( 'taplang-elementor-editor', TAPLANG_URL . 'assets/css/elementor-editor.css', [ 'taplang-admin' ], self::asset_version( 'assets/css/elementor-editor.css' ) );
	}

	public function print_modal(): void {
		$data = $this->panel_data( $this->editor_post_id() );
		if ( null === $data ) {
			return;
		}

		$rows = $data['rows'];

		printf(
			'<div class="taplang-elementor-changes wp-core-ui" data-post-id="%1$d" data-source-post-id="%2$d">',
			(int) $data['postId'],
			(int) $data['sourcePostId']
		);
		require TAPLANG_DIR . 'templates/admin/partials/changes-modal.php';
		echo '</div>';
	}

	/**
	 * Sekcja „TapLang” w zakładce Ustawienia strony — stałe wejście do listy zmian,
	 * gdy toast po otwarciu edytora już zniknął.
	 *
	 * @param object $document \Elementor\Core\Base\Document
	 */
	public function register_controls( $document ): void {
		if ( ! is_object( $document ) || ! method_exists( $document, 'get_main_id' ) || ! method_exists( $document, 'start_controls_section' ) ) {
			return;
		}

		// Kit (Ustawienia witryny) też jest dokumentem z tą samą akcją.
		if ( method_exists( $document, 'get_name' ) && 'kit' === $document->get_name() ) {
			return;
		}

		// Kontrolki dokumentu rejestrują się także na froncie — tam nie liczymy diffów.
		if ( ! self::is_editor_request() ) {
			return;
		}

		$data = $this->panel_data( (int) $document->get_main_id() );
		if ( null === $data ) {
			return;
		}

		$document->start_controls_section(
			self::SECTION_ID,
			[
				'label' => __( 'TapLang – Translations', 'taplang' ),
				'tab'   => \Elementor\Controls_Manager::TAB_SETTINGS,
			]
		);
		$document->add_control(
			'taplang_changes_summary',
			[
				'type' => \Elementor\Controls_Manager::RAW_HTML,
				'raw'  => self::summary_html( $data ),
			]
		);
		$document->end_controls_section();
	}

	/**
	 * Treść sekcji w Ustawieniach strony. Elementor kompiluje `raw` jako szablon
	 * Underscore (`{{ }}`, `<# #>`), więc nawiasy klamrowe z tytułów zamieniamy na encje —
	 * tytuł oryginału z `{{` inaczej wykonałby się jako kod szablonu.
	 *
	 * @param array{rows:array<int,mixed>,sourceTitle:string,sourceEditUrl:string} $data
	 */
	public static function summary_html( array $data ): string {
		$count = count( $data['rows'] );

		if ( $count > 0 ) {
			$status = sprintf(
				'<p><strong>%1$s</strong><br>%2$s</p><button type="button" class="elementor-button e-primary taplang-el-open-changes">%3$s</button>',
				esc_html(
					sprintf(
						/* translators: %d: number of changed fields */
						_n( 'Changes in original (%d)', 'Changes in original (%d)', $count, 'taplang' ),
						$count
					)
				),
				esc_html__( 'View the differences and decide whether to translate them.', 'taplang' ),
				esc_html__( 'Show changes', 'taplang' )
			);
		} else {
			$status = '<p>' . esc_html__( 'Translation is up to date — the original has not changed since the last sync.', 'taplang' ) . '</p>';
		}

		$source = sprintf(
			/* translators: %s: title of the original page (link) */
			esc_html__( 'Original: %s', 'taplang' ),
			sprintf(
				'<a href="%1$s" target="_blank" rel="noopener">%2$s</a>',
				esc_url( $data['sourceEditUrl'] ),
				esc_html( $data['sourceTitle'] )
			)
		);

		$html = '<div class="taplang-el-summary" data-taplang-summary>' . $status . '<p class="taplang-el-summary__source">' . $source . '</p></div>';

		return str_replace( [ '{', '}' ], [ '&#123;', '&#125;' ], $html );
	}

	/**
	 * @param array{postId:int,sourcePostId:int,rows:array<int,array{key:string}>} $data
	 * @return array<string,mixed>
	 */
	private function script_config( array $data ): array {
		$count = count( $data['rows'] );

		return [
			'postId'       => $data['postId'],
			'sourcePostId' => $data['sourcePostId'],
			'keys'         => array_column( $data['rows'], 'key' ),
			'elements'     => (object) ( $data['elements'] ?? [] ),
			'route'        => 'taplang/v1' . ElementorRetranslate::ROUTE,
			'restUrl'      => rest_url(),
			'restNonce'    => wp_create_nonce( 'wp_rest' ),
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( 'taplang_clone' ),
			'chunkSize'    => (int) apply_filters( 'taplang_translate_chunk_size', 5 ),
			'sectionId'    => self::SECTION_ID,
			'i18n'         => [
				'toast'            => sprintf(
					/* translators: %d: number of changed fields */
					_n( 'The original has changed since this translation was last updated: %d field to update.', 'The original has changed since this translation was last updated: %d fields to update.', $count, 'taplang' ),
					$count
				),
				'badge'            => sprintf(
					/* translators: %d: number of changed fields */
					_n( 'Changes in original (%d)', 'Changes in original (%d)', $count, 'taplang' ),
					$count
				),
				'showChanges'      => __( 'Show changes', 'taplang' ),
				'upToDate'         => __( 'Translation is up to date — the original has not changed since the last sync.', 'taplang' ),
				'markedSynced'     => __( 'Marked as up to date.', 'taplang' ),
				/* translators: 1: number of translated fields, 2: total number of fields */
				'translatingCount' => __( 'Translating… %1$d of %2$d fields', 'taplang' ),
				/* translators: 1: number of saved fields, 2: total number of fields */
				'partialSaved'     => __( 'Translated and saved %1$d of %2$d fields. The rest remained on the changes list.', 'taplang' ),
				'reloadPage'       => __( 'Reload page', 'taplang' ),
				'translateError'   => __( 'TapLang: Translation error. Check the console.', 'taplang' ),
				'retranslate'      => __( 'Retranslate from original', 'taplang' ),
				'retranslating'    => __( 'Translating...', 'taplang' ),
				/* translators: %d: number of translated fields */
				'retranslated'     => __( 'Fields translated from the original: %d. Save the page to keep the change (Ctrl+Z undoes it).', 'taplang' ),
				'noTexts'          => __( 'This widget has no texts to translate in the original.', 'taplang' ),
			],
		];
	}

	/** @return array<string,mixed>|null */
	private function build_panel_data( int $post_id ): ?array {
		if ( $post_id <= 0 ) {
			return null;
		}

		$source_post_id = (int) get_post_meta( $post_id, '_taplang_source_post_id', true );
		if ( ! $source_post_id || ! ElementorFieldProvider::is_builder_post( $post_id ) ) {
			return null;
		}

		// Panel pokazuje tytuł, strukturę i teksty oryginału — tylko komuś, kto może go czytać.
		$source = get_post( $source_post_id );
		if ( ! $source || ! SecurityHelper::can_read_source( $post_id ) ) {
			return null;
		}

		// Widżety oryginału, które mają teksty do tłumaczenia — „Przetłumacz ponownie
		// z oryginału” jest dostępne tylko dla nich (id elementów tłumaczenia = oryginału).
		$provider = new ElementorFieldProvider();
		$tree     = ElementorDataWalker::decode( get_post_meta( $source_post_id, ElementorFieldProvider::DATA_META_KEY, true ) );
		$elements = [];
		foreach ( null !== $tree ? ElementorDataWalker::collect_meta( $tree, $provider->widget_fields() ) : [] as $location ) {
			if ( ! empty( $location['element'] ) ) {
				$elements[ $location['element'] ] = ( $elements[ $location['element'] ] ?? 0 ) + 1;
			}
		}

		return [
			'postId'        => $post_id,
			'sourcePostId'  => $source_post_id,
			'sourceTitle'   => (string) $source->post_title,
			'sourceEditUrl' => admin_url( 'post.php?post=' . $source_post_id . '&action=elementor' ),
			'rows'          => ChangesDiffRenderer::build( $post_id ),
			'elements'      => $elements,
		];
	}

	/**
	 * Wersja pliku z czasu modyfikacji — edytor Elementora jest otwierany wielokrotnie
	 * w tej samej przeglądarce, a sama wersja wtyczki zostawiałaby w cache stary skrypt.
	 */
	private static function asset_version( string $relative ): string {
		$mtime = @filemtime( TAPLANG_DIR . $relative ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- brak pliku = wersja wtyczki

		return TAPLANG_VERSION . ( $mtime ? '.' . $mtime : '' );
	}

	private function editor_post_id(): int {
		if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->editor ) ) {
			return 0;
		}

		return (int) \Elementor\Plugin::$instance->editor->get_post_id();
	}

	private static function is_editor_request(): bool {
		if ( ! is_admin() ) {
			return false;
		}

		$action = isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko wybór kontekstu, bez zapisu

		return in_array( $action, self::EDITOR_ACTIONS, true );
	}
}
