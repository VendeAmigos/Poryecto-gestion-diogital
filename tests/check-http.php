<?php
/**
 * Verifica que la portada pública en WordPress responda con el sitio FK OFF D sin errores fatales.
 */

$ctx = stream_context_create(
	array(
		'http' => array(
			'method'          => 'GET',
			'header'          => "Host: localhost:8080\r\n",
			'follow_location' => 0,
			'ignore_errors'   => true,
			'timeout'         => 10,
		),
	)
);

$html = @file_get_contents( 'http://127.0.0.1/', false, $ctx );
if ( false === $html || '' === $html ) {
	fwrite( STDERR, "Sin respuesta HTTP en http://127.0.0.1/\n" );
	exit( 1 );
}

$has_brand  = ( false !== strpos( $html, 'FK OFF D' ) );
$has_logo   = ( false !== strpos( $html, 'fkoffd-logo.svg' ) );
$has_form   = ( false !== strpos( $html, 'elementor-form' ) );
$has_img3d  = ( false !== strpos( $html, 'fkoffd-showcase-3d' ) );
$has_prints = ( false !== strpos( $html, 'fkoffd-branding-prints' ) );
$has_fatal  = ( false !== stripos( $html, 'Fatal error' ) );

echo sprintf(
	"HTTP_BYTES=%d BRAND=%s LOGO=%s FORM=%s IMG3D=%s PRINTS=%s FATAL=%s\n",
	strlen( $html ),
	$has_brand ? 'OK' : 'NO',
	$has_logo ? 'OK' : 'NO',
	$has_form ? 'OK' : 'NO',
	$has_img3d ? 'OK' : 'NO',
	$has_prints ? 'OK' : 'NO',
	$has_fatal ? 'SI' : 'NO'
);

if ( ! $has_brand || $has_fatal ) {
	exit( 1 );
}
