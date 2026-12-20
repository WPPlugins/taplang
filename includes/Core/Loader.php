<?php

namespace TapLang\Core;

defined( 'ABSPATH' ) || exit;

class Loader {

	/** @var array<array{hook:string,component:object,callback:string,priority:int,args:int}> */
	private array $actions = [];

	/** @var array<array{hook:string,component:object,callback:string,priority:int,args:int}> */
	private array $filters = [];

	public function add_action( string $hook, object $component, string $callback, int $priority = 10, int $args = 1 ): void {
		$this->actions[] = compact( 'hook', 'component', 'callback', 'priority', 'args' );
	}

	public function add_filter( string $hook, object $component, string $callback, int $priority = 10, int $args = 1 ): void {
		$this->filters[] = compact( 'hook', 'component', 'callback', 'priority', 'args' );
	}

	public function run(): void {
		foreach ( $this->filters as $f ) {
			add_filter( $f['hook'], [ $f['component'], $f['callback'] ], $f['priority'], $f['args'] );
		}
		foreach ( $this->actions as $a ) {
			add_action( $a['hook'], [ $a['component'], $a['callback'] ], $a['priority'], $a['args'] );
		}
	}
}
