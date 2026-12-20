<?php

namespace TapLang\Admin\Onboarding;

use TapLang\Core\Language;
use TapLang\Core\LanguageManager;

defined( 'ABSPATH' ) || exit;

class OnboardingController {

	private const STEP_OPTION = 'taplang_onboarding_step';

	/** Ustawiany przez Activator — jednorazowe przejście do kreatora tuż po aktywacji. */
	public const REDIRECT_TRANSIENT = 'taplang_activation_redirect';

	public function __construct( private readonly LanguageManager $language_manager ) {}

	/**
	 * Po aktywacji wtyczki, która nie ma jeszcze żadnego języka docelowego, raz
	 * przenosi do kreatora. Celowo jednorazowo, a nie na każdej stronie panelu do
	 * czasu konfiguracji — przejmowanie całego panelu zabraniają wytyczne WordPress.org.
	 * Później do kreatora prowadzą puste stany Przeglądu i widżetu w Kokpicie.
	 *
	 * Wołane na admin_init. Dotychczasowa wersja sprawdzała get_current_screen(),
	 * który na admin_init jest zawsze null — przekierowanie nigdy nie działało.
	 */
	public function maybe_redirect(): void {
		// AJAX nie zużywa flagi: świeży WP wysyła z ekranu wtyczek wp-compression-test,
		// który potrafi trafić między aktywację a plugins.php?activate=true.
		if ( wp_doing_ajax() || ! get_transient( self::REDIRECT_TRANSIENT ) ) {
			return;
		}

		delete_transient( self::REDIRECT_TRANSIENT );

		// Aktywacja kilku wtyczek naraz (rdzeń dokłada wtedy activate-multi) — nie przejmujemy
		// tego ekranu; to samo dla panelu sieci.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- wyłącznie odczyt flagi z przekierowania rdzenia
		if ( isset( $_GET['activate-multi'] ) || is_network_admin() ) {
			return;
		}

		if ( ! $this->language_manager->needs_setup() ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=taplang-onboarding' ) );
		exit;
	}

	public function render_page(): void {
		$step = $this->get_current_step();
		?>
		<div class="taplang-onboarding wrap">
			<?php require TAPLANG_DIR . 'templates/admin/onboarding/wizard-wrapper.php'; ?>
		</div>
		<?php
	}

	public function handle_step_submission(): void {
		if ( ! isset( $_POST['taplang_onboarding_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['taplang_onboarding_nonce'] ) ), 'taplang_onboarding' ) ) {
			wp_die( esc_html__( 'Security check failed. Please try again.', 'taplang' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'taplang' ) );
		}

		$action = sanitize_key( wp_unslash( $_POST['taplang_step_action'] ?? '' ) );

		// Pola odczytujemy tutaj, po weryfikacji nonce — kroki dostają gotowe, oczyszczone wartości.
		match ( $action ) {
			'step1' => $this->process_step1( sanitize_key( wp_unslash( $_POST['default_language'] ?? '' ) ) ),
			'step2' => $this->process_step2( array_map( 'sanitize_key', wp_unslash( (array) ( $_POST['target_languages'] ?? [] ) ) ) ),
			'step3' => $this->process_step3( sanitize_email( wp_unslash( $_POST['mymemory_email'] ?? '' ) ) ),
			default => null,
		};

		wp_safe_redirect( admin_url( 'admin.php?page=taplang-onboarding' ) );
		exit;
	}

	private function process_step1( string $default_code ): void {
		if ( ! $default_code ) {
			return;
		}

		$predefined = Language::get_predefined();
		if ( ! isset( $predefined[ $default_code ] ) ) {
			return;
		}

		update_option( 'taplang_onboarding_default_lang', $default_code );
		update_option( self::STEP_OPTION, 2 );
	}

	/** @param string[] $codes */
	private function process_step2( array $codes ): void {
		$predefined = Language::get_predefined();
		$valid      = array_filter( $codes, fn( $c ) => isset( $predefined[ $c ] ) );

		if ( empty( $valid ) ) {
			return;
		}

		update_option( 'taplang_onboarding_target_langs', wp_json_encode( array_values( $valid ) ) );
		update_option( self::STEP_OPTION, 3 );
	}

	private function process_step3( string $email ): void {
		$default_code = (string) get_option( 'taplang_onboarding_default_lang', 'en' );
		$target_codes = (array) json_decode( (string) get_option( 'taplang_onboarding_target_langs', '[]' ), true );
		$all_codes    = array_unique( array_merge( [ $default_code ], $target_codes ) );

		$predefined      = Language::get_predefined();
		$language_data   = [];

		foreach ( $all_codes as $code ) {
			if ( isset( $predefined[ $code ] ) ) {
				$language_data[] = array_merge( $predefined[ $code ], [ 'code' => $code ] );
			}
		}

		$this->language_manager->save_from_wizard( $default_code, $language_data, $email );

		delete_option( 'taplang_onboarding_default_lang' );
		delete_option( 'taplang_onboarding_target_langs' );
		delete_option( self::STEP_OPTION );

		wp_safe_redirect( admin_url( 'admin.php?page=taplang&onboarding=complete' ) );
		exit;
	}

	public function get_current_step(): int {
		return (int) get_option( self::STEP_OPTION, 1 );
	}
}
