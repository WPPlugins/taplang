<?php

namespace TapLang\Admin;

use TapLang\Core\TranslationStatusMatrix;
use TapLang\Core\TranslationStatusService;

defined( 'ABSPATH' ) || exit;

/**
 * Kompaktowy status tłumaczeń w Kokpicie WordPressa — liczniki, postęp per język
 * i ostatnio zmienione oryginały, z linkiem do pełnego Przeglądu.
 */
class DashboardWidget {

	public const ID = 'taplang_translation_status';

	private const RECENT_LIMIT = 5;

	public function __construct( private readonly TranslationStatusService $status_service ) {}

	public function register(): void {
		// Ten sam próg co strony TapLanga — przegląd obejmuje treści całej witryny.
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		wp_add_dashboard_widget( self::ID, __( 'TapLang – Translation status', 'taplang' ), [ $this, 'render' ] );
	}

	public function render(): void {
		$languages   = $this->status_service->get_target_languages();
		$post_types  = $this->status_service->get_post_types();
		$needs_setup = $this->status_service->needs_setup();
		$status      = $this->status_service->get_status();
		$recent     = $this->status_service->decorate(
			TranslationStatusMatrix::items( $status['cells'], TranslationStatusMatrix::OUTDATED, '', '', 1, self::RECENT_LIMIT )['items']
		);

		require TAPLANG_DIR . 'templates/admin/dashboard-widget.php';
	}
}
