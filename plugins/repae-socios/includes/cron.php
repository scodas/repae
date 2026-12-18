<?php
/**
 * Tarea diaria: ciclo anual, recordatorio a Secretaría y limpieza de solicitudes sin confirmar.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rps_tarea_diaria', 'rps_tarea_diaria' );

function rps_tarea_diaria() {
	global $wpdb;
	$hoy = current_time( 'timestamp' );

	// Ciclo anual de la membresía (aviso de cuota, recordatorios y corte).
	rps_ciclo_ejecutar();

	// La Comisión sesiona el primer jueves de cada mes. El viernes siguiente se avisa
	// a Secretaría si quedaron solicitudes confirmadas sin decisión registrada.
	$dia = (int) wp_date( 'j', $hoy );
	if ( 5 === (int) wp_date( 'N', $hoy ) && $dia >= 2 && $dia <= 8 ) {
		$pendientes = rps_solicitudes_pendientes();
		if ( $pendientes ) {
			rps_correo_recordatorio_secretaria( $pendientes );
		}
	}

	// Solicitudes nuevas que nunca confirmaron el correo: se borran a los 30 días.
	$limite = gmdate( 'Y-m-d H:i:s', $hoy - 30 * DAY_IN_SECONDS );
	$viejas = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT id FROM ' . rps_tabla( 'socios' ) . " WHERE estado = 'postulante' AND email_verificado_at IS NULL AND numero IS NULL AND es_reactivacion = 0 AND fecha_solicitud < %s",
			$limite
		)
	);
	foreach ( $viejas as $id ) {
		$wpdb->delete( rps_tabla( 'bitacora' ), array( 'socio_id' => (int) $id ) );
		$wpdb->delete( rps_tabla( 'socios' ), array( 'id' => (int) $id ) );
	}

	// Exsocios que pidieron reactivarse y no confirmaron el correo: vuelven a inactivo.
	$sin_confirmar = $wpdb->get_col(
		$wpdb->prepare(
			'SELECT id FROM ' . rps_tabla( 'socios' ) . " WHERE estado = 'postulante' AND email_verificado_at IS NULL AND ( numero IS NOT NULL OR es_reactivacion = 1 ) AND fecha_solicitud < %s",
			$limite
		)
	);
	foreach ( $sin_confirmar as $id ) {
		rps_actualizar( (int) $id, array( 'estado' => 'inactivo', 'token' => null, 'token_expira' => null ) );
		rps_registrar( (int) $id, 'estado', 'Solicitud de reactivación sin confirmar en 30 días: vuelve a inactivo' );
	}
}
