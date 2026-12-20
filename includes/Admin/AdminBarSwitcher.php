<?php

namespace TapLang\Admin;

use TapLang\Core\LanguageManager;
use TapLang\Translation\UsageTracker;

defined( 'ABSPATH' ) || exit;

class AdminBarSwitcher {

	public function __construct( private readonly LanguageManager $language_manager ) {}

	public function add_nodes( \WP_Admin_Bar $bar ): void {
		$languages = $this->language_manager->get_languages();
		if ( empty( $languages ) ) {
			return;
		}

		$current = $this->get_current_filter();

		$bar->add_node( [
			'id'    => 'taplang-switcher',
			'title' => sprintf(
				'<span class="ab-icon dashicons dashicons-translation"></span> %s%s',
				esc_html__( 'TapLang', 'taplang' ),
				$current ? ' <span class="taplang-ab-badge">' . esc_html( strtoupper( $current ) ) . '</span>' : ''
			),
			'href'  => '#',
			'meta'  => [ 'class' => 'taplang-admin-bar-switcher' ],
		] );

		$bar->add_group( [
			'id'     => 'taplang-usage-group',
			'parent' => 'taplang-switcher',
		] );

		$bar->add_node( [
			'parent' => 'taplang-usage-group',
			'id'     => 'taplang-usage-provider',
			'title'  => esc_html( UsageTracker::get_provider_label() ),
			'meta'   => [ 'class' => 'taplang-ab-usage-label' ],
		] );

		$usage_today = UsageTracker::get_usage();
		$usage_limit = UsageTracker::get_limit();
		$pct         = UsageTracker::get_percent();

		$bar->add_node( [
			'parent' => 'taplang-usage-group',
			'id'     => 'taplang-usage-counter',
			'title'  => $this->render_usage_html( $usage_today, $usage_limit, $pct ),
			'meta'   => [ 'class' => 'taplang-ab-usage' ],
		] );

		$bar->add_group( [
			'id'     => 'taplang-langs-group',
			'parent' => 'taplang-switcher',
			'meta'   => [ 'class' => 'ab-sub-secondary' ],
		] );

		// Lista typu tłumaczonego w miejscu (np. produkty) nie ma czego filtrować po języku —
		// każdy obiekt istnieje we wszystkich językach.
		$post_type = sanitize_key( $_GET['post_type'] ?? 'post' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! \TapLang\Helpers\LanguageHelper::is_inplace_post_type( $post_type ) ) {
			$bar->add_node( [
				'parent' => 'taplang-langs-group',
				'id'     => 'taplang-lang-all',
				'title'  => __( 'All languages', 'taplang' ),
				'href'   => $this->build_filter_url( '' ),
			] );

			foreach ( $languages as $code => $language ) {
				$bar->add_node( [
					'parent' => 'taplang-langs-group',
					'id'     => 'taplang-lang-' . $code,
					'title'  => esc_html( $language->native_name . ' (' . strtoupper( $code ) . ')' ),
					'href'   => $this->build_filter_url( $code ),
					'meta'   => $code === $current ? [ 'class' => 'taplang-current-lang' ] : [],
				] );
			}
		}

		$bar->add_node( [
			'parent' => 'taplang-langs-group',
			'id'     => 'taplang-settings-link',
			'title'  => __( 'TapLang Settings', 'taplang' ),
			'href'   => admin_url( 'admin.php?page=' . SettingsPage::SLUG ),
		] );

		$this->enqueue_styles();
	}

	private function render_usage_html( int $usage_today, int $usage_limit, int $pct ): string {
		return sprintf(
			'<span class="taplang-ab-usage-count">%s</span><span class="taplang-ab-usage-bar"><span class="taplang-ab-usage-bar-fill taplang-ab-usage-bar-fill--%s" style="width:%d%%"></span></span>',
			esc_html(
				sprintf(
					/* translators: 1: requests used today, 2: daily limit */
					__( '%1$d / %2$d requests today', 'taplang' ),
					$usage_today,
					$usage_limit
				)
			),
			$pct >= 80 ? 'warning' : 'normal',
			$pct
		);
	}

	private function enqueue_styles(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		wp_add_inline_style(
			'admin-bar',
			'#wpadminbar .taplang-ab-usage-label{display:block;padding:0 14px;font-size:11px;text-transform:uppercase;color:#a7aaad;}' .
			'#wpadminbar .taplang-ab-usage{display:block;padding:2px 14px 8px;}' .
			'#wpadminbar .taplang-ab-usage-count{display:block;font-size:12px;color:#eee;margin-bottom:4px;}' .
			'#wpadminbar .taplang-ab-usage-bar{display:block;background:rgba(240,240,241,.2);border-radius:2px;height:4px;overflow:hidden;}' .
			'#wpadminbar .taplang-ab-usage-bar-fill{display:block;height:100%;background:#2271b1;}' .
			'#wpadminbar .taplang-ab-usage-bar-fill--warning{background:#d63638;}' .
			'#wpadminbar .taplang-ab-badge{font-size:10px;background:rgba(240,240,241,.15);border-radius:2px;padding:1px 5px;margin-left:4px;}'
		);
	}

	private function get_current_filter(): string {
		return sanitize_key( $_GET['taplang_lang_filter'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	private function build_filter_url( string $code ): string {
		$post_type = sanitize_key( $_GET['post_type'] ?? 'post' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$url       = add_query_arg( 'post_type', $post_type, admin_url( 'edit.php' ) );
		if ( $code ) {
			$url = add_query_arg( 'taplang_lang_filter', $code, $url );
		}
		return $url;
	}
}
