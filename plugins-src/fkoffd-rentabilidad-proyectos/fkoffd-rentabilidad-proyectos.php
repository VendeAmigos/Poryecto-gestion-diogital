<?php
/**
 * Plugin Name:       FK OFF D — Control de Rentabilidad por Proyecto
 * Plugin URI:        https://fkoffd.com
 * Description:       Registra proyectos creativos y calcula costo de mano de obra, costo total, utilidad neta, margen real (%) e ingreso neto por hora para FK OFF D / AFÓTICA.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Reynaldo Daniel de Loera Guerrero (FK OFF D)
 * Author URI:        https://fkoffd.com
 * Text Domain:       fkoffd-rentabilidad
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FKOFFD_RENT_VERSION', '1.0.0' );
define( 'FKOFFD_RENT_PATH', plugin_dir_path( __FILE__ ) );
define( 'FKOFFD_RENT_URL', plugin_dir_url( __FILE__ ) );

require_once FKOFFD_RENT_PATH . 'includes/class-calculator.php';
require_once FKOFFD_RENT_PATH . 'includes/class-admin-page.php';

/**
 * Devuelve el nombre de la tabla personalizada en la base de datos.
 *
 * @return string
 */
function fkoffd_rent_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'fkoffd_rentabilidad';
}

/**
 * Crea la tabla personalizada al activar el plugin.
 *
 * @return void
 */
function fkoffd_rent_activate() {
	global $wpdb;

	$table_name      = fkoffd_rent_table_name();
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table_name} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		proyecto varchar(160) NOT NULL,
		cliente varchar(120) NOT NULL,
		tipo_servicio varchar(60) NOT NULL,
		ingreso_pactado decimal(12,2) NOT NULL DEFAULT 0.00,
		costo_externo decimal(12,2) NOT NULL DEFAULT 0.00,
		horas_reales decimal(8,2) NOT NULL DEFAULT 0.00,
		costo_hora decimal(10,2) NOT NULL DEFAULT 0.00,
		estado varchar(40) NOT NULL DEFAULT 'En curso',
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY  (id)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	update_option( 'fkoffd_rent_db_version', FKOFFD_RENT_VERSION );
}
register_activation_hook( __FILE__, 'fkoffd_rent_activate' );

/**
 * Inicializa la pantalla de administración y verifica la tabla si hiciera falta.
 *
 * @return void
 */
function fkoffd_rent_init() {
	if ( is_admin() ) {
		if ( get_option( 'fkoffd_rent_db_version' ) !== FKOFFD_RENT_VERSION ) {
			fkoffd_rent_activate();
		}
		$admin = new FKOFFD_Rentabilidad_Admin();
		$admin->register();
	}
}
add_action( 'plugins_loaded', 'fkoffd_rent_init' );
