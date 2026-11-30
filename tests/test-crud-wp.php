<?php
/**
 * Prueba de integración CRUD real contra la base de datos de WordPress (y limpieza posterior).
 */

require '/var/www/html/wp-load.php';

global $wpdb;

$rent_table = fkoffd_rent_table_name();
$ads_table  = fkoffd_ads_table_name();

if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $rent_table ) ) !== $rent_table ) {
	fwrite( STDERR, "Falta la tabla $rent_table\n" );
	exit( 1 );
}
if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ads_table ) ) !== $ads_table ) {
	fwrite( STDERR, "Falta la tabla $ads_table\n" );
	exit( 1 );
}
echo "Tablas personalizadas verificadas: $rent_table, $ads_table\n";

// CRUD Plugin 1: Insert -> Read -> Update -> Calc -> Delete.
$wpdb->insert(
	$rent_table,
	array(
		'proyecto'        => 'Prueba Integración Temp',
		'cliente'         => 'Artista Temp',
		'tipo_servicio'   => 'Branding + Web',
		'ingreso_pactado' => 15000.00,
		'costo_externo'   => 1210.00,
		'horas_reales'    => 25.00,
		'costo_hora'      => 220.00,
		'estado'          => 'En curso',
	),
	array( '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%s' )
);
$rent_id = (int) $wpdb->insert_id;
if ( $rent_id <= 0 ) {
	fwrite( STDERR, "Error al insertar en $rent_table\n" );
	exit( 1 );
}

$wpdb->update(
	$rent_table,
	array( 'horas_reales' => 30.00 ),
	array( 'id' => $rent_id ),
	array( '%f' ),
	array( '%d' )
);
$row1  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$rent_table} WHERE id = %d", $rent_id ) );
$calc1 = FKOFFD_Rentabilidad_Calculator::calculate_project( $row1->ingreso_pactado, $row1->costo_externo, $row1->horas_reales, $row1->costo_hora );
if ( 7190.00 !== (float) $calc1['utilidad_neta'] ) {
	fwrite( STDERR, "Error tras actualizar Plugin 1\n" );
	exit( 1 );
}
$wpdb->delete( $rent_table, array( 'id' => $rent_id ), array( '%d' ) );
echo "CRUD Plugin 1 OK (insert/update/calc/delete, tabla limpia para el video)\n";

// CRUD Plugin 2: Insert -> Read -> Update -> Calc -> Delete.
$wpdb->insert(
	$ads_table,
	array(
		'campana'         => 'Campaña Integración Temp',
		'cliente_artista' => 'Estudio Temp',
		'objetivo'        => 'Venta de Obra / Prints',
		'inversion_mxn'   => 3000.00,
		'leads_recibidos' => 40,
		'ventas_cerradas' => 8,
		'ingresos_mxn'    => 12800.00,
		'estado'          => 'Activa',
	),
	array( '%s', '%s', '%s', '%f', '%d', '%d', '%f', '%s' )
);
$ads_id = (int) $wpdb->insert_id;
if ( $ads_id <= 0 ) {
	fwrite( STDERR, "Error al insertar en $ads_table\n" );
	exit( 1 );
}

$wpdb->update(
	$ads_table,
	array( 'leads_recibidos' => 50 ),
	array( 'id' => $ads_id ),
	array( '%d' ),
	array( '%d' )
);
$row2  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$ads_table} WHERE id = %d", $ads_id ) );
$calc2 = FKOFFD_MetaAds_Calculator::calculate_campaign( $row2->inversion_mxn, $row2->leads_recibidos, $row2->ventas_cerradas, $row2->ingresos_mxn );
if ( 60.00 !== (float) $calc2['cpl'] ) {
	fwrite( STDERR, "Error tras actualizar Plugin 2\n" );
	exit( 1 );
}
$wpdb->delete( $ads_table, array( 'id' => $ads_id ), array( '%d' ) );
echo "CRUD Plugin 2 OK (insert/update/calc/delete, tabla limpia para el video)\n";

// Verificar permisos de rol subscriber vs administrator.
$sub_role = get_role( 'subscriber' );
$adm_role = get_role( 'administrator' );
if ( $sub_role && $sub_role->has_cap( 'manage_options' ) ) {
	fwrite( STDERR, "Subscriber tiene manage_options inesperado\n" );
	exit( 1 );
}
if ( ! $adm_role || ! $adm_role->has_cap( 'manage_options' ) ) {
	fwrite( STDERR, "Administrator no tiene manage_options\n" );
	exit( 1 );
}
echo "Control de permisos OK (manage_options exclusivo de administrador)\n";
