<?php

namespace TapLang\Admin;

use TapLang\Core\SyncTracker;
use TapLang\Translation\Contracts\StructuredFieldProviderInterface;
use TapLang\Translation\FieldProviderRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Zamienia surowy wynik SyncTracker::get_changed_fields() na wiersze gotowe do
 * pokazania człowiekowi: czytelna etykieta pola + HTML różnicy z wp_text_diff().
 *
 * Wspólne dla metaboksu klasycznego i panelu Gutenberga, żeby oba edytory
 * pokazywały dokładnie tę samą listę zmian.
 */
class ChangesDiffRenderer {

	/**
	 * @return array<int,array{key:string,label:string,diff_html:string}>
	 */
	public static function build( int $translation_post_id ): array {
		$changed = ( new SyncTracker() )->get_changed_fields( $translation_post_id );

		$rows = [];
		foreach ( $changed as $field_key => $diff ) {
			$rows[] = [
				'key'       => (string) $field_key,
				'label'     => self::label_for( (string) $field_key ),
				'diff_html' => empty( $diff['copy'] )
					? self::diff_html( (string) $diff['old'], (string) $diff['new'] )
					: self::copy_html( (string) $field_key, (string) $diff['old'], (string) $diff['new'] ),
			];
		}

		return $rows;
	}

	public static function label_for( string $field_key ): string {
		$core = [
			'post_title'   => __( 'Title', 'taplang' ),
			'post_content' => __( 'Content', 'taplang' ),
			'post_excerpt' => __( 'Excerpt', 'taplang' ),
		];

		if ( isset( $core[ $field_key ] ) ) {
			return $core[ $field_key ];
		}

		// Pola providerów mają postać `{provider_id}:{leaf_id}`; sam leaf_id może
		// zawierać kolejne dwukropki (ścieżka ACF), stąd limit 2 przy podziale.
		[ $provider_id, $leaf_id ] = array_pad( explode( ':', $field_key, 2 ), 2, '' );

		$provider = '' !== $leaf_id ? FieldProviderRegistry::get( $provider_id ) : null;

		return $provider ? $provider->label_for( $leaf_id ) : $field_key;
	}

	/** Wartość nietekstowa: co jest teraz na tłumaczeniu → co przyjdzie z oryginału. */
	private static function copy_html( string $field_key, string $old, string $new ): string {
		[ $provider_id, $leaf_id ] = array_pad( explode( ':', $field_key, 2 ), 2, '' );

		$provider = FieldProviderRegistry::get( $provider_id );
		$show     = static fn( string $value ): string => $provider instanceof StructuredFieldProviderInterface ? $provider->preview( $leaf_id, $value ) : esc_html( $value );

		return '<div class="taplang-changes__copy">'
			. '<span class="taplang-changes__copy-value">' . $show( $old ) . '</span>'
			. '<span class="taplang-changes__copy-arrow" aria-hidden="true">→</span>'
			. '<span class="taplang-changes__copy-value">' . $show( $new ) . '</span>'
			. '</div><p class="description">' . esc_html__( 'Copied from the original, without translation.', 'taplang' ) . '</p>';
	}

	private static function diff_html( string $old, string $new ): string {
		if ( ! function_exists( 'wp_text_diff' ) ) {
			return '';
		}

		$diff = wp_text_diff(
			wp_strip_all_tags( $old ),
			wp_strip_all_tags( $new ),
			[
				'title'           => '',
				'show_split_view' => false,
			]
		);

		return $diff ? $diff : '<p><em>' . esc_html__( 'No visible text difference.', 'taplang' ) . '</em></p>';
	}
}
