<?php

namespace TapLang\Integrations\WooCommerce;

use TapLang\Core\LanguageManager;
use TapLang\Database\StringsTable;
use TapLang\InPlace\RenderContext;

defined( 'ABSPATH' ) || exit;

/**
 * Język zamówienia i e-maile do klienta w tym języku.
 *
 * Język zapisuje się przy składaniu zamówienia (kasa klasyczna i blokowa). E-mail do
 * klienta — także wysłany później z panelu (zmiana statusu, notatka, faktura) — powstaje
 * w języku zamówienia: locale (teksty WooCommerce), nazwy produktów i teksty z ustawień
 * e-maila (temat, nagłówek, treść dodatkowa — tłumaczone na ekranie „Teksty”).
 *
 * Odcinek zaczyna się przy pierwszym odczycie ustawienia e-maila z zamówieniem
 * (`woocommerce_email_get_option`, jeden hook dla wszystkich e-maili), a kończy przy
 * WC_Email::restore_locale().
 */
final class OrderLanguage {

	public const META = '_taplang_language';

	/** Opcje e-maila z tekstem dla klienta (WC_Email::get_option()). */
	private const EMAIL_TEXT_OPTIONS = [ 'subject', 'subject_full', 'subject_partial', 'subject_paid', 'heading', 'heading_full', 'heading_partial', 'heading_paid', 'additional_content' ];

	/** @var array<int,string> spl_object_id(e-mail) => język aktywnego odcinka */
	private array $active = [];

	/** @var array<int,true> e-maile w trakcie trigger() (po setup_locale) */
	private array $armed = [];

	/** @var array<string,array<string,string>> język => mapa tłumaczeń tekstów */
	private array $maps = [];

	public function __construct( private readonly LanguageManager $languages ) {}

	/**
	 * Kasa klasyczna (`woocommerce_checkout_create_order`) i blokowa
	 * (`woocommerce_store_api_checkout_update_order_meta`) — język strony, z której klient
	 * złożył zamówienie. Zamówienia z panelu zostają bez języka (= domyślny).
	 *
	 * @param mixed $order
	 */
	public function remember( $order ): void {
		if ( ! $order instanceof \WC_Order || '' !== (string) $order->get_meta( self::META ) ) {
			return;
		}

		$order->update_meta_data( self::META, $this->languages->get_current_language()->code );
	}

	/** Kod języka zamówienia; brak zapisu albo nieaktywny język = null. */
	public function language_of( $order ): ?string {
		if ( ! $order instanceof \WC_Order ) {
			return null;
		}

		$code = (string) $order->get_meta( self::META );

		return '' !== $code && null !== $this->languages->get_language( $code ) ? $code : null;
	}

	/**
	 * Koniec e-maila: `woocommerce_allow_restoring_email_locale` (przed przywróceniem
	 * locale przez WooCommerce) albo — dla e-maili innych wtyczek, które locale nie
	 * przywracają — `woocommerce_email_sent`.
	 *
	 * @param mixed $allow
	 * @param mixed $email
	 * @return mixed
	 */
	public function end_email( $allow, $email = null ) {
		if ( $email instanceof \WC_Email ) {
			unset( $this->armed[ spl_object_id( $email ) ] );
		}

		if ( ! $email instanceof \WC_Email || ! isset( $this->active[ spl_object_id( $email ) ] ) ) {
			return $allow;
		}

		$lang = $this->active[ spl_object_id( $email ) ];
		unset( $this->active[ spl_object_id( $email ) ] );

		RenderContext::end_language();
		$language = $this->languages->get_language( $lang );
		if ( $language && '' !== (string) $language->locale ) {
			restore_previous_locale();
		}

		return $allow;
	}

	/**
	 * Start wysyłki (`woocommerce_allow_switching_email_locale` w WC_Email::setup_locale()
	 * na początku trigger()). Instancje e-maili są współdzielone i pamiętają zamówienie
	 * z poprzedniej wysyłki — odcinek może się zacząć tylko w trakcie trigger().
	 *
	 * @param mixed $allow
	 * @param mixed $email
	 * @return mixed
	 */
	public function arm_email( $allow, $email = null ) {
		if ( $email instanceof \WC_Email ) {
			$this->armed[ spl_object_id( $email ) ] = true;
		}

		return $allow;
	}

	/**
	 * `woocommerce_email_sent` (wynik, id e-maila, e-mail).
	 *
	 * @param mixed $sent
	 * @param mixed $email_id
	 * @param mixed $email
	 */
	public function end_email_after_send( $sent, $email_id = '', $email = null ): void {
		$this->end_email( true, $email );
	}

	/**
	 * Początek odcinka e-maila w języku zamówienia. WooCommerce przełącza locale e-maila,
	 * zanim e-mail zna zamówienie, więc odcinek zaczyna się przy pierwszym odczycie
	 * ustawienia e-maila z ustawionym zamówieniem (temat — przed nagłówkiem i treścią).
	 */
	private function begin_email( \WC_Email $email ): ?string {
		$id = spl_object_id( $email );
		if ( isset( $this->active[ $id ] ) ) {
			return $this->active[ $id ];
		}

		if ( ! isset( $this->armed[ $id ] ) || ! $email->is_customer_email() ) {
			return null;
		}

		$lang = $this->language_of( $email->object );
		if ( null === $lang ) {
			return null;
		}

		$this->active[ $id ] = $lang;

		$language = $this->languages->get_language( $lang );
		if ( $language && '' !== (string) $language->locale ) {
			switch_to_locale( (string) $language->locale );
		}
		RenderContext::begin_language( $lang );

		return $lang;
	}

	/**
	 * Temat, nagłówek i treść dodatkowa z ustawień e-maila w języku zamówienia.
	 * Puste ustawienie = domyślny tekst WooCommerce, który tłumaczy już locale.
	 *
	 * @param mixed $value
	 * @param mixed $email
	 * @param mixed $raw
	 * @param mixed $key
	 * @return mixed
	 */
	public function email_option( $value, $email = null, $raw = null, $key = '' ) {
		if ( ! $email instanceof \WC_Email ) {
			return $value;
		}

		$lang = $this->begin_email( $email );
		if ( null === $lang || ! is_string( $value ) || '' === trim( $value ) || ! in_array( (string) $key, self::EMAIL_TEXT_OPTIONS, true ) ) {
			return $value;
		}

		$this->maps[ $lang ] ??= StringsTable::map_for_language( $lang );
		$translated = $this->maps[ $lang ][ StringsTable::hash( $value ) ] ?? '';

		return '' !== trim( $translated ) ? $translated : $value;
	}

	/**
	 * Stopka e-maili (opcja `woocommerce_email_footer_text`) w języku e-maila wysyłanego
	 * właśnie do klienta.
	 *
	 * @param mixed $text
	 * @return mixed
	 */
	public function footer_text( $text ) {
		$lang = end( $this->active );
		if ( ! is_string( $text ) || '' === trim( $text ) || ! is_string( $lang ) ) {
			return $text;
		}

		$this->maps[ $lang ] ??= StringsTable::map_for_language( $lang );
		$translated = $this->maps[ $lang ][ StringsTable::hash( $text ) ] ?? '';

		return '' !== trim( $translated ) ? $translated : $text;
	}

	/**
	 * Nazwa pozycji zamówienia (zapisana w języku źródłowym) w języku strony albo e-maila:
	 * strona „Zamówienie przyjęte”, Moje konto, e-maile.
	 *
	 * @param mixed $name
	 * @param mixed $item
	 * @return mixed
	 */
	public function item_name( $name, $item = null ) {
		if ( ! is_string( $name ) || ! $item instanceof \WC_Order_Item_Product || null === RenderContext::language() ) {
			return $name;
		}

		$product = $item->get_product();
		if ( ! $product instanceof \WC_Product ) {
			return $name;
		}

		$translated = (string) $product->get_name();
		$source     = RenderContext::suspend( static fn(): string => (string) $product->get_name() );

		// Tylko gdy pozycja nosi nazwę produktu — nazwę zmienioną ręcznie w zamówieniu zostawiamy.
		if ( '' === $translated || $translated === $source || ! str_contains( $name, $source ) ) {
			return $name;
		}

		return str_replace( $source, $translated, $name );
	}
}
