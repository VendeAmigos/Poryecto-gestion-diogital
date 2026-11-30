<?php
/**
 * Script auxiliar para importar recursos gráficos a la Biblioteca de Medios y publicar
 * la plantilla de inicio FK OFF D en Elementor.
 * Uso en contenedor: php /var/www/html/wp-content/.fkoffd-staging/import-page.php
 */

require '/var/www/html/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

/**
 * Importa una imagen local a la Biblioteca de Medios evitando duplicados.
 *
 * @param string $tmp_path  Ruta en staging.
 * @param string $asset_key Clave única del recurso.
 * @param string $title     Título legible en WordPress.
 * @return array{id:int,url:string}
 */
function fkoffd_ensure_media_asset( $tmp_path, $asset_key, $title ) {
	$existing = get_posts(
		array(
			'post_type'      => 'attachment',
			'posts_per_page' => 1,
			'post_status'    => 'inherit',
			'meta_key'       => '_fkoffd_asset_key',
			'meta_value'     => $asset_key,
		)
	);

	if ( ! empty( $existing ) ) {
		$att_id = (int) $existing[0]->ID;
		return array(
			'id'  => $att_id,
			'url' => (string) wp_get_attachment_url( $att_id ),
		);
	}

	if ( ! file_exists( $tmp_path ) ) {
		return array( 'id' => 0, 'url' => '' );
	}

	$upload_dir = wp_upload_dir();
	wp_mkdir_p( $upload_dir['path'] );
	$filename  = basename( $tmp_path );
	$dest_file = trailingslashit( $upload_dir['path'] ) . $filename;
	copy( $tmp_path, $dest_file );

	$filetype   = wp_check_filetype( $filename, null );
	$attachment = array(
		'guid'           => trailingslashit( $upload_dir['url'] ) . $filename,
		'post_mime_type' => $filetype['type'] ? $filetype['type'] : 'image/jpeg',
		'post_title'     => $title,
		'post_content'   => '',
		'post_status'    => 'inherit',
	);

	$att_id = wp_insert_attachment( $attachment, $dest_file );
	if ( is_wp_error( $att_id ) || ! $att_id ) {
		return array( 'id' => 0, 'url' => '' );
	}

	$meta = wp_generate_attachment_metadata( $att_id, $dest_file );
	wp_update_attachment_metadata( $att_id, $meta );
	update_post_meta( $att_id, '_fkoffd_asset_key', $asset_key );

	return array(
		'id'  => (int) $att_id,
		'url' => (string) wp_get_attachment_url( $att_id ),
	);
}

$stage = '/var/www/html/wp-content/.fkoffd-staging';
$img_chrome = fkoffd_ensure_media_asset( $stage . '/fkoffd-hero-chrome.png', 'fkoffd_hero_chrome_png', 'FK OFF D — Escultura Cromo 3D' );
$img_riso   = fkoffd_ensure_media_asset( $stage . '/fkoffd-riso-halftone.jpg', 'fkoffd_riso_halftone', 'FK OFF D — Risografía Halftone' );
$img_3d     = fkoffd_ensure_media_asset( $stage . '/fkoffd-showcase-3d.jpg', 'fkoffd_showcase_3d', 'FK OFF D — Visor Escultórico 3D' );
$img_prints = fkoffd_ensure_media_asset( $stage . '/fkoffd-branding-prints.jpg', 'fkoffd_branding_prints', 'FK OFF D — Branding y Prints' );

$raw = file_get_contents( $stage . '/fkoffd-inicio.json' );
$raw = str_replace(
	array( '{{FKOFFD_IMG_CHROME}}', '{{FKOFFD_IMG_RISO}}' ),
	array( esc_url_raw( $img_chrome['url'] ), esc_url_raw( $img_riso['url'] ) ),
	$raw
);

$tpl = json_decode( $raw, true );

if ( ! is_array( $tpl ) || ! isset( $tpl['content'] ) ) {
	fwrite( STDERR, "JSON Elementor inválido.\n" );
	exit( 1 );
}

$replace_images = function ( &$elements ) use ( &$replace_images, $img_3d, $img_prints ) {
	foreach ( $elements as &$el ) {
		if ( isset( $el['id'] ) && 'fkimg3d' === $el['id'] && $img_3d['id'] > 0 ) {
			$el['settings']['image'] = $img_3d;
		}
		if ( isset( $el['id'] ) && 'fkimgpr' === $el['id'] && $img_prints['id'] > 0 ) {
			$el['settings']['image'] = $img_prints;
		}
		if ( ! empty( $el['elements'] ) && is_array( $el['elements'] ) ) {
			$replace_images( $el['elements'] );
		}
	}
};
$replace_images( $tpl['content'] );

$existing = get_page_by_path( 'inicio-fkoffd' );
$post_args = array(
	'post_title'   => 'Inicio',
	'post_name'    => 'inicio-fkoffd',
	'post_status'  => 'publish',
	'post_type'    => 'page',
	'post_content' => '',
);

if ( $existing ) {
	$post_args['ID'] = $existing->ID;
	$page_id         = wp_update_post( $post_args );
} else {
	$page_id = wp_insert_post( $post_args );
}

if ( is_wp_error( $page_id ) || ! $page_id ) {
	fwrite( STDERR, "No se pudo crear o actualizar la página de inicio.\n" );
	exit( 1 );
}

update_post_meta( $page_id, '_elementor_edit_mode', 'builder' );
update_post_meta( $page_id, '_elementor_template_type', 'wp-page' );
update_post_meta( $page_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.25.0' );
update_post_meta( $page_id, '_wp_page_template', 'elementor_canvas' );
update_post_meta( $page_id, '_elementor_page_settings', array( 'hide_title' => 'yes' ) );
update_post_meta( $page_id, '_elementor_data', wp_slash( wp_json_encode( $tpl['content'] ) ) );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $page_id );

echo "Página Inicio ID={$page_id} publicada (Chrome ID={$img_chrome['id']}, Riso ID={$img_riso['id']}, 3D ID={$img_3d['id']}, Prints ID={$img_prints['id']}).\n";
