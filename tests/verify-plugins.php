<?php
/**
 * Script de verificación de sintaxis PHP y pruebas exactas de los 6 casos + casos límite.
 */

$base_dir = '/var/www/html/wp-content/.fkoffd-staging/plugins-src';
if ( ! is_dir( $base_dir ) ) {
	fwrite( STDERR, "No existe $base_dir\n" );
	exit( 1 );
}

// 1. Verificar sintaxis PHP (php -l) de todos los archivos de ambos plugins.
$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $base_dir ) );
foreach ( $it as $file ) {
	if ( $file->isFile() && 'php' === strtolower( $file->getExtension() ) ) {
		$path   = $file->getPathname();
		$output = array();
		$code   = 0;
		exec( 'php -l ' . escapeshellarg( $path ) . ' 2>&1', $output, $code );
		echo implode( "\n", $output ) . "\n";
		if ( 0 !== $code ) {
			exit( 1 );
		}
	}
}

// 2. Verificar cálculos exactos (6 casos + cero).
define( 'ABSPATH', '/var/www/html/' );
require $base_dir . '/fkoffd-rentabilidad-proyectos/includes/class-calculator.php';
require $base_dir . '/fkoffd-control-meta-ads/includes/class-calculator.php';

$checks = array(
	array(
		'name'   => 'Plugin 1 - Caso 1 (Rentable)',
		'actual' => FKOFFD_Rentabilidad_Calculator::calculate_project( 15000, 1210, 25, 220 ),
		'expect' => array(
			'costo_mano_obra'   => 5500.00,
			'costo_total'       => 6710.00,
			'utilidad_neta'     => 8290.00,
			'margen_pct'        => 55.27,
			'ingreso_neto_hora' => 551.60,
			'alerta_nivel'      => 'success',
		),
	),
	array(
		'name'   => 'Plugin 1 - Caso 2 (Margen bajo)',
		'actual' => FKOFFD_Rentabilidad_Calculator::calculate_project( 9500, 1800, 28, 230 ),
		'expect' => array(
			'costo_mano_obra'   => 6440.00,
			'costo_total'       => 8240.00,
			'utilidad_neta'     => 1260.00,
			'margen_pct'        => 13.26,
			'ingreso_neto_hora' => 275.00,
			'alerta_nivel'      => 'warning',
		),
	),
	array(
		'name'   => 'Plugin 1 - Caso 3 (Caso límite pérdida)',
		'actual' => FKOFFD_Rentabilidad_Calculator::calculate_project( 4000, 1500, 18, 200 ),
		'expect' => array(
			'costo_mano_obra'   => 3600.00,
			'costo_total'       => 5100.00,
			'utilidad_neta'     => -1100.00,
			'margen_pct'        => -27.50,
			'ingreso_neto_hora' => 138.89,
			'alerta_nivel'      => 'danger',
		),
	),
	array(
		'name'   => 'Plugin 1 - Protección ceros',
		'actual' => FKOFFD_Rentabilidad_Calculator::calculate_project( 0, 210, 0, 200 ),
		'expect' => array(
			'costo_mano_obra'   => 0.00,
			'costo_total'       => 210.00,
			'utilidad_neta'     => -210.00,
			'margen_pct'        => 0.00,
			'ingreso_neto_hora' => 0.00,
			'alerta_nivel'      => 'danger',
		),
	),
	array(
		'name'   => 'Plugin 2 - Caso 1 (ROAS alto)',
		'actual' => FKOFFD_MetaAds_Calculator::calculate_campaign( 3000, 40, 8, 12800 ),
		'expect' => array(
			'cpl'             => 75.00,
			'tasa_cierre_pct' => 20.00,
			'roas'            => 4.27,
			'beneficio_pauta' => 9800.00,
			'alerta_nivel'    => 'success',
		),
	),
	array(
		'name'   => 'Plugin 2 - Caso 2 (ROAS moderado)',
		'actual' => FKOFFD_MetaAds_Calculator::calculate_campaign( 2500, 25, 2, 4500 ),
		'expect' => array(
			'cpl'             => 100.00,
			'tasa_cierre_pct' => 8.00,
			'roas'            => 1.80,
			'beneficio_pauta' => 2000.00,
			'alerta_nivel'    => 'warning',
		),
	),
	array(
		'name'   => 'Plugin 2 - Caso 3 (Caso límite 0 leads)',
		'actual' => FKOFFD_MetaAds_Calculator::calculate_campaign( 1200, 0, 0, 0 ),
		'expect' => array(
			'cpl'             => 0.00,
			'tasa_cierre_pct' => 0.00,
			'roas'            => 0.00,
			'beneficio_pauta' => -1200.00,
			'alerta_nivel'    => 'danger',
		),
	),
);

$failed = false;
foreach ( $checks as $c ) {
	foreach ( $c['expect'] as $k => $expected_val ) {
		$actual_val = $c['actual'][ $k ];
		if ( abs( (float) $actual_val - (float) $expected_val ) > 0.001 && $actual_val !== $expected_val ) {
			fwrite( STDERR, "FALLÓ {$c['name']} campo {$k}: esperado={$expected_val}, obtenido={$actual_val}\n" );
			$failed = true;
		}
	}
	echo "OK {$c['name']}: " . json_encode( $c['actual'], JSON_UNESCAPED_UNICODE ) . "\n";
}

if ( $failed ) {
	exit( 1 );
}
echo "TODAS LAS PRUEBAS DE CÁLCULO PASARON (7/7).\n";
