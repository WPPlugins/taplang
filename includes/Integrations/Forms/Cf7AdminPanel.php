<?php

namespace TapLang\Integrations\Forms;

use TapLang\Admin\MetaBoxController;
use TapLang\Admin\PostListColumns;
use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

/**
 * Interfejs tłumaczeń dla Contact Form 7.
 *
 * CF7 nie używa metaboksów WordPressa (prawa kolumna edytora to ręcznie
 * generowany HTML) ani standardowej listy wpisów (własna WP_List_Table, dane
 * z WPCF7_ContactForm::find(), nie z WP_Query) — dlatego zamiast add_meta_box()
 * i manage_..._columns wpinamy się w hooki, które CF7 faktycznie udostępnia:
 * `wpcf7_admin_misc_pub_section` (ekran edycji) i `wpcf7_admin_notices` (lista).
 *
 * Oba miejsca renderują dokładnie te same komponenty co reszta wtyczki
 * (MetaBoxController::render_panel(), PostListColumns::render_column()) —
 * formularz jest zwykłym WP_Post, więc nic tam nie trzeba duplikować.
 */
class Cf7AdminPanel {

	private MetaBoxController $meta_box;
	private PostListColumns $list_columns;

	public function __construct() {
		$language_manager   = new LanguageManager();
		$this->meta_box     = new MetaBoxController( $language_manager );
		$this->list_columns = new PostListColumns( $language_manager );
	}

	/**
	 * `wpcf7_admin_misc_pub_section` — wewnątrz `<form>` edytora, w boksie „Status".
	 * Fires też dla `$post_id = -1` (formularz jeszcze niezapisany na ekranie
	 * „Dodaj nowy") — `get_post()` wtedy zwraca null i po prostu nic nie renderujemy.
	 */
	public function render_form_panel( int $post_id ): void {
		$post = get_post( $post_id );

		if ( ! $post || ! current_user_can( 'wpcf7_edit_contact_form', $post_id ) ) {
			return;
		}

		echo '<div class="misc-pub-section taplang-cf7-panel">';
		$this->meta_box->render_panel( $post );
		echo '</div>';
	}

	/**
	 * `wpcf7_admin_notices` — na liście dostaje `$form === null`; na ekranie edycji
	 * i „Dodaj nowy" dostaje obiekt formularza. Panel przeglądowy ma sens tylko
	 * na liście, więc poza nią nic nie robimy (edycja ma już render_form_panel()).
	 *
	 * @param string      $page   'wpcf7' (lista/edycja) albo 'wpcf7-new'
	 * @param string      $action bieżąca akcja CF7 (edit/copy/…)
	 * @param object|null $form   WPCF7_ContactForm na ekranie edycji, null na liście
	 */
	public function render_list_panel( string $page, string $action, $form ): void {
		if ( 'wpcf7' !== $page || null !== $form || ! current_user_can( 'wpcf7_edit_contact_forms' ) ) {
			return;
		}

		$forms = get_posts( [
			'post_type'      => Cf7FieldProvider::POST_TYPE,
			'posts_per_page' => -1,
			'post_status'    => 'any',
			'orderby'        => 'title',
			'order'          => 'ASC',
		] );

		if ( empty( $forms ) ) {
			return;
		}

		$list_columns = $this->list_columns;

		require TAPLANG_DIR . 'templates/admin/cf7/forms-translations.php';
	}
}
