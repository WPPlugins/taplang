<?php

namespace TapLang\Admin;

use TapLang\Integrations\Contracts\IntegrationInterface;
use TapLang\Integrations\IntegrationRegistry;
use TapLang\Translation\FieldProviderRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Ekran „Integracje" — lista wtyczek, z którymi TapLang potrafi współpracować,
 * ich status wykrycia i przełącznik włącz/wyłącz per integracja.
 */
class IntegrationsPage {

	private const NONCE_ACTION = 'taplang_save_integrations';

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$integrations = IntegrationRegistry::instance()->all();

		echo '<div class="wrap taplang-wrap">';
		echo '<h1>' . esc_html__( 'Integrations', 'taplang' ) . '</h1>';
		echo '<p class="description">' . esc_html__( 'TapLang recognizes plugins that keep content outside of standard WordPress fields and adds their fields to translation. An integration only works while its plugin is active.', 'taplang' ) . '</p>';

		if ( empty( $integrations ) ) {
			echo '<p>' . esc_html__( 'No integrations available.', 'taplang' ) . '</p></div>';
			return;
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="taplang_save_integrations" />';
		wp_nonce_field( self::NONCE_ACTION );

		echo '<table class="widefat striped">';
		echo '<thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Integration', 'taplang' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Status', 'taplang' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Enabled', 'taplang' ) . '</th>';
		echo '</tr></thead><tbody>';

		foreach ( $integrations as $integration ) {
			$this->render_row( $integration );
		}

		echo '</tbody></table>';
		submit_button( __( 'Save changes', 'taplang' ) );
		echo '</form>';

		$this->render_field_providers();

		echo '</div>';
	}

	private function render_row( IntegrationInterface $integration ): void {
		$id        = $integration->get_id();
		$available = $integration->is_available();
		$enabled   = IntegrationRegistry::is_enabled( $id );

		echo '<tr>';

		echo '<td><strong>' . esc_html( $integration->get_label() ) . '</strong><br />';
		echo '<span class="description">' . esc_html( $integration->get_description() ) . '</span></td>';

		echo '<td>';
		echo $available
			? '<span style="color:#2271b1;">' . esc_html__( 'Plugin detected', 'taplang' ) . '</span>'
			: '<span style="color:#646970;">' . esc_html__( 'Plugin inactive', 'taplang' ) . '</span>';
		echo '</td>';

		// Bez wtyczki integracja i tak nie działa — nie udajemy, że jest włączona.
		echo '<td><label><input type="checkbox" name="taplang_integrations[]" value="' . esc_attr( $id ) . '" ' . checked( $available && $enabled, true, false ) . ' ' . disabled( ! $available, true, false ) . ' /> ';
		echo esc_html__( 'Yes', 'taplang' ) . '</label></td>';

		echo '</tr>';
	}

	/**
	 * Providerzy pól są tym, co użytkownik realnie widzi w liście zmian i w pasku
	 * postępu, więc warto pokazać wprost, które z nich są w tej chwili aktywne.
	 */
	private function render_field_providers(): void {
		$providers = FieldProviderRegistry::all();

		echo '<h2>' . esc_html__( 'Active field sources', 'taplang' ) . '</h2>';

		if ( empty( $providers ) ) {
			echo '<p>' . esc_html__( 'Only the title, content, and excerpt are translated.', 'taplang' ) . '</p>';
			return;
		}

		echo '<ul class="ul-disc">';
		foreach ( $providers as $provider ) {
			echo '<li>' . esc_html( $provider->get_label() ) . ' <code>' . esc_html( $provider->get_id() ) . ':</code></li>';
		}
		echo '</ul>';
	}

	public function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Security error. Please refresh the page and try again.', 'taplang' ) );
		}

		check_admin_referer( self::NONCE_ACTION );

		// Checkboxy nieodznaczone nie trafiają do POST-a — bazą jest pełna lista
		// znanych integracji, a POST mówi tylko, które z nich są zaznaczone (ID w wartościach).
		// Niewykryte wtyczki mają zablokowany checkbox, więc ich zapisanej decyzji
		// nie ruszamy — po aktywacji wtyczki integracja wróci do poprzedniego stanu.
		$checked = array_map( 'sanitize_key', wp_unslash( (array) ( $_POST['taplang_integrations'] ?? [] ) ) );

		foreach ( IntegrationRegistry::instance()->all() as $integration ) {
			if ( ! $integration->is_available() ) {
				continue;
			}
			IntegrationRegistry::set_enabled( $integration->get_id(), in_array( $integration->get_id(), $checked, true ) );
		}

		FieldProviderRegistry::reset();

		wp_safe_redirect( add_query_arg( 'settings-updated', 'true', admin_url( 'admin.php?page=taplang-integrations' ) ) );
		exit;
	}
}
