<?php

namespace TapLang\Integrations;

use TapLang\Core\Loader;
use TapLang\Integrations\Contracts\IntegrationInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Rejestr integracji z wtyczkami third-party.
 *
 * Integracje bezstanowe (bez zależności) wystarczy dopisać do DEFAULT_CLASSES —
 * zostaną wykryte, pokazane na ekranie "Integracje" i podpięte automatycznie.
 * Integracje wymagające zależności (LanguageManager, UrlRouter itp.) buduje
 * Plugin i wstrzykuje przez add().
 */
class IntegrationRegistry {

	private const OPTION = 'taplang_enabled_integrations';

	/** @var class-string<IntegrationInterface>[] integracje konstruowane bez argumentów */
	private const DEFAULT_CLASSES = [
		Acf\AcfIntegration::class,
		Elementor\ElementorIntegration::class,
		Seo\RankMathIntegration::class,
		Seo\YoastIntegration::class,
		Seo\AioseoIntegration::class,
		Forms\Cf7Integration::class,
		Forms\WpformsIntegration::class,
		WooCommerce\WooCommerceIntegration::class,
		WpmlConfig\WpmlConfigIntegration::class,
	];

	private static ?self $instance = null;

	/** @var IntegrationInterface[] */
	private array $integrations = [];

	private bool $defaults_loaded = false;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/** Wyłącznie dla testów. */
	public static function reset(): void {
		self::$instance = null;
	}

	public function add( IntegrationInterface $integration ): void {
		$this->integrations[ $integration->get_id() ] = $integration;
	}

	/**
	 * Wszystkie znane integracje — również te, których wtyczka nie jest zainstalowana
	 * (ekran "Integracje" pokazuje je ze statusem "niewykryta").
	 *
	 * @return IntegrationInterface[]
	 */
	public function all(): array {
		$this->load_defaults();
		return $this->integrations;
	}

	/**
	 * Integracje gotowe do pracy: wtyczka obecna i przełącznik włączony.
	 *
	 * @return IntegrationInterface[]
	 */
	public function active(): array {
		return array_filter(
			$this->all(),
			static fn( IntegrationInterface $i ): bool => $i->is_available() && self::is_enabled( $i->get_id() )
		);
	}

	public function register_all( Loader $loader ): void {
		foreach ( $this->active() as $integration ) {
			$integration->register( $loader );
		}
	}

	/**
	 * Providerzy pól wniesieni przez aktywne integracje.
	 *
	 * @return \TapLang\Translation\Contracts\FieldProviderInterface[]
	 */
	public function field_providers(): array {
		return self::providers_of( $this->active() );
	}

	/**
	 * Providerzy pól integracji, których wtyczka jest obecna — także tych wyłączonych
	 * przez użytkownika. Potrzebne tam, gdzie chodzi o poprawność kopii, a nie
	 * o tłumaczenie (np. cache Elementora nie może się skopiować nigdy).
	 *
	 * @return \TapLang\Translation\Contracts\FieldProviderInterface[]
	 */
	public function available_field_providers(): array {
		return self::providers_of(
			array_filter( $this->all(), static fn( IntegrationInterface $i ): bool => $i->is_available() )
		);
	}

	/**
	 * @param IntegrationInterface[] $integrations
	 * @return \TapLang\Translation\Contracts\FieldProviderInterface[]
	 */
	private static function providers_of( array $integrations ): array {
		$providers = [];
		foreach ( $integrations as $integration ) {
			foreach ( $integration->get_field_providers() as $provider ) {
				$providers[] = $provider;
			}
		}
		return $providers;
	}

	/**
	 * Domyślnie włączone jest wszystko — opcja przechowuje tylko jawne decyzje
	 * użytkownika, więc integracja dodana w nowej wersji wtyczki działa od razu.
	 */
	public static function is_enabled( string $id ): bool {
		$settings = get_option( self::OPTION, [] );

		return ! is_array( $settings ) || ! isset( $settings[ $id ] ) || (bool) $settings[ $id ];
	}

	public static function set_enabled( string $id, bool $enabled ): void {
		$settings = get_option( self::OPTION, [] );
		if ( ! is_array( $settings ) ) {
			$settings = [];
		}

		$settings[ $id ] = $enabled;
		update_option( self::OPTION, $settings );
	}

	private function load_defaults(): void {
		if ( $this->defaults_loaded ) {
			return;
		}
		$this->defaults_loaded = true;

		foreach ( self::DEFAULT_CLASSES as $class ) {
			$integration = new $class();
			if ( $integration instanceof IntegrationInterface ) {
				$this->integrations[ $integration->get_id() ] = $integration;
			}
		}

		/**
		 * Pozwala wtyczkom trzecim dorzucić własną integrację TapLang.
		 *
		 * @param IntegrationInterface[] $integrations id => instancja
		 */
		$filtered = apply_filters( 'taplang_integrations', $this->integrations );

		if ( is_array( $filtered ) ) {
			$this->integrations = array_filter(
				$filtered,
				static fn( $i ): bool => $i instanceof IntegrationInterface
			);
		}
	}
}
