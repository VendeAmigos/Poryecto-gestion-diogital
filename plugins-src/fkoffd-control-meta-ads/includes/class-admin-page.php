<?php
/**
 * Pantalla de administración y operaciones CRUD para el Monitor de Campañas Meta Ads & ROAS.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FKOFFD_MetaAds_Admin {

	const MENU_SLUG = 'fkoffd-meta-ads';

	/**
	 * Registra los hooks de menú, estilos y acciones en admin.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_fkoffd_ads_save', array( $this, 'handle_save' ) );
		add_action( 'admin_post_fkoffd_ads_delete', array( $this, 'handle_delete' ) );
	}

	/**
	 * Registra la entrada del menú en el escritorio de WordPress.
	 *
	 * @return void
	 */
	public function add_menu_page() {
		add_menu_page(
			'Meta Ads FK OFF D',
			'Meta Ads FK OFF D',
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' ),
			'dashicons-megaphone',
			27
		);
	}

	/**
	 * Carga los estilos del plugin exclusivamente en su página.
	 *
	 * @param string $hook_suffix Sufijo de página actual.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'toplevel_page_' . self::MENU_SLUG !== $hook_suffix ) {
			return;
		}
		wp_enqueue_style(
			'fkoffd-ads-admin',
			FKOFFD_ADS_URL . 'assets/admin.css',
			array(),
			FKOFFD_ADS_VERSION
		);
	}

	/**
	 * Catálogo permitido de objetivos de campaña.
	 *
	 * @return array<int, string>
	 */
	private function get_objectives() {
		return array(
			'Venta de Obra / Prints',
			'Comisiones',
			'Tráfico a Catálogo 3D',
			'Captación de Galerías',
		);
	}

	/**
	 * Catálogo permitido de estados de campaña.
	 *
	 * @return array<int, string>
	 */
	private function get_statuses() {
		return array(
			'Activa',
			'Pausada',
			'Finalizada',
		);
	}

	/**
	 * Procesa el alta o edición de campaña validando permisos, nonce y entradas.
	 *
	 * @return void
	 */
	public function handle_save() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para realizar esta acción.', 'fkoffd-meta-ads' ), 403 );
		}

		check_admin_referer( 'fkoffd_ads_save_action', 'fkoffd_ads_nonce' );

		$record_id       = isset( $_POST['record_id'] ) ? absint( $_POST['record_id'] ) : 0;
		$campana         = isset( $_POST['campana'] ) ? sanitize_text_field( wp_unslash( $_POST['campana'] ) ) : '';
		$cliente_artista = isset( $_POST['cliente_artista'] ) ? sanitize_text_field( wp_unslash( $_POST['cliente_artista'] ) ) : '';
		$objetivo        = isset( $_POST['objetivo'] ) ? sanitize_text_field( wp_unslash( $_POST['objetivo'] ) ) : '';
		$estado          = isset( $_POST['estado'] ) ? sanitize_text_field( wp_unslash( $_POST['estado'] ) ) : '';
		$inversion_raw   = isset( $_POST['inversion_mxn'] ) ? floatval( wp_unslash( $_POST['inversion_mxn'] ) ) : -1;
		$leads_raw       = isset( $_POST['leads_recibidos'] ) ? intval( wp_unslash( $_POST['leads_recibidos'] ) ) : -1;
		$ventas_raw      = isset( $_POST['ventas_cerradas'] ) ? intval( wp_unslash( $_POST['ventas_cerradas'] ) ) : -1;
		$ingresos_raw    = isset( $_POST['ingresos_mxn'] ) ? floatval( wp_unslash( $_POST['ingresos_mxn'] ) ) : -1;

		if ( '' === $campana || '' === $cliente_artista ) {
			$this->redirect_with_notice( 'error', 'El nombre de la campaña y el artista o estudio son obligatorios.' );
		}

		if ( $inversion_raw < 0 || $leads_raw < 0 || $ventas_raw < 0 || $ingresos_raw < 0 ) {
			$this->redirect_with_notice( 'error', 'Los montos, leads y ventas no pueden ser negativos.' );
		}

		if ( ! in_array( $objetivo, $this->get_objectives(), true ) ) {
			$objetivo = 'Venta de Obra / Prints';
		}

		if ( ! in_array( $estado, $this->get_statuses(), true ) ) {
			$estado = 'Activa';
		}

		global $wpdb;
		$table_name = fkoffd_ads_table_name();

		$data = array(
			'campana'         => mb_substr( $campana, 0, 160 ),
			'cliente_artista' => mb_substr( $cliente_artista, 0, 120 ),
			'objetivo'        => $objetivo,
			'inversion_mxn'   => round( $inversion_raw, 2 ),
			'leads_recibidos' => $leads_raw,
			'ventas_cerradas' => $ventas_raw,
			'ingresos_mxn'    => round( $ingresos_raw, 2 ),
			'estado'          => $estado,
		);
		$formats = array( '%s', '%s', '%s', '%f', '%d', '%d', '%f', '%s' );

		if ( $record_id > 0 ) {
			$updated = $wpdb->update(
				$table_name,
				$data,
				array( 'id' => $record_id ),
				$formats,
				array( '%d' )
			);

			if ( false === $updated ) {
				$this->redirect_with_notice( 'error', 'No se pudo actualizar la campaña.' );
			}
			$this->redirect_with_notice( 'updated', 'Campaña actualizada correctamente.' );
		} else {
			$inserted = $wpdb->insert( $table_name, $data, $formats );
			if ( false === $inserted ) {
				$this->redirect_with_notice( 'error', 'No se pudo guardar la campaña.' );
			}
			$this->redirect_with_notice( 'saved', 'Campaña guardada y métricas calculadas correctamente.' );
		}
	}

	/**
	 * Elimina una campaña verificando permisos y nonce individual.
	 *
	 * @return void
	 */
	public function handle_delete() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'No tienes permisos suficientes para eliminar campañas.', 'fkoffd-meta-ads' ), 403 );
		}

		$record_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
		check_admin_referer( 'fkoffd_ads_delete_' . $record_id );

		if ( $record_id > 0 ) {
			global $wpdb;
			$wpdb->delete(
				fkoffd_ads_table_name(),
				array( 'id' => $record_id ),
				array( '%d' )
			);
		}

		$this->redirect_with_notice( 'deleted', 'Campaña eliminada correctamente.' );
	}

	/**
	 * Redirige con notificación segura.
	 *
	 * @param string $type    Tipo de aviso.
	 * @param string $message Mensaje.
	 * @return void
	 */
	private function redirect_with_notice( $type, $message ) {
		$url = add_query_arg(
			array(
				'page'       => self::MENU_SLUG,
				'fk_notice'  => $type,
				'fk_message' => rawurlencode( $message ),
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $url );
		exit;
	}

	/**
	 * Renderiza la pantalla completa en español.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Acceso denegado: solo administradores.', 'fkoffd-meta-ads' ), 403 );
		}

		global $wpdb;
		$table_name = fkoffd_ads_table_name();

		$editing_row = null;
		$edit_id     = isset( $_GET['edit_id'] ) ? absint( $_GET['edit_id'] ) : 0;
		if ( $edit_id > 0 ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$editing_row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table_name} WHERE id = %d", $edit_id ) );
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows    = $wpdb->get_results( "SELECT * FROM {$table_name} ORDER BY id DESC" );
		$summary = FKOFFD_MetaAds_Calculator::calculate_summary( $rows );

		$notice_type    = isset( $_GET['fk_notice'] ) ? sanitize_key( wp_unslash( $_GET['fk_notice'] ) ) : '';
		$notice_message = isset( $_GET['fk_message'] ) ? sanitize_text_field( rawurldecode( wp_unslash( $_GET['fk_message'] ) ) ) : '';
		?>
		<div class="wrap fkoffd-ads-wrap">
			<div class="fkoffd-ads-header">
				<div>
					<span class="fkoffd-ads-eyebrow">FK OFF D • CONVERSIÓN EN META ADS</span>
					<h1>Monitor de Campañas Meta Ads &amp; ROAS</h1>
					<p class="fkoffd-ads-subtitle">Evalúa CPL, tasa de cierre (%), ROAS y beneficio neto de pauta de tus campañas para artistas y estudios.</p>
				</div>
			</div>

			<?php if ( '' !== $notice_type && '' !== $notice_message ) : ?>
				<div class="notice <?php echo ( 'error' === $notice_type ) ? 'notice-error' : 'notice-success'; ?> is-dismissible">
					<p><?php echo esc_html( $notice_message ); ?></p>
				</div>
			<?php endif; ?>

			<div class="fkoffd-ads-kpi-grid">
				<div class="fkoffd-ads-kpi-card">
					<span class="fkoffd-ads-kpi-label">Inversión Total en Pauta</span>
					<strong class="fkoffd-ads-kpi-value">$<?php echo esc_html( number_format( $summary['total_inversion'], 2, '.', ',' ) ); ?> MXN</strong>
					<span class="fkoffd-ads-kpi-meta"><?php echo esc_html( (string) $summary['total_campanas'] ); ?> campaña(s) | CPL global: $<?php echo esc_html( number_format( $summary['cpl_global'], 2, '.', ',' ) ); ?></span>
				</div>
				<div class="fkoffd-ads-kpi-card">
					<span class="fkoffd-ads-kpi-label">Ingresos Atribuidos</span>
					<strong class="fkoffd-ads-kpi-value">$<?php echo esc_html( number_format( $summary['total_ingresos'], 2, '.', ',' ) ); ?> MXN</strong>
					<span class="fkoffd-ads-kpi-meta"><?php echo esc_html( (string) $summary['total_leads'] ); ?> leads / <?php echo esc_html( (string) $summary['total_ventas'] ); ?> ventas</span>
				</div>
				<div class="fkoffd-ads-kpi-card is-accent">
					<span class="fkoffd-ads-kpi-label">ROAS Global Ponderado</span>
					<strong class="fkoffd-ads-kpi-value"><?php echo esc_html( number_format( $summary['roas_global'], 2, '.', ',' ) ); ?>x</strong>
					<span class="fkoffd-ads-kpi-meta">Beneficio pauta: $<?php echo esc_html( number_format( $summary['beneficio_total'], 2, '.', ',' ) ); ?> MXN</span>
				</div>
				<div class="fkoffd-ads-kpi-card <?php echo ( $summary['alertas_criticas'] > 0 ) ? 'is-warning' : ''; ?>">
					<span class="fkoffd-ads-kpi-label">Campañas con Alerta</span>
					<strong class="fkoffd-ads-kpi-value"><?php echo esc_html( (string) $summary['alertas_criticas'] ); ?></strong>
					<span class="fkoffd-ads-kpi-meta">Meta recomendada: ROAS ≥ 2.50x</span>
				</div>
			</div>

			<div class="fkoffd-ads-panel">
				<h2><?php echo $editing_row ? 'Editar campaña #' . esc_html( (string) $editing_row->id ) : 'Registrar nueva campaña Meta Ads'; ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="fkoffd-ads-form-grid">
					<input type="hidden" name="action" value="fkoffd_ads_save" />
					<input type="hidden" name="record_id" value="<?php echo esc_attr( $editing_row ? (string) $editing_row->id : '0' ); ?>" />
					<?php wp_nonce_field( 'fkoffd_ads_save_action', 'fkoffd_ads_nonce' ); ?>

					<div class="fkoffd-ads-field">
						<label for="campana">Nombre de la campaña *</label>
						<input type="text" id="campana" name="campana" required maxlength="160"
							value="<?php echo esc_attr( $editing_row ? $editing_row->campana : '' ); ?>"
							placeholder="Ej. Prints Edición Limitada — Noviembre" />
					</div>

					<div class="fkoffd-ads-field">
						<label for="cliente_artista">Artista o estudio *</label>
						<input type="text" id="cliente_artista" name="cliente_artista" required maxlength="120"
							value="<?php echo esc_attr( $editing_row ? $editing_row->cliente_artista : '' ); ?>"
							placeholder="Ej. Luna Gráfica" />
					</div>

					<div class="fkoffd-ads-field">
						<label for="objetivo">Objetivo</label>
						<select id="objetivo" name="objetivo">
							<?php foreach ( $this->get_objectives() as $obj ) : ?>
								<option value="<?php echo esc_attr( $obj ); ?>" <?php selected( $editing_row ? $editing_row->objetivo : '', $obj ); ?>>
									<?php echo esc_html( $obj ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="fkoffd-ads-field">
						<label for="estado">Estado</label>
						<select id="estado" name="estado">
							<?php foreach ( $this->get_statuses() as $st ) : ?>
								<option value="<?php echo esc_attr( $st ); ?>" <?php selected( $editing_row ? $editing_row->estado : '', $st ); ?>>
									<?php echo esc_html( $st ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>

					<div class="fkoffd-ads-field">
						<label for="inversion_mxn">Inversión en pauta (MXN) *</label>
						<input type="number" id="inversion_mxn" name="inversion_mxn" step="0.01" min="0" required
							value="<?php echo esc_attr( $editing_row ? (string) $editing_row->inversion_mxn : '' ); ?>"
							placeholder="3000.00" />
					</div>

					<div class="fkoffd-ads-field">
						<label for="leads_recibidos">Leads / Prospectos recibidos *</label>
						<input type="number" id="leads_recibidos" name="leads_recibidos" step="1" min="0" required
							value="<?php echo esc_attr( $editing_row ? (string) $editing_row->leads_recibidos : '' ); ?>"
							placeholder="40" />
					</div>

					<div class="fkoffd-ads-field">
						<label for="ventas_cerradas">Ventas cerradas *</label>
						<input type="number" id="ventas_cerradas" name="ventas_cerradas" step="1" min="0" required
							value="<?php echo esc_attr( $editing_row ? (string) $editing_row->ventas_cerradas : '' ); ?>"
							placeholder="8" />
					</div>

					<div class="fkoffd-ads-field">
						<label for="ingresos_mxn">Ingresos generados (MXN) *</label>
						<input type="number" id="ingresos_mxn" name="ingresos_mxn" step="0.01" min="0" required
							value="<?php echo esc_attr( $editing_row ? (string) $editing_row->ingresos_mxn : '' ); ?>"
							placeholder="12800.00" />
					</div>

					<div class="fkoffd-ads-form-actions">
						<button type="submit" class="button button-primary fkoffd-ads-btn-primary">
							<?php echo $editing_row ? 'Actualizar campaña' : 'Guardar y calcular ROAS'; ?>
						</button>
						<?php if ( $editing_row ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>" class="button">Cancelar edición</a>
						<?php endif; ?>
					</div>
				</form>
			</div>

			<div class="fkoffd-ads-panel">
				<h2>Campañas registradas y retorno publicitario</h2>
				<?php if ( empty( $rows ) ) : ?>
					<p class="fkoffd-ads-empty">Todavía no hay campañas registradas. Captura tu primera campaña arriba para calcular CPL, tasa de cierre y ROAS.</p>
				<?php else : ?>
					<div class="fkoffd-ads-table-scroll">
						<table class="wp-list-table widefat fixed striped">
							<thead>
								<tr>
									<th>Campaña / Artista</th>
									<th>Objetivo / Estado</th>
									<th>Inversión</th>
									<th>Leads / Ventas</th>
									<th>Ingresos</th>
									<th>CPL</th>
									<th>Cierre %</th>
									<th>ROAS</th>
									<th>Beneficio Pauta</th>
									<th>Aviso</th>
									<th>Acciones</th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $rows as $row ) : ?>
									<?php
									$calc       = FKOFFD_MetaAds_Calculator::calculate_campaign(
										$row->inversion_mxn,
										$row->leads_recibidos,
										$row->ventas_cerradas,
										$row->ingresos_mxn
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
												'action' => 'fkoffd_ads_delete',
												'id'     => absint( $row->id ),
											),
											admin_url( 'admin-post.php' )
										),
										'fkoffd_ads_delete_' . absint( $row->id )
									);
									?>
									<tr>
										<td>
											<strong><?php echo esc_html( $row->campana ); ?></strong><br />
											<span class="fkoffd-ads-muted"><?php echo esc_html( $row->cliente_artista ); ?></span>
										</td>
										<td>
											<?php echo esc_html( $row->objetivo ); ?><br />
											<span class="fkoffd-ads-pill"><?php echo esc_html( $row->estado ); ?></span>
										</td>
										<td>$<?php echo esc_html( number_format( (float) $row->inversion_mxn, 2, '.', ',' ) ); ?></td>
										<td><?php echo esc_html( (string) $row->leads_recibidos ); ?> / <?php echo esc_html( (string) $row->ventas_cerradas ); ?></td>
										<td>$<?php echo esc_html( number_format( (float) $row->ingresos_mxn, 2, '.', ',' ) ); ?></td>
										<td>$<?php echo esc_html( number_format( $calc['cpl'], 2, '.', ',' ) ); ?></td>
										<td><?php echo esc_html( number_format( $calc['tasa_cierre_pct'], 2, '.', ',' ) ); ?>%</td>
										<td><strong><?php echo esc_html( number_format( $calc['roas'], 2, '.', ',' ) ); ?>x</strong></td>
										<td class="<?php echo ( $calc['beneficio_pauta'] < 0 ) ? 'fkoffd-ads-text-danger' : 'fkoffd-ads-text-success'; ?>">
											<strong>$<?php echo esc_html( number_format( $calc['beneficio_pauta'], 2, '.', ',' ) ); ?></strong>
										</td>
										<td>
											<span class="fkoffd-ads-badge fkoffd-ads-badge-<?php echo esc_attr( $calc['alerta_nivel'] ); ?>">
												<?php echo esc_html( $calc['alerta_texto'] ); ?>
											</span>
										</td>
										<td class="fkoffd-ads-actions-cell">
											<a href="<?php echo esc_url( $edit_url ); ?>" class="button button-small">Editar</a>
											<a href="<?php echo esc_url( $delete_url ); ?>" class="button button-small fkoffd-ads-btn-delete" onclick="return confirm('¿Seguro que deseas eliminar esta campaña?');">Borrar</a>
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
