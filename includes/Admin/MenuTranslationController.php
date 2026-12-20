<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Core\MenuCloner;
use TapLang\Core\PostRelationManager;
use TapLang\Core\TaxonomyRelationManager;
use TapLang\Translation\MenuItemTranslator;
use TapLang\Translation\TranslationService;

defined( 'ABSPATH' ) || exit;

class MenuTranslationController {

	private TaxonomyRelationManager $relation_manager;

	public function __construct( private readonly LanguageManager $language_manager ) {
		$this->relation_manager = new TaxonomyRelationManager();
	}

	/** Panel TapLang na ekranie Wygląd → Menu (nav-menus.php). */
	public function render_menu_panel(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;

		if ( ! $screen || 'nav-menus' !== $screen->id || ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$menu_id = $this->get_current_menu_id();
		if ( ! $menu_id ) {
			return;
		}

		$menu = wp_get_nav_menu_object( $menu_id );
		if ( ! $menu instanceof \WP_Term ) {
			return;
		}

		$languages    = $this->language_manager->get_languages();
		$translations = $this->relation_manager->get_all_translations( $menu_id );
		$default_lang = (string) get_option( 'taplang_default_language', '' );
		$menu_lang    = $this->relation_manager->get_term_language( $menu_id ) ?: $default_lang;

		// Menu w języku domyślnym jest źródłem tłumaczeń — nie oferujemy dla niego MT.
		$has_source = $menu_lang !== $default_lang
			&& null !== $this->find_source_menu( $menu_id, (string) $menu_lang );

		require TAPLANG_DIR . 'templates/admin/menu/menu-translations.php';
	}

	/**
	 * Przycisk tłumaczenia etykiety przy każdej pozycji menu (WP 5.4+).
	 *
	 * @param mixed $args Walker przekazuje tu raz obiekt, raz tablicę — bez typowania.
	 */
	public function render_item_field( int $item_id, object $item, int $depth, $args = null ): void {
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$menu_id = $this->get_current_menu_id();
		if ( ! $menu_id ) {
			return;
		}

		$default_lang = (string) get_option( 'taplang_default_language', '' );
		$menu_lang    = $this->relation_manager->get_term_language( $menu_id ) ?: $default_lang;

		if ( ! $menu_lang || $menu_lang === $default_lang || ! $this->find_source_menu( $menu_id, (string) $menu_lang ) ) {
			return;
		}

		$source_item_id = (int) get_post_meta( $item_id, '_taplang_source_post_id', true );
		?>
		<p class="field-taplang description description-wide">
			<button type="button"
				class="button button-small taplang-translate-item-btn"
				data-item-id="<?php echo esc_attr( (string) $item_id ); ?>"
				data-source-item-id="<?php echo esc_attr( (string) $source_item_id ); ?>">
				<span class="dashicons dashicons-translation"></span>
				<?php esc_html_e( 'Translate label', 'taplang' ); ?>
			</button>
		</p>
		<?php
	}

	/** Zapis języka menu — pole panelu wysyłane razem z formularzem nav-menus.php. */
	public function handle_save_menu_language( int $menu_id ): void {
		if ( ! isset( $_POST['taplang_menu_lang_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['taplang_menu_lang_nonce'] ) ), 'taplang_save_menu_lang' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_theme_options' ) ) {
			return;
		}

		$lang = sanitize_key( wp_unslash( $_POST['taplang_menu_language'] ?? '' ) );
		if ( $lang ) {
			update_term_meta( $menu_id, '_taplang_language_code', $lang );
		}
	}

	public function handle_ajax_clone_menu(): void {
		check_ajax_referer( 'taplang_clone', 'nonce' );

		$menu_id     = absint( wp_unslash( $_POST['menu_id'] ?? 0 ) );
		$target_lang = sanitize_key( wp_unslash( $_POST['target_lang'] ?? '' ) );

		if ( ! $menu_id || ! $target_lang ) {
			wp_send_json_error( [ 'message' => __( 'Invalid parameters.', 'taplang' ) ] );
		}

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'taplang' ) ] );
		}

		$auto_translate = isset( $_POST['auto_translate'] )
			? (bool) absint( wp_unslash( $_POST['auto_translate'] ) )
			: false;

		// Klon w języku domyślnym zostaje kopią 1:1 — tłumaczenie na język źródłowy nie ma sensu.
		if ( $target_lang === (string) get_option( 'taplang_default_language', '' ) ) {
			$auto_translate = false;
		}

		$cloner      = new MenuCloner( $this->relation_manager, new PostRelationManager(), new TranslationService() );
		$new_menu_id = $cloner->clone_menu( $menu_id, $target_lang, $auto_translate );

		if ( is_wp_error( $new_menu_id ) ) {
			wp_send_json_error( [ 'message' => $new_menu_id->get_error_message() ] );
		}

		wp_send_json_success( [
			'menu_id'  => $new_menu_id,
			'edit_url' => admin_url( 'nav-menus.php?action=edit&menu=' . $new_menu_id ),
			'message'  => __( 'Menu translation has been created.', 'taplang' ),
		] );
	}

	/**
	 * Tłumaczy pojedynczą pozycję menu. Z `persist=0` zwraca same wartości —
	 * JS wypełnia nimi pola, a zapis następuje przy „Zapisz menu”.
	 */
	public function handle_ajax_translate_menu_item(): void {
		check_ajax_referer( 'taplang_clone', 'nonce' );

		$item_id = absint( wp_unslash( $_POST['item_id'] ?? 0 ) );
		$persist = isset( $_POST['persist'] ) ? (bool) absint( wp_unslash( $_POST['persist'] ) ) : false;

		if ( ! $item_id ) {
			wp_send_json_error( [ 'message' => __( 'Invalid parameters.', 'taplang' ) ] );
		}

		if ( ! current_user_can( 'edit_theme_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Insufficient permissions.', 'taplang' ) ] );
		}

		$menus = wp_get_post_terms( $item_id, 'nav_menu', [ 'fields' => 'ids' ] );
		if ( is_wp_error( $menus ) || empty( $menus ) ) {
			wp_send_json_error( [ 'message' => __( 'This item does not belong to any menu.', 'taplang' ) ] );
		}

		$menu_id     = (int) $menus[0];
		$target_lang = $this->relation_manager->get_term_language( $menu_id );

		if ( ! $target_lang ) {
			wp_send_json_error( [ 'message' => __( 'Menu has no assigned language.', 'taplang' ) ] );
		}

		// Menu w języku domyślnym jest źródłem tłumaczeń — nadpisanie jego etykiet
		// tłumaczeniem maszynowym zniszczyłoby oryginał.
		if ( $target_lang === (string) get_option( 'taplang_default_language', '' ) ) {
			wp_send_json_error( [ 'message' => __( 'We do not translate the menu in the default language — it is the source.', 'taplang' ) ] );
		}

		$source = $this->find_source_menu( $menu_id, $target_lang );
		if ( ! $source ) {
			wp_send_json_error( [ 'message' => __( 'No source menu found to translate from.', 'taplang' ) ] );
		}

		// Preferuj pozycję z menu źródłowego; gdy nie ma powiązania, tłumacz własny tekst.
		$source_item_id = absint( wp_unslash( $_POST['source_item_id'] ?? 0 ) );
		if ( ! $source_item_id ) {
			$source_item_id = (int) get_post_meta( $item_id, '_taplang_source_post_id', true );
		}

		$translator = new MenuItemTranslator( new TranslationService() );
		$summary    = $translator->translate_item( $item_id, $source['lang'], $target_lang, $persist, $source_item_id ?: null );

		if ( empty( $summary ) ) {
			wp_send_json_error( [ 'message' => __( 'Translation failed.', 'taplang' ) ] );
		}

		wp_send_json_success( $summary );
	}

	/** Sprząta relacje po usunięciu menu. */
	public function handle_delete_menu( int $menu_id ): void {
		$this->relation_manager->unlink_term( $menu_id );
	}

	/** Menu aktualnie edytowane na ekranie nav-menus.php. */
	private function get_current_menu_id(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- tylko odczyt ID edytowanego menu do wyrenderowania panelu
		$menu_id = absint( wp_unslash( $_REQUEST['menu'] ?? 0 ) );

		if ( $menu_id ) {
			return $menu_id;
		}

		// Bez parametru WP pokazuje ostatnio edytowane menu (user meta), a w razie
		// jego braku — pierwsze z listy.
		$recent = (int) get_user_option( 'nav_menu_recently_edited' );
		if ( $recent && wp_get_nav_menu_object( $recent ) ) {
			return $recent;
		}

		$menus = wp_get_nav_menus();
		return ! empty( $menus ) ? (int) $menus[0]->term_id : 0;
	}

	/**
	 * Menu, z którego należy tłumaczyć: odpowiednik w języku domyślnym, a gdy go
	 * brak — dowolne inne menu z tej samej grupy.
	 *
	 * @return array{menu_id:int,lang:string}|null
	 */
	private function find_source_menu( int $menu_id, string $target_lang ): ?array {
		$translations = $this->relation_manager->get_all_translations( $menu_id );
		$default_lang = (string) get_option( 'taplang_default_language', '' );

		if ( $default_lang && $default_lang !== $target_lang && ! empty( $translations[ $default_lang ] ) ) {
			return [
				'menu_id' => (int) $translations[ $default_lang ],
				'lang'    => $default_lang,
			];
		}

		foreach ( $translations as $lang => $id ) {
			if ( $lang !== $target_lang && (int) $id !== $menu_id ) {
				return [
					'menu_id' => (int) $id,
					'lang'    => (string) $lang,
				];
			}
		}

		return null;
	}
}
