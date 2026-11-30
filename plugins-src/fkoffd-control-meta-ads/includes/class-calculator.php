<?php
/**
 * Lógica de cálculo y alertas para el Monitor de Campañas Meta Ads & ROAS (FK OFF D).
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FKOFFD_MetaAds_Calculator {

	/**
	 * Calcula las métricas comerciales de una campaña Meta Ads, redondeadas al centavo.
	 *
	 * @param float $inversion_mxn   Inversión publicitaria (MXN).
	 * @param int   $leads_recibidos Cantidad de prospectos/leads generados.
	 * @param int   $ventas_cerradas Cantidad de ventas concretadas.
	 * @param float $ingresos_mxn    Ingresos totales atribuidos a la campaña (MXN).
	 * @return array<string, mixed>
	 */
	public static function calculate_campaign( $inversion_mxn, $leads_recibidos, $ventas_cerradas, $ingresos_mxn ) {
		$inversion_mxn   = max( 0.0, (float) $inversion_mxn );
		$leads_recibidos = max( 0, (int) $leads_recibidos );
		$ventas_cerradas = max( 0, (int) $ventas_cerradas );
		$ingresos_mxn    = max( 0.0, (float) $ingresos_mxn );

		// 1. Costo por Lead (CPL) = inversión / leads, protegido contra 0 leads.
		$cpl = ( $leads_recibidos > 0 )
			? round( $inversion_mxn / $leads_recibidos, 2 )
			: 0.00;

		// 2. Tasa de cierre (%) = (ventas / leads) * 100, protegida contra 0 leads.
		$tasa_cierre_pct = ( $leads_recibidos > 0 )
			? round( ( $ventas_cerradas / $leads_recibidos ) * 100, 2 )
			: 0.00;

		// 3. ROAS = ingresos / inversión, protegido contra inversión en 0.
		$roas = ( $inversion_mxn > 0.0 )
			? round( $ingresos_mxn / $inversion_mxn, 2 )
			: 0.00;

		// 4. Beneficio bruto de pauta = ingresos - inversión.
		$beneficio_pauta = round( $ingresos_mxn - $inversion_mxn, 2 );

		$alerta = self::evaluate_alert( $inversion_mxn, $leads_recibidos, $roas );

		return array(
			'cpl'             => $cpl,
			'tasa_cierre_pct' => $tasa_cierre_pct,
			'roas'            => $roas,
			'beneficio_pauta' => $beneficio_pauta,
			'alerta_nivel'    => $alerta['nivel'],
			'alerta_texto'    => $alerta['texto'],
		);
	}

	/**
	 * Determina el aviso de desempeño según leads y ROAS.
	 *
	 * @param float $inversion_mxn   Inversión en pauta.
	 * @param int   $leads_recibidos Prospectos generados.
	 * @param float $roas            Retorno sobre inversión publicitaria.
	 * @return array<string, string>
	 */
	public static function evaluate_alert( $inversion_mxn, $leads_recibidos, $roas ) {
		if ( $inversion_mxn > 0.0 && 0 === $leads_recibidos ) {
			return array(
				'nivel' => 'danger',
				'texto' => 'SIN LEADS: Pauta con gasto sin prospectos (CPL = $0.00)',
			);
		}

		if ( $inversion_mxn > 0.0 && $roas < 1.00 ) {
			return array(
				'nivel' => 'danger',
				'texto' => 'ROAS NEGATIVO (< 1.00x): Se gasta más de lo que ingresa',
			);
		}

		if ( $inversion_mxn <= 0.0 ) {
			return array(
				'nivel' => 'neutral',
				'texto' => 'Sin inversión registrada',
			);
		}

		if ( $roas < 2.50 ) {
			return array(
				'nivel' => 'warning',
				'texto' => 'ROAS moderado (1.00x – 2.49x): optimizar creativos',
			);
		}

		return array(
			'nivel' => 'success',
			'texto' => 'Campaña rentable (ROAS ≥ 2.50x)',
		);
	}

	/**
	 * Calcula los totales y promedios globales de todas las campañas guardadas.
	 *
	 * @param array<int, object> $rows Filas de la base de datos.
	 * @return array<string, mixed>
	 */
	public static function calculate_summary( $rows ) {
		$total_inversion = 0.0;
		$total_ingresos  = 0.0;
		$total_leads     = 0;
		$total_ventas    = 0;
		$alertas_criticas = 0;

		foreach ( $rows as $row ) {
			$calc = self::calculate_campaign(
				$row->inversion_mxn,
				$row->leads_recibidos,
				$row->ventas_cerradas,
				$row->ingresos_mxn
			);

			$total_inversion += (float) $row->inversion_mxn;
			$total_ingresos  += (float) $row->ingresos_mxn;
			$total_leads     += (int) $row->leads_recibidos;
			$total_ventas    += (int) $row->ventas_cerradas;

			if ( 'danger' === $calc['alerta_nivel'] || 'warning' === $calc['alerta_nivel'] ) {
				$alertas_criticas++;
			}
		}

		$total_inversion = round( $total_inversion, 2 );
		$total_ingresos  = round( $total_ingresos, 2 );
		$beneficio_total = round( $total_ingresos - $total_inversion, 2 );

		$roas_global = ( $total_inversion > 0.0 )
			? round( $total_ingresos / $total_inversion, 2 )
			: 0.00;

		$cpl_global = ( $total_leads > 0 )
			? round( $total_inversion / $total_leads, 2 )
			: 0.00;

		return array(
			'total_campanas'   => count( $rows ),
			'total_inversion'  => $total_inversion,
			'total_ingresos'   => $total_ingresos,
			'beneficio_total'  => $beneficio_total,
			'total_leads'      => $total_leads,
			'total_ventas'     => $total_ventas,
			'roas_global'      => $roas_global,
			'cpl_global'       => $cpl_global,
			'alertas_criticas' => $alertas_criticas,
		);
	}
}
