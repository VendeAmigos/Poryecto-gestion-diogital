<?php
/**
 * Pantalla de administración y operaciones CRUD para Rentabilidad por Proyecto.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FKOFFD_Rentabilidad_Admin {

	const MENU_SLUG = 'fkoffd-rentabilidad';

	/**
	 * Registra los hooks de menú, estilos y acciones en admin.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_fkoffd_rent_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_fkoffd_rent_delete', array( $this, 'handle_delete' ) );
	}

	/**
	 * Registra la entrada del menú en el escritorio de WordPress.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_menu_page(
			'Rentabilidad FK OFF D',
			'Rentabilidad FK OFF D',
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-chart-line',
			26
		);
	}

	/**
	 * Carga el CSS del panel solo dentro de la pantalla del plugin.
	 *
	 * @param string $hook_suffix Sufijo de página actual.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'fkoffd-rent-admin',
			FKOFFD_RENT_URL . 'assets/admin.css',
			array(),
			FKOFFD_RENT_VERSION
		);
	}

	/**
	 * Catálogo permitido de tipos de servicio.
	 *
	 * @return array<int, string>
	 */
	private function get_service_types() {
		return array(
			'Branding + Web',
			'Visualizador 3D',
			'E-commerce / Prints',
			'Infraestructura VPS',
		);
	}

	/**
	 * Catálogo permitido de estados del proyecto.
	 *
	 * @return array<int, string>
	 */
	private function get_statuses() {
		return array(
			'En curso',
			'Entregado',
			'Cerrado',
		);
	}

	/**
	 * Procesa el guardado (crear o actualizar) verificando permisos, nonce y datos.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para realizar esta acción.', 'fkoffd-rentabilidad' ), 403 );
		}

		check_admin_referer( 'fkoffd_rent_save_action', 'fkoffd_rent_nonce' );

		$record_id       = isset( $_POST['record_id'] ) ? absint( $_POST['record_id'] ) : 0;
		$proyecto        = isset( $_POST['proyecto'] ) ? sanitize_text_field( wp_unslash( $_POST['proyecto'] ) ) : '';
		$cliente         = isset( $_POST['cliente'] ) ? sanitize_text_field( wp_unslash( $_POST['cliente'] ) ) : '';
		$tipo_servicio   = isset( $_POST['tipo_servicio'] ) ? sanitize_text_field( wp_unslash( $_POST['tipo_servicio'] ) ) : '';
		$estado          = isset( $_POST['estado'] ) ? sanitize_text_field( wp_unslash( $_POST['estado'] ) ) : '';
		$ingreso_raw     = isset( $_POST['ingreso_pactado'] ) ? floatval( wp_unslash( $_POST['ingreso_pactado'] ) ) : -1;
		$externo_raw     = isset( $_POST['costo_externo'] ) ? floatval( wp_unslash( $_POST['costo_externo'] ) ) : -1;
		$horas_raw       = isset( $_POST['horas_reales'] ) ? floatval( wp_unslash( $_POST['horas_reales'] ) ) : -1;
		$costo_hora_raw  = isset( $_POST['costo_hora'] ) ? floatval( wp_unslash( $_POST['costo_hora'] ) ) : -1;

		if ( '' === $proyecto || '' === $cliente ) {
			$this->redirect_with_notice( 'error', 'El nombre del proyecto y del artista/cliente son obligatorios.' );
		}

		if ( $ingreso_raw < 0 || $externo_raw < 0 || $horas_raw < 0 || $costo_hora_raw < 0 ) {
			$this->redirect_with_notice( 'error', 'Los importes y las horas no pueden ser negativos.' );
		}

		if ( ! in_array( $tipo_servicio, $this->get_service_types(), true ) ) {
			$tipo_servicio = 'Branding + Web';
		}

		if ( ! in_array( $estado, $this->get_statuses(), true ) ) {
			$estado = 'En curso';
		}

		global $wpdb;
		$table_name = fkoffd_rent_table_name();

		$data = array(
			'proyecto'        => mb_substr( $proyecto, 0, 160 ),
			'cliente'         => mb_substr( $cliente, 0, 120 ),
			'tipo_servicio'   => $tipo_servicio,
			'ingreso_pactado' => round( $ingreso_raw, 2 ),
			'costo_externo'   => round( $externo_raw, 2 ),
			'horas_reales'    => round( $horas_raw, 2 ),
			'costo_hora'      => round( $costo_hora_raw, 2 ),
			'estado'          => $estado,
		);
		$formats = array( '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%s' );

		if ( $record_id > 0 ) {
			$updated = $wpdb->update(
				$table_name,
				$data,
				array( 'id' => $record_id ),
				$formats,
				array( '%d' )
			);

			if ( false === $updated ) {
				$this->redirect_with_notice( 'error', 'Ocurrió un error al actualizar el proyecto.' );
			}
			$this->redirect_with_notice( 'updated', 'Proyecto actualizado correctamente.' );
		} else {
			$inserted = $wpdb->insert( $table_name, $data, $formats );
			if ( false === $inserted ) {
				$this->redirect_with_notice( 'error', 'Ocurrió un error al guardar el proyecto.' );
			}
			$this->redirect_with_notice( 'saved', 'Proyecto guardado y calculado correctamente.' );
		}
	}

	/**
	 * Elimina un registro verificando permisos y nonce individual.
	 *
	 * @return void
	 */
	public function handle_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para eliminar registros.', 'fkoffd-rentabilidad' ), 403 );
		}

		$record_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'fkoffd_rent_delete_' . $record_id );

		if ( $record_id > 0 ) {
			global $wpdb;
			$wpdb->delete(
				fkoffd_rent_table_name(),
				array( 'id' => $record_id ),
				array( '%d' )
			);
		}

		$this->redirect_with_notice( 'deleted', 'Proyecto eliminado correctamente.' );
	}

	/**
	 * Redirige de vuelta a la pantalla del plugin con un mensaje seguro.
	 *
	 * @param string $type    Tipo de aviso (saved, updated, deleted, error).
	 * @param string $message Texto del mensaje.
	 * @return void
	 */
	private function redirect_with_notice( $type, $message ) {
		$url = add_query_arg(
			array(
				'page'          => self::MENU_SLUG,
				'fk_notice'     => $type,
				'fk_message'    => rawurlencode( $message ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Renderiza la interfaz completa del plugin en español.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado: solo administradores.', 'fkoffd-rentabilidad' ), 403 );
		}

		global $wpdb;
		$table_name = fkoffd_rent_table_name();

		$editing_row = null;
		$edit_id     = isset( $_GET['edit_id'] ) ? absint( $_GET['edit_id'] ) : 0;
		if ( $edit_id > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$editing_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE id = %d", $edit_id ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows    = $wpdb->get_results( "SELECT * FROM {$table_name} ORDER BY id DESC" );
		$summary = FKOFFD_Rentabilidad_Calculator::calculate_summary( $rows );

		$notice_type    = isset( $_GET['fk_notice'] ) ? sanitize_key( wp_unslash( $_GET['fk_notice'] ) ) : '';
		$notice_message = isset( $_GET['fk_message'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['fk_message'] ) ) ) : '';
		?>
		<div class="wrap fkoffd-wrap">
			<div class="fkoffd-header">
				<div>
					<span class="fkoffd-eyebrow">FK OFF D • AFÓTICA</span>
					<h1>Control de Rentabilidad por Proyecto</h1>
					<p class="fkoffd-subtitle">Mide utilidad neta real, margen (%) e ingreso neto por hora de cada proyecto para artistas y estudios.</p>
				</div>
			</div>

			<?php if ( '' !== $notice_type && '' !== $notice_message ) : ?>
				<div class="notice <?php echo ( 'error' === $notice_type ) ? 'notice-error' : 'notice-success'; ?> is-dismissible">
					<p><?php echo esc_html( $notice_message ); ?></p>
				</div>
			<?php endif; ?>

			<div class="fkoffd-kpi-grid">
				<div class="fkoffd-kpi-card">
					<span class="fkoffd-kpi-label">Ingresos Pactados</span>
					<strong class="fkoffd-kpi-value">$<?php echo esc_html( number_format( $summary['total_ingresos'], 2, '.', ',' ) ); ?> MXN</strong>
					<span class="fkoffd-kpi-meta"><?php echo esc_html( (string) $summary['total_proyectos'] ); ?> proyecto(s) registrado(s)</span>
				</div>
				<div class="fkoffd-kpi-card">
					<span class="fkoffd-kpi-label">Costos Totales (Externos + Horas)</span>
					<strong class="fkoffd-kpi-value">$<?php echo esc_html( number_format( $summary['total_costos'], 2, '.', ',' ) ); ?> MXN</strong>
					<span class="fkoffd-kpi-meta"><?php echo esc_html( number_format( $summary['total_horas'], 2, '.', ',' ) ); ?> horas invertidas</span>
				</div>
				<div class="fkoffd-kpi-card <?php echo ( $summary['total_utilidad'] < 0 ) ? 'is-danger' : 'is-accent'; ?>">
					<span class="fkoffd-kpi-label">Utilidad Neta Acumulada</span>
					<strong class="fkoffd-kpi-value">$<?php echo esc_html( number_format( $summary['total_utilidad'], 2, '.', ',' ) ); ?> MXN</strong>
					<span class="fkoffd-kpi-meta">Margen global: <?php echo esc_html( number_format( $summary['margen_global'], 2, '.', ',' ) ); ?>%</span>
				</div>
				<div class="fkoffd-kpi-card <?php echo ( $summary['alertas_activas'] > 0 ) ? 'is-warning' : ''; ?>">
					<span class="fkoffd-kpi-label">Alertas de Margen / Pérdida</span>
					<strong class="fkoffd-kpi-value"><?php echo esc_html( (string) $summary['alertas_activas'] ); ?></strong>
					<span class="fkoffd-kpi-meta">Umbral saludable: ≥ 20.00%</span>
				</div>
			</div>

			<div class="fkoffd-panel">
				<h2><?php echo $editing_row ? 'Editar proyecto #' . esc_html( (string) $editing_row->id ) : 'Registrar nuevo proyecto'; ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fkoffd-form-grid">
					<input type="hidden" name="action" value="fkoffd_rent_save" />
					<input type="hidden" name="record_id" value="<?php echo esc_attr( $editing_row ? (string) $editing_row->id : '0' ); ?>" />
					<?php wp_nonce_field( 'fkoffd_rent_save_action', 'fkoffd_rent_nonce' ); ?>

					<div class="fkoffd-field">
						<label for="proyecto">Nombre del proyecto *</label>
						<input type="text" id="proyecto" name="proyecto" required maxlength="160"
							value="<?php echo esc_attr( $editing_row ? $editing_row->proyecto : '' ); ?>"
							placeholder="Ej. Galería Nómada — Web + Branding" />
					</div>

					<div class="fkoffd-field">
						<label for="cliente">Artista o estudio cliente *</label>
						<input type="text" id="cliente" name="cliente" required maxlength="120"
							value="<?php echo esc_attr( $editing_row ? $editing_row->cliente : '' ); ?>"
							placeholder="Ej. Sofía Martínez (Escultora)" />
					</div>

					<div class="fkoffd-field">
						<label for="tipo_servicio">Tipo de servicio</label>
						<select id="tipo_servicio" name="tipo_servicio">
							<?php foreach ( $this->get_service_types() as $type ) : ?>
								<option value="<?php echo esc_attr( $type ); ?>" <?php selected( $editing_row ? $editing_row->tipo_servicio : '', $type ); ?>>
									<?php echo esc_html( $type ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="fkoffd-field">
						<label for="estado">Estado</label>
						<select id="estado" name="estado">
							<?php foreach ( $this->get_statuses() as $st ) : ?>
								<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $editing_row ? $editing_row->estado : '', $st ); ?>>
									<?php echo esc_html( $st ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="fkoffd-field">
						<label for="ingreso_pactado">Ingreso pactado (MXN) *</label>
						<input type="number" id="ingreso_pactado" name="ingreso_pactado" step="0.01" min="0" required
							value="<?php echo esc_attr( $editing_row ? (string) $editing_row->ingreso_pactado : '' ); ?>"
							placeholder="15000.00" />
					</div>

					<div class="fkoffd-field">
						<label for="costo_externo">Costos externos (Dominio, VPS, fotos — MXN) *</label>
						<input type="number" id="costo_externo" name="costo_externo" step="0.01" min="0" required
							value="<?php echo esc_attr( $editing_row ? (string) $editing_row->costo_externo : '' ); ?>"
							placeholder="1210.00" />
					</div>

					<div class="fkoffd-field">
						<label for="horas_reales">Horas reales invertidas *</label>
						<input type="number" id="horas_reales" name="horas_reales" step="0.01" min="0" required
							value="<?php echo esc_attr( $editing_row ? (string) $editing_row->horas_reales : '' ); ?>"
							placeholder="25.00" />
					</div>

					<div class="fkoffd-field">
						<label for="costo_hora">Costo operativo por hora (MXN/h) *</label>
						<input type="number" id="costo_hora" name="costo_hora" step="0.01" min="0" required
							value="<?php echo esc_attr( $editing_row ? (string) $editing_row->costo_hora : '220.00' ); ?>"
							placeholder="220.00" />
					</div>

					<div class="fkoffd-form-actions">
						<button type="submit" class="button button-primary fkoffd-btn-primary">
							<?php echo $editing_row ? 'Actualizar proyecto' : 'Guardar y calcular rentabilidad'; ?>
						</button>
						<?php if ( $editing_row ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>" class="button">Cancelar edición</a>
						<?php endif; ?>
					</div>
				</form>
			</div>

			<div class="fkoffd-panel">
				<h2>Proyectos registrados y resultados</h2>
				<?php if ( empty( $rows ) ) : ?>
					<p class="fkoffd-empty">Todavía no hay proyectos capturados. Registra tu primer proyecto arriba para calcular utilidad, margen y valor por hora.</p>
				<?php else : ?>
					<div class="fkoffd-table-scroll">
						<table class="wp-list-table widefat fixed striped fkoffd-table">
							<thead>
								<tr>
									<th>Proyecto / Cliente</th>
									<th>Servicio / Estado</th>
									<th>Ingreso</th>
									<th>Ext. + Mano Obra</th>
									<th>Costo Total</th>
									<th>Utilidad Neta</th>
									<th>Margen %</th>
									<th>Neto / Hora</th>
									<th>Aviso</th>
									<th>Acciones</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $rows as $row ) : ?>
									<?php
									$calc       = FKOFFD_Rentabilidad_Calculator::calculate_project(
										$row->ingreso_pactado,
										$row->costo_externo,
										$row->horas_reales,
										$row->costo_hora
									);
									$edit_url   = add_query_arg(
										array(
											'page'    => self::MENU_SLUG,
											'edit_id' => absint( $row->id ),
										),
										admin_url( 'admin.php' )
									);
									$delete_url = wp_nonce_url(
										add_query_arg(
											array(
												'action' => 'fkoffd_rent_delete',
												'id'     => absint( $row->id ),
											),
											admin_url( 'admin-post.php' )
										),
										'fkoffd_rent_delete_' . absint( $row->id )
									);
									?>
									<tr>
										<td>
											<strong><?php echo esc_html( $row->proyecto ); ?></strong><br />
											<span class="fkoffd-muted"><?php echo esc_html( $row->cliente ); ?></span>
										</td>
										<td>
											<?php echo esc_html( $row->tipo_servicio ); ?><br />
											<span class="fkoffd-pill"><?php echo esc_html( $row->estado ); ?></span>
										</td>
										<td>$<?php echo esc_html( number_format( (float) $row->ingreso_pactado, 2, '.', ',' ) ); ?></td>
										<td>
											$<?php echo esc_html( number_format( (float) $row->costo_externo, 2, '.', ',' ) ); ?> +
											$<?php echo esc_html( number_format( $calc['costo_mano_obra'], 2, '.', ',' ) ); ?><br />
											<span class="fkoffd-muted">(<?php echo esc_html( number_format( (float) $row->horas_reales, 2, '.', ',' ) ); ?> h × $<?php echo esc_html( number_format( (float) $row->costo_hora, 2, '.', ',' ) ); ?>)</span>
										</td>
										<td><strong>$<?php echo esc_html( number_format( $calc['costo_total'], 2, '.', ',' ) ); ?></strong></td>
										<td class="<?php echo ( $calc['utilidad_neta'] < 0 ) ? 'fkoffd-text-danger' : 'fkoffd-text-success'; ?>">
											<strong>$<?php echo esc_html( number_format( $calc['utilidad_neta'], 2, '.', ',' ) ); ?></strong>
										</td>
										<td><strong><?php echo esc_html( number_format( $calc['margen_pct'], 2, '.', ',' ) ); ?>%</strong></td>
										<td>$<?php echo esc_html( number_format( $calc['ingreso_neto_hora'], 2, '.', ',' ) ); ?>/h</td>
										<td>
											<span class="fkoffd-badge fkoffd-badge-<?php echo esc_attr( $calc['alerta_nivel'] ); ?>">
												<?php echo esc_html( $calc['alerta_texto'] ); ?>
											</span>
										</td>
										<td class="fkoffd-actions-cell">
											<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Editar</a>
											<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small fkoffd-btn-delete" onclick="return confirm('¿Seguro que deseas eliminar este proyecto?');">Borrar</a>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}
}
