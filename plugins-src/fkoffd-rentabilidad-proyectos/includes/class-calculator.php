<?php
/**
 * Lógica de cálculo y alertas para Rentabilidad por Proyecto (FK OFF D).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FKOFFD_Rentabilidad_Calculator {

	/**
	 * Calcula todas las métricas financieras de un proyecto, redondeadas al centavo.
	 *
	 * @param float $ingreso_pactado Ingreso total pactado (MXN).
	 * @param float $costo_externo   Costos de dominio, VPS, fotos o licencias (MXN).
	 * @param float $horas_reales    Horas reales invertidas.
	 * @param float $costo_hora      Tarifa operativa interna por hora (MXN/h).
	 * @return array<string, mixed>
	 */
	public static function calculate_project( $ingreso_pactado, $costo_externo, $horas_reales, $costo_hora ) {
		$ingreso_pactado = max( 0.0, (float) $ingreso_pactado );
		$costo_externo   = max( 0.0, (float) $costo_externo );
		$horas_reales    = max( 0.0, (float) $horas_reales );
		$costo_hora      = max( 0.0, (float) $costo_hora );

		// 1. Costo de mano de obra interna = horas * costo por hora.
		$costo_mano_obra = round( $horas_reales * $costo_hora, 2 );

		// 2. Costo total = gastos externos + mano de obra interna.
		$costo_total = round( $costo_externo + $costo_mano_obra, 2 );

		// 3. Utilidad neta = ingreso pactado - costo total.
		$utilidad_neta = round( $ingreso_pactado - $costo_total, 2 );

		// 4. Margen real (%) protegido contra división entre cero.
		$margen_pct = ( $ingreso_pactado > 0.0 )
			? round( ( $utilidad_neta / $ingreso_pactado ) * 100, 2 )
			: 0.00;

		// 5. Ingreso neto por hora después de gastos externos, protegido contra 0 horas.
		$ingreso_neto_hora = ( $horas_reales > 0.0 )
			? round( ( $ingreso_pactado - $costo_externo ) / $horas_reales, 2 )
			: 0.00;

		$alerta = self::evaluate_alert( $ingreso_pactado, $horas_reales, $utilidad_neta, $margen_pct );

		return array(
			'costo_mano_obra'   => $costo_mano_obra,
			'costo_total'       => $costo_total,
			'utilidad_neta'     => $utilidad_neta,
			'margen_pct'        => $margen_pct,
			'ingreso_neto_hora' => $ingreso_neto_hora,
			'alerta_nivel'      => $alerta['nivel'],
			'alerta_texto'      => $alerta['texto'],
		);
	}

	/**
	 * Determina el aviso operativo según utilidad, margen y valores en cero.
	 *
	 * @param float $ingreso_pactado Ingreso pactado.
	 * @param float $horas_reales    Horas invertidas.
	 * @param float $utilidad_neta   Utilidad calculada.
	 * @param float $margen_pct      Margen en porcentaje.
	 * @return array<string, string>
	 */
	public static function evaluate_alert( $ingreso_pactado, $horas_reales, $utilidad_neta, $margen_pct ) {
		if ( $utilidad_neta < 0.0 ) {
			return array(
				'nivel' => 'danger',
				'texto' => 'PÉRDIDA: Los costos superan el ingreso',
			);
		}

		if ( $ingreso_pactado <= 0.0 || $horas_reales <= 0.0 ) {
			return array(
				'nivel' => 'neutral',
				'texto' => 'Caso límite: ingreso u horas en 0',
			);
		}

		if ( $margen_pct < 20.0 ) {
			return array(
				'nivel' => 'warning',
				'texto' => 'Margen bajo (< 20%): revisar alcance',
			);
		}

		return array(
			'nivel' => 'success',
			'texto' => 'Rentable (≥ 20%)',
		);
	}

	/**
	 * Calcula el resumen global de todos los proyectos guardados.
	 *
	 * @param array<int, object> $rows Filas de la base de datos.
	 * @return array<string, mixed>
	 */
	public static function calculate_summary( $rows ) {
		$total_ingresos = 0.0;
		$total_costos   = 0.0;
		$total_utilidad = 0.0;
		$total_horas    = 0.0;
		$alertas_activas = 0;

		foreach ( $rows as $row ) {
			$calc = self::calculate_project(
				$row->ingreso_pactado,
				$row->costo_externo,
				$row->horas_reales,
				$row->costo_hora
			);

			$total_ingresos += (float) $row->ingreso_pactado;
			$total_costos   += $calc['costo_total'];
			$total_utilidad += $calc['utilidad_neta'];
			$total_horas    += (float) $row->horas_reales;

			if ( 'danger' === $calc['alerta_nivel'] || 'warning' === $calc['alerta_nivel'] ) {
				$alertas_activas++;
			}
		}

		$total_ingresos = round( $total_ingresos, 2 );
		$total_costos   = round( $total_costos, 2 );
		$total_utilidad = round( $total_utilidad, 2 );
		$total_horas    = round( $total_horas, 2 );

		$margen_global = ( $total_ingresos > 0.0 )
			? round( ( $total_utilidad / $total_ingresos ) * 100, 2 )
			: 0.00;

		return array(
			'total_proyectos' => count( $rows ),
			'total_ingresos'  => $total_ingresos,
			'total_costos'    => $total_costos,
			'total_utilidad'  => $total_utilidad,
			'total_horas'     => $total_horas,
			'margen_global'   => $margen_global,
			'alertas_activas' => $alertas_activas,
		);
	}
}
