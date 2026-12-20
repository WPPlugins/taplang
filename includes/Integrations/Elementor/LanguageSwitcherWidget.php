<?php

namespace TapLang\Integrations\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use TapLang\Core\LanguageManager;
use TapLang\Frontend\LanguageSwitcher;
use TapLang\Frontend\LanguageSwitcherBlocks;
use TapLang\Helpers\SecurityHelper;

defined( 'ABSPATH' ) || exit;

/**
 * Widżet „Przełącznik języków” — do nagłówków budowanych w Elementorze (Theme Builder
 * w Elementor Pro) i zwykłych stron. Renderuje ten sam szablon co shortcode.
 *
 * Ładowany dopiero na `elementor/widgets/register` — wcześniej klasa Widget_Base nie istnieje.
 */
class LanguageSwitcherWidget extends Widget_Base {

	public const STYLE_HANDLE = 'taplang-frontend';

	public function get_name(): string {
		return 'taplang-language-switcher';
	}

	public function get_title(): string {
		return __( 'Language Switcher', 'taplang' );
	}

	public function get_icon(): string {
		return 'eicon-globe';
	}

	/** @return string[] */
	public function get_categories(): array {
		return [ 'general' ];
	}

	/** @return string[] */
	public function get_keywords(): array {
		return [ __( 'language', 'taplang' ), __( 'translation', 'taplang' ), __( 'flag', 'taplang' ), 'taplang' ];
	}

	/**
	 * Widżet zawsze ładuje arkusz wtyczki — w Elementorze wygląd ustawia się kontrolkami
	 * zakładki „Styl”, a bez arkusza lista rozwijana nie chowałaby podmenu.
	 *
	 * @return string[]
	 */
	public function get_style_depends(): array {
		if ( ! wp_style_is( self::STYLE_HANDLE, 'registered' ) ) {
			wp_register_style( self::STYLE_HANDLE, TAPLANG_URL . 'assets/css/frontend.css', [], TAPLANG_VERSION );
		}

		return [ self::STYLE_HANDLE ];
	}

	protected function register_controls(): void {
		$this->start_controls_section( 'section_switcher', [
			'label' => __( 'Language Switcher', 'taplang' ),
		] );

		$this->add_control( 'switcher_style', [
			'label'   => __( 'Display', 'taplang' ),
			'type'    => Controls_Manager::SELECT,
			'default' => 'dropdown',
			'options' => [
				'list'     => __( 'List', 'taplang' ),
				'dropdown' => __( 'Dropdown list', 'taplang' ),
			],
		] );

		$this->add_control( 'flags', [
			'label'   => __( 'Flags', 'taplang' ),
			'type'    => Controls_Manager::SELECT,
			'default' => '',
			'options' => [
				''          => __( 'As in TapLang settings', 'taplang' ),
				'flag_name' => __( 'Flag and language name', 'taplang' ),
				'flag_code' => __( 'Flag and code (PL, EN…)', 'taplang' ),
				'flag'      => __( 'Flag only', 'taplang' ),
				'none'      => __( 'No flags', 'taplang' ),
			],
		] );

		$this->add_responsive_control( 'align', [
			'label'     => __( 'Alignment', 'taplang' ),
			'type'      => Controls_Manager::CHOOSE,
			'options'   => [
				'flex-start' => [ 'title' => __( 'Left', 'taplang' ), 'icon' => 'eicon-text-align-left' ],
				'center'     => [ 'title' => __( 'Center', 'taplang' ), 'icon' => 'eicon-text-align-center' ],
				'flex-end'   => [ 'title' => __( 'Right', 'taplang' ), 'icon' => 'eicon-text-align-right' ],
			],
			'selectors' => [
				'{{WRAPPER}} .taplang-switcher'           => 'justify-content: {{VALUE}};',
				'{{WRAPPER}} .taplang-switcher--dropdown' => 'display: flex;',
			],
		] );

		$this->end_controls_section();

		$this->start_controls_section( 'section_style', [
			'label' => __( 'Language Switcher', 'taplang' ),
			'tab'   => Controls_Manager::TAB_STYLE,
		] );

		$this->add_group_control( Group_Control_Typography::get_type(), [
			'name'     => 'typography',
			'selector' => '{{WRAPPER}} .taplang-switcher__link',
		] );

		$this->add_control( 'text_color', [
			'label'     => __( 'Text color', 'taplang' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [ '{{WRAPPER}} .taplang-switcher__link' => 'color: {{VALUE}};' ],
		] );

		$this->add_control( 'hover_color', [
			'label'     => __( 'Hover text color', 'taplang' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [ '{{WRAPPER}} a.taplang-switcher__link:hover' => 'color: {{VALUE}};' ],
		] );

		$this->add_control( 'border_color', [
			'label'     => __( 'Border color', 'taplang' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [ '{{WRAPPER}} .taplang-switcher__link' => 'border-color: {{VALUE}};' ],
		] );

		$this->add_control( 'dropdown_background', [
			'label'     => __( 'Dropdown background', 'taplang' ),
			'type'      => Controls_Manager::COLOR,
			'selectors' => [ '{{WRAPPER}} .taplang-switcher--dropdown .sub-menu' => 'background-color: {{VALUE}};' ],
		] );

		$this->add_responsive_control( 'gap', [
			'label'      => __( 'Spacing', 'taplang' ),
			'type'       => Controls_Manager::SLIDER,
			'size_units' => [ 'px', 'em' ],
			'range'      => [ 'px' => [ 'min' => 0, 'max' => 40 ] ],
			'selectors'  => [ '{{WRAPPER}} .taplang-switcher' => 'gap: {{SIZE}}{{UNIT}};' ],
		] );

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$switcher = new LanguageSwitcher( new LanguageManager() );

		$html = $switcher->render( LanguageSwitcherBlocks::switcher_args( [
			'style' => (string) ( $settings['switcher_style'] ?? 'dropdown' ),
			'flags' => (string) ( $settings['flags'] ?? '' ),
		] ) );

		echo wp_kses( $html, SecurityHelper::switcher_allowed_html() );
	}
}
