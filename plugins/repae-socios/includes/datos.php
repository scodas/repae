<?php
/**
 * Datos: tablas, estados, acceso al padrón y bitácora.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function rps_tabla( $nombre ) {
	global $wpdb;
	return $wpdb->prefix . 'rps_' . $nombre;
}

function rps_crear_tablas() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();
	$socios  = rps_tabla( 'socios' );
	$bitac   = rps_tabla( 'bitacora' );

	dbDelta(
		"CREATE TABLE $socios (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			numero int(10) unsigned DEFAULT NULL,
			user_id bigint(20) unsigned DEFAULT NULL,
			estado varchar(20) NOT NULL DEFAULT 'postulante',
			nombre varchar(200) NOT NULL DEFAULT '',
			cedula varchar(30) DEFAULT NULL,
			ruc varchar(30) DEFAULT NULL,
			email varchar(190) NOT NULL DEFAULT '',
			email_alt varchar(190) DEFAULT NULL,
			celular varchar(50) DEFAULT NULL,
			pais varchar(80) DEFAULT NULL,
			institucion varchar(200) DEFAULT NULL,
			tipo_institucion varchar(100) DEFAULT NULL,
			formacion text,
			ocupacion text,
			especializacion text,
			vinculo text,
			intereses text,
			motivacion text,
			autoriza_directorio tinyint(1) NOT NULL DEFAULT 0,
			acepta_comunicaciones tinyint(1) NOT NULL DEFAULT 1,
			acepta_aviso_at datetime DEFAULT NULL,
			acepta_codigo_at datetime DEFAULT NULL,
			email_verificado_at datetime DEFAULT NULL,
			token varchar(64) DEFAULT NULL,
			token_expira datetime DEFAULT NULL,
			es_reactivacion tinyint(1) NOT NULL DEFAULT 0,
			fecha_solicitud datetime DEFAULT NULL,
			fecha_sesion date DEFAULT NULL,
			decision_motivo text,
			fecha_ingreso date DEFAULT NULL,
			anio_ingreso smallint(5) unsigned DEFAULT NULL,
			fundador tinyint(1) NOT NULL DEFAULT 0,
			origen varchar(20) NOT NULL DEFAULT 'formulario',
			notas text,
			excepcion_anio smallint(5) unsigned DEFAULT NULL,
			excepcion_motivo text,
			ficha_aviso_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY numero (numero),
			KEY email (email),
			KEY estado (estado),
			KEY user_id (user_id),
			KEY token (token)
		) $charset;"
	);

	dbDelta(
		"CREATE TABLE $bitac (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			socio_id bigint(20) unsigned DEFAULT NULL,
			actor_id bigint(20) unsigned DEFAULT NULL,
			accion varchar(50) NOT NULL DEFAULT '',
			detalle text,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY socio_id (socio_id)
		) $charset;"
	);

	$pagos = rps_tabla( 'pagos' );
	dbDelta(
		"CREATE TABLE $pagos (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			socio_id bigint(20) unsigned NOT NULL,
			anio smallint(5) unsigned NOT NULL,
			monto int(10) unsigned NOT NULL DEFAULT 0,
			fecha_pago date NOT NULL,
			medio varchar(20) NOT NULL DEFAULT 'transferencia',
			comprobante varchar(255) DEFAULT NULL,
			comprobante_nombre varchar(190) DEFAULT NULL,
			estado varchar(20) NOT NULL DEFAULT 'en_revision',
			motivo text,
			nota text,
			cargado_por bigint(20) unsigned DEFAULT NULL,
			revisado_por bigint(20) unsigned DEFAULT NULL,
			revisado_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY socio_id (socio_id),
			KEY anio (anio),
			KEY estado (estado)
		) $charset;"
	);

	// Fase 3: comunicados a socios y su cola de envío.
	$envios = rps_tabla( 'envios' );
	dbDelta(
		"CREATE TABLE $envios (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			asunto varchar(255) NOT NULL DEFAULT '',
			cuerpo longtext,
			lista varchar(60) NOT NULL DEFAULT '',
			tipo varchar(20) NOT NULL DEFAULT 'informativo',
			estado varchar(20) NOT NULL DEFAULT 'borrador',
			publicar tinyint(1) NOT NULL DEFAULT 0,
			total int(10) unsigned NOT NULL DEFAULT 0,
			enviados int(10) unsigned NOT NULL DEFAULT 0,
			fallidos int(10) unsigned NOT NULL DEFAULT 0,
			autor_id bigint(20) unsigned DEFAULT NULL,
			remitente_nombre varchar(200) DEFAULT NULL,
			remitente_email varchar(190) DEFAULT NULL,
			mensaje_id varchar(255) DEFAULT NULL,
			moderado_por bigint(20) unsigned DEFAULT NULL,
			moderado_at datetime DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			encolado_at datetime DEFAULT NULL,
			enviado_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY estado (estado),
			KEY mensaje_id (mensaje_id(100))
		) $charset;"
	);
	$dest = rps_tabla( 'envios_dest' );
	dbDelta(
		"CREATE TABLE $dest (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			envio_id bigint(20) unsigned NOT NULL,
			socio_id bigint(20) unsigned DEFAULT NULL,
			nombre varchar(200) NOT NULL DEFAULT '',
			email varchar(190) NOT NULL DEFAULT '',
			estado varchar(20) NOT NULL DEFAULT 'pendiente',
			intentos tinyint(3) unsigned NOT NULL DEFAULT 0,
			error varchar(255) DEFAULT NULL,
			entrega varchar(20) DEFAULT NULL,
			enviado_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY envio_email (envio_id,email),
			KEY estado (estado),
			KEY email (email),
			KEY enviado_at (enviado_at)
		) $charset;"
	);

	update_option( 'rps_db_version', RPS_DB_VERSION );
}

/**
 * Estados del socio. "por_renovar" lo asigna el ciclo anual (aviso de enero) y dura
 * hasta el corte; quien paga vuelve a "activo".
 */
function rps_estados() {
	return array(
		'postulante'  => 'Postulante',
		'admitido'    => 'Admitido, pago pendiente',
		'activo'      => 'Activo',
		'por_renovar' => 'Por renovar',
		'inactivo'    => 'Inactivo',
		'rechazado'   => 'Rechazado',
		'baja'        => 'Baja',
	);
}

function rps_estado_nombre( $estado ) {
	$e = rps_estados();
	return $e[ $estado ] ?? $estado;
}

function rps_opciones_vinculo() {
	return array(
		'realizo'    => 'Trabajo o he trabajado realizando evaluaciones',
		'gestiono'   => 'Gestiono evaluaciones (por ejemplo, preparo licitaciones de evaluaciones)',
		'utilizo'    => 'Utilizo evaluaciones en mis procesos de toma de decisiones',
		'convoco'    => 'Formo parte de instituciones que convocan evaluaciones',
		'estudio'    => 'Estoy estudiando temas relacionados con la evaluación',
		'enseno'     => 'Doy clases sobre el tema',
		'interesado' => 'No me desempeño en este tema, pero me interesa mucho',
	);
}

function rps_opciones_intereses() {
	return array(
		'info_evaluacion' => 'Recibir información sobre evaluación (noticias, eventos, publicaciones)',
		'info_repae'      => 'Recibir información sobre la REPAE',
		'capacitacion'    => 'Recibir capacitación y actualización en evaluación',
		'eventos'         => 'Participar en eventos temáticos',
		'grupos'          => 'Participar en grupos de trabajo de la REPAE',
		'convenios'       => 'Generar convenios de cooperación interinstitucional',
		'convocar'        => 'Convocar evaluaciones',
	);
}

/**
 * Convierte una lista guardada (JSON de claves o texto libre) en etiquetas legibles.
 */
function rps_lista_legible( $valor, $opciones ) {
	$arr = json_decode( (string) $valor, true );
	if ( ! is_array( $arr ) ) {
		return (string) $valor;
	}
	$out = array();
	foreach ( $arr as $k ) {
		$out[] = $opciones[ $k ] ?? $k;
	}
	return implode( '; ', $out );
}

function rps_ahora() {
	return current_time( 'mysql' );
}

function rps_obtener( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'socios' ) . ' WHERE id = %d', $id ) );
}

function rps_obtener_por_usuario( $user_id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'socios' ) . ' WHERE user_id = %d ORDER BY id DESC LIMIT 1', $user_id ) );
}

function rps_obtener_por_token( $token ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'socios' ) . ' WHERE token = %s LIMIT 1', $token ) );
}

/**
 * Busca un registro existente con el mismo correo, cédula o RUC.
 */
function rps_buscar_duplicado( $email, $cedula, $ruc ) {
	global $wpdb;
	$t      = rps_tabla( 'socios' );
	$conds  = array( 'email = %s', 'email_alt = %s' );
	$params = array( $email, $email );
	if ( $cedula ) {
		$conds[]  = 'cedula = %s';
		$params[] = $cedula;
	}
	if ( $ruc ) {
		$conds[]  = 'ruc = %s';
		$params[] = $ruc;
	}
	$sql = "SELECT * FROM $t WHERE " . implode( ' OR ', $conds ) . ' ORDER BY id ASC LIMIT 1';
	return $wpdb->get_row( $wpdb->prepare( $sql, $params ) );
}

function rps_insertar( $datos ) {
	global $wpdb;
	$ahora              = rps_ahora();
	$datos['created_at'] = $ahora;
	$datos['updated_at'] = $ahora;
	$wpdb->insert( rps_tabla( 'socios' ), $datos );
	return (int) $wpdb->insert_id;
}

function rps_actualizar( $id, $datos ) {
	global $wpdb;
	$datos['updated_at'] = rps_ahora();
	return $wpdb->update( rps_tabla( 'socios' ), $datos, array( 'id' => $id ) );
}

function rps_siguiente_numero() {
	global $wpdb;
	return (int) $wpdb->get_var( 'SELECT COALESCE(MAX(numero),0) + 1 FROM ' . rps_tabla( 'socios' ) );
}

/**
 * Bitácora de decisiones y cambios.
 */
function rps_registrar( $socio_id, $accion, $detalle = '' ) {
	global $wpdb;
	$wpdb->insert(
		rps_tabla( 'bitacora' ),
		array(
			'socio_id'   => $socio_id ? (int) $socio_id : null,
			'actor_id'   => get_current_user_id() ?: null,
			'accion'     => $accion,
			'detalle'    => $detalle,
			'created_at' => rps_ahora(),
		)
	);
}

function rps_bitacora( $socio_id ) {
	global $wpdb;
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'bitacora' ) . ' WHERE socio_id = %d ORDER BY id DESC', $socio_id ) );
}

function rps_contar_por_estado() {
	global $wpdb;
	$filas = $wpdb->get_results( 'SELECT estado, COUNT(*) n FROM ' . rps_tabla( 'socios' ) . ' GROUP BY estado', OBJECT_K );
	$out   = array();
	foreach ( rps_estados() as $k => $v ) {
		$out[ $k ] = isset( $filas[ $k ] ) ? (int) $filas[ $k ]->n : 0;
	}
	return $out;
}

/**
 * Solicitudes con correo verificado que esperan decisión de la Comisión.
 */
function rps_solicitudes_pendientes() {
	global $wpdb;
	return $wpdb->get_results( 'SELECT * FROM ' . rps_tabla( 'socios' ) . " WHERE estado = 'postulante' AND email_verificado_at IS NOT NULL ORDER BY fecha_solicitud ASC" );
}
