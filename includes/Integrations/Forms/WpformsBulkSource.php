<?php

namespace TapLang\Integrations\Forms;

use TapLang\Core\TranslationQueue;
use TapLang\Database\StringsTable;
use TapLang\Strings\BulkStringsSource;
use TapLang\Strings\StringRegistry;
use TapLang\Translation\Bulk\BulkSourceInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Pozycja WPForms na stronie „Tłumaczenie masowe”: zbiera teksty wszystkich opublikowanych
 * formularzy i kolejkuje te bez tłumaczenia. Zadania są zwykłymi zadaniami tekstów
 * (`string`) — tłumaczy je ten sam handler co ekran „Teksty”.
 */
final class WpformsBulkSource implements BulkSourceInterface {

	public function get_id(): string {
		return 'wpforms';
	}

	public function get_group(): string {
		return __( 'WPForms', 'taplang' );
	}

	public function get_label(): string {
		return __( 'Untranslated form texts', 'taplang' );
	}

	public function enqueue( TranslationQueue $queue, array $langs, string $batch_id, bool $only_missing ): int {
		$form_ids = get_posts(
			[
				'post_type'      => 'wpforms',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'taplang_lang'  => 'all',
			]
		);

		foreach ( $form_ids as $form_id ) {
			$form_data = WpformsIntegration::load_form_data( (int) $form_id );
			if ( is_array( $form_data ) ) {
				WpformsIntegration::register_texts( $form_data );
			}
			StringRegistry::flush();
		}

		$queued = 0;
		foreach ( $langs as $lang ) {
			foreach ( StringsTable::untranslated_ids( (string) $lang, WpformsIntegration::GROUP ) as $id ) {
				if ( $queue->enqueue_job( BulkStringsSource::JOB_TYPE, $id, (string) $lang, $batch_id ) ) {
					++$queued;
				}
			}
		}

		return $queued;
	}
}
