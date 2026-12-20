<?php
// Ręczny autoloader PSR-4 dla TapLang (bez Composera — brak zależności produkcyjnych).

defined( 'ABSPATH' ) || exit;

spl_autoload_register( function ( string $class ): void {
	$prefix = 'TapLang\\';
	$len    = strlen( $prefix );

	if ( strncmp( $prefix, $class, $len ) !== 0 ) {
		return;
	}

	$relative_class = substr( $class, $len );
	$file = __DIR__ . '/' . str_replace( '\\', '/', $relative_class ) . '.php';

	if ( file_exists( $file ) ) {
		require $file;
	}
} );
