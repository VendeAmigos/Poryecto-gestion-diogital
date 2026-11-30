<?php
/**
 * Plugin Name:       FK OFF D — Monitor de Campañas Meta Ads & ROAS
 * Plugin URI:        https://fkoffd.com
 * Description:       Administra campañas de Meta Ads para artistas visuales y estudios creativos; calcula CPL, tasa de cierre (%), ROAS y beneficio neto de pauta.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Reynaldo Daniel de Loera Guerrero (FK OFF D)
 * Author URI:        https://fkoffd.com
 * Text Domain:       fkoffd-meta-ads
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FKOFFD_ADS_VERSION', '1.0.0' );
define( 'FKOFFD_ADS_PATH', plugin_dir_path( __FILE__ ) );
define( 'FKOFFD_ADS_URL', plugin_dir_url( __FILE__ ) );

require_once FKOFFD_ADS_PATH . 'includes/class-calculator.php';
require_once FKOFFD_ADS_PATH . 'includes/class-admin-page.php';

/**
 * Devuelve el nombre de la tabla personalizada en la base de datos.
 *
 * @return string
 */
function fkoffd_ads_table_name() {
	global $wpdb;
	return $wpdb->prefix . 'fkoffd_meta_ads';
}

/**
 * Crea la tabla personalizada al activar el plugin.
 *
 * @return void
 */
function fkoffd_ads_activate() {
	global $wpdb;

	$table_name      = fkoffd_ads_table_name();
	$charset_collate = $wpdb->get_charset_collate();

	$sql = "CREATE TABLE {$table_name} (
		id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
		campana varchar(160) NOT NULL,
		cliente_artista varchar(120) NOT NULL,
		objetivo varchar(60) NOT NULL,
		inversion_mxn decimal(12,2) NOT NULL DEFAULT 0.00,
		leads_recibidos int(11) unsigned NOT NULL DEFAULT 0,
		ventas_cerradas int(11) unsigned NOT NULL DEFAULT 0,
		ingresos_mxn decimal(12,2) NOT NULL DEFAULT 0.00,
		estado varchar(40) NOT NULL DEFAULT 'Activa',
		created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
		updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY  (id)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql );
	update_option( 'fkoffd_ads_db_version', FKOFFD_ADS_VERSION );
}
register_activation_hook( __FILE__, 'fkoffd_ads_activate' );

/**
 * Inicializa la pantalla de administración y verifica la tabla si hiciera falta.
 *
 * @return void
 */
function fkoffd_ads_init() {
	if ( is_admin() ) {
		if ( get_option( 'fkoffd_ads_db_version' ) !== FKOFFD_ADS_VERSION ) {
			fkoffd_ads_activate();
		}
		$admin = new FKOFFD_MetaAds_Admin();
		$admin->register();
	}
}
add_action( 'plugins_loaded', 'fkoffd_ads_init' );
