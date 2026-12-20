<?php

namespace TapLang\REST;

use TapLang\Core\LanguageManager;
use TapLang\Core\PostRelationManager;

defined( 'ABSPATH' ) || exit;

class RelationsEndpoint {

	private const NAMESPACE = 'taplang/v1';

	public function __construct( private readonly LanguageManager $language_manager ) {}

	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/relations/(?P<post_id>\d+)',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_relations' ],
				'permission_callback' => [ $this, 'check_relations_permission' ],
				'args'                => [
					'post_id' => [
						'type'              => 'integer',
						'sanitize_callback' => 'absint',
					],
				],
			]
		);

		register_rest_route(
			self::NAMESPACE,
			'/languages',
			[
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_languages' ],
				// Celowo publiczne — to te same dane, które przełącznik języka i tak
				// renderuje w HTML-u strony dla każdego odwiedzającego.
				'permission_callback' => '__return_true',
			]
		);
	}

	public function get_relations( \WP_REST_Request $request ): \WP_REST_Response {
		$post_id          = (int) $request->get_param( 'post_id' );
		$relation_manager = new PostRelationManager();
		$translations     = $relation_manager->get_all_translations( $post_id );

		$result = [];
		foreach ( $translations as $lang => $t_post_id ) {
			// Nie ujawniaj tłumaczeń (w tym statusu/permalinku szkiców czy wpisów
			// prywatnych), do których wołający nie ma dostępu do odczytu.
			if ( ! current_user_can( 'read_post', $t_post_id ) ) {
				continue;
			}

			$result[] = [
				'language'  => $lang,
				'post_id'   => $t_post_id,
				'status'    => get_post_status( $t_post_id ),
				'permalink' => get_permalink( $t_post_id ),
			];
		}

		return new \WP_REST_Response( $result );
	}

	public function get_languages( \WP_REST_Request $request ): \WP_REST_Response {
		$can_see_hidden = current_user_can( 'edit_posts' );
		$languages      = [];

		foreach ( $this->language_manager->get_languages() as $code => $lang ) {
			if ( ! $lang->is_public && ! $can_see_hidden ) {
				continue;
			}
			$languages[] = $lang->to_array();
		}

		return new \WP_REST_Response( $languages );
	}

	public function check_relations_permission( \WP_REST_Request $request ): bool {
		$post_id = (int) $request->get_param( 'post_id' );
		return current_user_can( 'edit_post', $post_id );
	}
}
