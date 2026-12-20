<?php
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once plugin_dir_path( __FILE__ ) . 'includes/autoload.php';

// Zadanie crona to nie dane użytkownika — zdejmujemy je zawsze. Zwykle zrobił to już Deactivator.
wp_clear_scheduled_hook( 'taplang_process_queue' );

if ( ! (bool) get_option( 'taplang_remove_data_on_uninstall' ) ) {
	return;
}

// WordPress dołącza ten plik z wnętrza uninstall_plugin(), więc $wpdb trzeba wziąć z zasięgu globalnego.
global $wpdb;

TapLang\Database\Schema::drop_tables();

$taplang_options = [
	'taplang_version',
	'taplang_db_version',
	'taplang_onboarding_complete',
	'taplang_onboarding_default_lang',
	'taplang_onboarding_target_langs',
	'taplang_onboarding_step',
	'taplang_default_language',
	'taplang_active_languages',
	'taplang_language_data',
	'taplang_provider',
	'taplang_mymemory_email',
	'taplang_url_structure',
	'taplang_auto_translate',
	'taplang_strings_discovery',
	'taplang_enabled_post_types',
	'taplang_enabled_integrations',
	'taplang_translated_options',
	'taplang_switcher_style',
	'taplang_switcher_show_flags',
	'taplang_switcher_post_id',
	'taplang_auto_detect',
	'taplang_auto_detect_cookie_days',
	'taplang_admin_language',
	'taplang_rewrite_flush_needed',
	'taplang_language_logos',
	'taplang_remove_data_on_uninstall',
	'taplang_inplace_cleanup',
	'taplang_wc_attribute_labels',
	'taplang_permalink_bases',
];

foreach ( $taplang_options as $taplang_option ) {
	delete_option( $taplang_option );
}

// Część transientów ma zmienną nazwę (np. dzienne liczniki API) — kasujemy po prefiksie, razem z timeoutami.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_taplang_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_taplang_' ) . '%'
	)
);

// Posty przełącznika języka (zwykle jeden). Rdzeń WP przy ich usuwaniu sam kasuje wskazujące na nie
// pozycje menu (_wp_delete_post_menu_item na delete_post), więc nie zostają w menu jako „Nieprawidłowe”.
$taplang_switcher_ids = get_posts( [
	'post_type'      => 'taplang_switcher',
	'post_status'    => 'any',
	'posts_per_page' => -1,
	'fields'         => 'ids',
] );

foreach ( $taplang_switcher_ids as $taplang_switcher_id ) {
	wp_delete_post( $taplang_switcher_id, true );
}

delete_post_meta_by_key( '_taplang_language_code' );
delete_post_meta_by_key( '_taplang_translation_status' );
delete_post_meta_by_key( '_taplang_last_translated' );
delete_post_meta_by_key( '_taplang_source_post_id' );

// Język zamówienia WooCommerce: na wpisie (stary model zamówień) albo w osobnej tabeli zamówień.
delete_post_meta_by_key( '_taplang_language' );
$taplang_orders_meta = $wpdb->prefix . 'wc_orders_meta';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
if ( $taplang_orders_meta === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $taplang_orders_meta ) ) ) ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key = %s', $taplang_orders_meta, '_taplang_language' ) );
}

delete_metadata( 'term', 0, '_taplang_language_code', '', true );

// Tłumaczenia „w miejscu” (np. produktów i ich kategorii): _taplang_i18n_{język}_{pole} na postach i termach.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_taplang_i18n_' ) . '%' ) );
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_taplang_i18n_' ) . '%' ) );
