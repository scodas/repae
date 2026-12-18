<?php
/**
 * Comandos WP-CLI: wp repae-socios <comando>
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RPS_CLI {

	/**
	 * Importa el padrón desde un CSV (UTF-8, separador coma, con encabezados).
	 *
	 * Columnas reconocidas: numero, nombre, email, email_alt, celular, cedula, ruc, pais,
	 * institucion, tipo_institucion, formacion, ocupacion, especializacion, vinculo, intereses
	 * (claves separadas por ";"), motivacion, anio_ingreso, fecha_solicitud, fecha_sesion, fundador (1/0),
	 * estado, notas.
	 *
	 * Busca cada fila en el padrón por número de socio y luego por correo. Si existe, completa
	 * los datos vacíos; si no, la crea. Vincula la cuenta del sitio que tenga el mismo correo.
	 *
	 * ## OPTIONS
	 *
	 * <archivo>
	 * : Ruta del CSV.
	 *
	 * [--crear-cuentas]
	 * : Crea la cuenta del sitio (rol Socio REPAE, sin enviar correos) a los socios activos que no la tengan.
	 *
	 * [--simular]
	 * : Muestra lo que haría sin guardar nada.
	 *
	 * @subcommand importar
	 */
	public function importar( $args, $assoc ) {
		$archivo = $args[0];
		$simular = ! empty( $assoc['simular'] );
		$cuentas = ! empty( $assoc['crear-cuentas'] );
		if ( ! is_readable( $archivo ) ) {
			WP_CLI::error( "No se puede leer $archivo" );
		}
		$fh  = fopen( $archivo, 'r' );
		$enc = fgetcsv( $fh );
		$enc = array_map( fn( $h ) => trim( preg_replace( '/^\xEF\xBB\xBF/', '', $h ) ), $enc );

		$permitidos = array( 'numero', 'nombre', 'email', 'email_alt', 'celular', 'cedula', 'ruc', 'pais', 'institucion', 'tipo_institucion', 'formacion', 'ocupacion', 'especializacion', 'vinculo', 'intereses', 'motivacion', 'anio_ingreso', 'fecha_solicitud', 'fecha_sesion', 'fundador', 'estado', 'notas' );
		$res        = array( 'nuevos' => 0, 'actualizados' => 0, 'cuentas_vinculadas' => 0, 'cuentas_creadas' => 0, 'omitidos' => 0 );
		global $wpdb;
		$t = rps_tabla( 'socios' );

		while ( ( $fila = fgetcsv( $fh ) ) !== false ) {
			if ( count( $fila ) < 2 ) {
				continue;
			}
			$r = array();
			foreach ( $enc as $i => $h ) {
				if ( in_array( $h, $permitidos, true ) ) {
					$r[ $h ] = trim( (string) ( $fila[ $i ] ?? '' ) );
				}
			}
			$r['email'] = strtolower( sanitize_email( $r['email'] ?? '' ) );
			if ( empty( $r['nombre'] ) || ( ! $r['email'] && empty( $r['numero'] ) ) ) {
				WP_CLI::warning( 'Fila omitida (sin nombre o sin correo ni número): ' . implode( ',', $fila ) );
				++$res['omitidos'];
				continue;
			}
			foreach ( array( 'vinculo', 'intereses' ) as $k ) {
				$lista   = array_values( array_filter( array_map( 'trim', explode( ';', $r[ $k ] ?? '' ) ) ) );
				$r[ $k ] = $lista ? wp_json_encode( $lista ) : '';
			}
			if ( isset( $r['estado'] ) && ! isset( rps_estados()[ $r['estado'] ] ) ) {
				$r['estado'] = 'inactivo';
			}
			$r['fundador'] = ! empty( $r['fundador'] ) ? 1 : 0;

			$existente = null;
			if ( ! empty( $r['numero'] ) ) {
				$existente = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE numero = %d", $r['numero'] ) );
			}
			if ( ! $existente && $r['email'] ) {
				$existente = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE email = %s OR email_alt = %s LIMIT 1", $r['email'], $r['email'] ) );
			}

			$datos = array();
			foreach ( $r as $k => $v ) {
				if ( '' === $v ) {
					continue;
				}
				if ( $existente && (string) $existente->$k === (string) $v ) {
					continue;
				}
				if ( $existente && 'notas' === $k && '' !== (string) $existente->notas ) {
					if ( false === strpos( $existente->notas, $v ) ) {
						$datos['notas'] = $existente->notas . "\n" . $v;
					}
					continue;
				}
				if ( $existente && 'estado' !== $k && '' !== (string) $existente->$k && null !== $existente->$k ) {
					continue; // No pisa datos ya cargados, salvo el estado.
				}
				$datos[ $k ] = $v;
			}
			if ( $existente && 'postulante' === $existente->estado ) {
				unset( $datos['estado'] ); // Una solicitud en curso la resuelve la Comisión.
			}
			if ( 'postulante' === ( $datos['estado'] ?? '' ) ) {
				// Solicitud llegada por el formulario anterior: el correo ya está probado y queda para la Comisión.
				$datos['email_verificado_at'] = $r['fecha_solicitud'] ?: rps_ahora();
				if ( empty( $datos['fecha_solicitud'] ) && ( ! $existente || ! $existente->fecha_solicitud ) ) {
					$datos['fecha_solicitud'] = $datos['email_verificado_at'];
				}
				if ( $existente && ( $existente->numero || in_array( $existente->estado, array( 'inactivo', 'baja' ), true ) ) ) {
					$datos['es_reactivacion'] = 1;
				}
			}

			// Cuenta del sitio con el mismo correo (por ejemplo, del directorio actual).
			if ( ( ! $existente || ! $existente->user_id ) && $r['email'] ) {
				$u = get_user_by( 'email', $r['email'] );
				if ( ! $u && ! empty( $r['email_alt'] ) ) {
					$u = get_user_by( 'email', $r['email_alt'] );
				}
				if ( $u && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $t WHERE user_id = %d", $u->ID ) ) ) {
					$datos['user_id'] = $u->ID;
					++$res['cuentas_vinculadas'];
					if ( function_exists( 'repae_get_profesional_post_for_user' ) ) {
						$p = repae_get_profesional_post_for_user( $u->ID );
						if ( $p && 'publish' === $p->post_status ) {
							$datos['autoriza_directorio'] = 1; // Ya publica su ficha hoy.
						}
					}
				}
			}

			$etiqueta = ( $r['numero'] ?? '' ) . ' ' . $r['nombre'];
			if ( $existente ) {
				if ( $datos ) {
					if ( ! $simular ) {
						rps_actualizar( $existente->id, $datos );
						rps_registrar( $existente->id, 'importacion', 'Datos completados por importación: ' . implode( ', ', array_keys( $datos ) ) );
					}
					++$res['actualizados'];
					WP_CLI::log( "Actualiza: $etiqueta (" . implode( ', ', array_keys( $datos ) ) . ')' );
				}
				$id = (int) $existente->id;
			} else {
				$datos['origen']          = 'importacion';
				$datos['estado']          = $datos['estado'] ?? 'inactivo';
				$datos['email']           = $r['email'];
				$datos['acepta_comunicaciones'] = 1;
				if ( ! empty( $datos['anio_ingreso'] ) && empty( $datos['fecha_solicitud'] ) ) {
					$datos['fecha_solicitud'] = null;
				}
				$id = 0;
				if ( ! $simular ) {
					$id = rps_insertar( $datos );
					if ( ! $id ) {
						WP_CLI::warning( "No se pudo crear $etiqueta: " . $wpdb->last_error );
						++$res['omitidos'];
						continue;
					}
					rps_registrar( $id, 'importacion', 'Alta por importación del padrón (estado: ' . $datos['estado'] . ')' );
				}
				++$res['nuevos'];
				WP_CLI::log( "Nuevo: $etiqueta [" . $datos['estado'] . ']' );
			}

			if ( $cuentas && ! $simular && $id ) {
				$s = rps_obtener( $id );
				if ( 'activo' === $s->estado && ! $s->user_id && $s->email ) {
					$c = rps_asegurar_usuario( $s );
					if ( is_wp_error( $c ) ) {
						WP_CLI::warning( "Cuenta de $etiqueta: " . $c->get_error_message() );
					} elseif ( $c['nueva'] ) {
						++$res['cuentas_creadas'];
					}
				} elseif ( 'activo' === $s->estado && $s->user_id ) {
					rps_asegurar_usuario( $s ); // Agrega el rol de socio y la ficha si faltan.
				}
			}
		}
		fclose( $fh );
		WP_CLI::success( ( $simular ? '[Simulación] ' : '' ) . wp_json_encode( $res ) );
	}

	/**
	 * Crea o actualiza las páginas del sistema y guarda sus IDs en los ajustes.
	 *
	 * Crea "Mi cuenta", "Aviso de tratamiento de datos" y "Código de conducta" si no existen.
	 * Con --asociarte reemplaza el contenido de la página /asociarte/ (guarda una revisión).
	 *
	 * ## OPTIONS
	 *
	 * [--asociarte]
	 * : Reescribe la página /asociarte/ con el formulario nuevo.
	 *
	 * @subcommand crear-paginas
	 */
	public function crear_paginas( $args, $assoc ) {
		$ajustes = get_option( 'rps_ajustes', array() );
		$fecha   = rps_dia_mes( wp_date( 'm-d' ) ) . ' de ' . wp_date( 'Y' );
		$paginas = array(
			'pagina_mi_cuenta' => array( 'mi-cuenta', 'Mi cuenta', '[repae_mi_cuenta]' ),
			'pagina_aviso'     => array( 'aviso-de-datos', 'Aviso de tratamiento de datos personales', str_replace( '{{fecha}}', $fecha, file_get_contents( RPS_DIR . 'textos/aviso-datos.html' ) ) ),
			'pagina_codigo'    => array( 'codigo-de-conducta', 'Código de conducta', file_get_contents( RPS_DIR . 'textos/codigo-conducta.html' ) ),
			'pagina_comunicados' => array( 'comunicados', 'Comunicados a socios', '[repae_comunicados]' ),
		);
		foreach ( $paginas as $clave => list( $slug, $titulo, $contenido ) ) {
			$p = get_page_by_path( $slug );
			if ( $p ) {
				WP_CLI::log( "Ya existe /$slug/ (ID {$p->ID})" );
				$id = $p->ID;
			} else {
				$id = wp_insert_post(
					array(
						'post_type'    => 'page',
						'post_status'  => 'publish',
						'post_name'    => $slug,
						'post_title'   => $titulo,
						'post_content' => $contenido,
					)
				);
				WP_CLI::log( "Creada /$slug/ (ID $id)" );
			}
			$ajustes[ $clave ] = (int) $id;
		}

		$asociarte = get_page_by_path( 'asociarte' );
		if ( $asociarte ) {
			$ajustes['pagina_inscripcion'] = $asociarte->ID;
			if ( ! empty( $assoc['asociarte'] ) ) {
				wp_update_post(
					array(
						'ID'           => $asociarte->ID,
						'post_content' => file_get_contents( RPS_DIR . 'textos/asociarte.html' ),
					)
				);
				WP_CLI::log( "Reescrita /asociarte/ (ID {$asociarte->ID}); el contenido anterior queda en las revisiones." );
			}
		} else {
			WP_CLI::warning( 'No existe la página /asociarte/.' );
		}
		$perfil = get_page_by_path( 'mi-perfil' );
		if ( $perfil ) {
			$ajustes['pagina_mi_perfil'] = $perfil->ID;
		}
		update_option( 'rps_ajustes', $ajustes );
		rps_registrar( 0, 'ajustes', 'Páginas del sistema creadas o vinculadas por WP-CLI' );
		WP_CLI::success( 'Páginas listas.' );
	}

	/**
	 * Cuántas personas tiene cada lista de comunicados.
	 */
	public function listas() {
		foreach ( rps_listas() as $k => $l ) {
			WP_CLI::log( sprintf( '%-26s %4d informativo  %4d administrativo  %s', $k, count( rps_destinatarios( $k, 'informativo' ) ), count( rps_destinatarios( $k, 'administrativo' ) ), $l ) );
		}
	}

	/**
	 * Envía la próxima tanda de la cola de comunicados.
	 *
	 * ## OPTIONS
	 *
	 * [--max=<n>]
	 * : Correos en esta tanda (por defecto, el ajuste "envios_lote").
	 */
	public function cola( $args, $assoc ) {
		$r = rps_procesar_cola( absint( $assoc['max'] ?? 0 ) );
		WP_CLI::log( sprintf( 'Enviados %d, fallidos %d, pendientes %d, cupo de hoy %d', $r['enviados'], $r['fallidos'], $r['pendientes'], $r['cupo'] ) );
	}

	/**
	 * Simula la llegada de un mensaje a la lista de socios (pruebas).
	 *
	 * ## OPTIONS
	 *
	 * --de=<correo>
	 * [--nombre=<nombre>]
	 * [--asunto=<asunto>]
	 * [--texto=<texto>]
	 * [--html=<html>]
	 *
	 * @subcommand lista-probar
	 */
	public function lista_probar( $args, $assoc ) {
		$r = rps_lista_recibir(
			array(
				'from_email' => $assoc['de'],
				'from_name'  => $assoc['nombre'] ?? '',
				'subject'    => $assoc['asunto'] ?? 'Prueba',
				'text'       => $assoc['texto'] ?? '',
				'html'       => $assoc['html'] ?? '',
				'message_id' => '<prueba-' . wp_generate_password( 8, false ) . '@repae>',
				'headers'    => array(),
			)
		);
		WP_CLI::log( wp_json_encode( $r ) );
	}

	/**
	 * Procesa un correo crudo leído de la entrada estándar, como lo haría el forwarder de cPanel.
	 *
	 * @subcommand lista-crudo
	 */
	public function lista_crudo() {
		WP_CLI::log( wp_json_encode( rps_lista_recibir_crudo( stream_get_contents( STDIN ) ) ) );
	}

	/**
	 * Lee el buzón de la lista ahora.
	 *
	 * @subcommand lista-leer
	 */
	public function lista_leer() {
		$r = rps_lista_leer_buzon();
		WP_CLI::log( is_wp_error( $r ) ? 'Error: ' . $r->get_error_message() : wp_json_encode( $r ) . ' · ' . get_option( 'rps_lista_ultimo' ) );
	}

	/**
	 * URL para configurar el webhook de Brevo (eventos de entrega).
	 */
	public function webhook() {
		WP_CLI::log( rps_url_webhook() );
	}

	/**
	 * Muestra cuántos registros hay por estado y las solicitudes pendientes.
	 */
	public function estado() {
		foreach ( rps_contar_por_estado() as $k => $n ) {
			WP_CLI::log( str_pad( rps_estado_nombre( $k ), 28 ) . $n );
		}
		WP_CLI::log( 'Solicitudes confirmadas sin decisión: ' . count( rps_solicitudes_pendientes() ) );
	}

	/**
	 * Corre el ciclo anual para una fecha (aviso de cuota, recordatorios, corte).
	 *
	 * ## OPTIONS
	 *
	 * [--fecha=<fecha>]
	 * : Fecha Y-m-d a simular como "hoy". Por defecto, hoy.
	 *
	 * [--simular]
	 * : Muestra lo que haría sin cambiar estados ni enviar correos.
	 *
	 * [--forzar]
	 * : Vuelve a correr eventos ya hechos en ese año (solo para pruebas).
	 */
	public function ciclo( $args, $assoc ) {
		$fecha = $assoc['fecha'] ?? null;
		if ( $fecha && ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $fecha ) ) {
			WP_CLI::error( 'Fecha con formato Y-m-d.' );
		}
		if ( ! empty( $assoc['forzar'] ) ) {
			$anio  = (int) substr( $fecha ?: wp_date( 'Y-m-d' ), 0, 4 );
			$hecho = get_option( 'rps_ciclo_hecho', array() );
			foreach ( array_keys( $hecho ) as $k ) {
				if ( 0 === strpos( $k, $anio . ':' ) ) {
					unset( $hecho[ $k ] );
				}
			}
			update_option( 'rps_ciclo_hecho', $hecho, false );
		}
		foreach ( rps_ciclo_eventos( (int) substr( $fecha ?: wp_date( 'Y-m-d' ), 0, 4 ) ) as $e => $f ) {
			WP_CLI::log( "Evento $e: $f" );
		}
		$log = rps_ciclo_ejecutar( $fecha, ! empty( $assoc['simular'] ) );
		foreach ( $log as $l ) {
			WP_CLI::log( $l );
		}
		WP_CLI::success( $log ? count( $log ) . ' evento(s).' : 'Ningún evento para esa fecha.' );
	}

	/**
	 * Registra y confirma un pago (por ejemplo, uno anterior al sistema).
	 *
	 * ## OPTIONS
	 *
	 * --numero=<numero>
	 * : Número de socio.
	 *
	 * --monto=<monto>
	 * : Monto en guaraníes.
	 *
	 * --fecha=<fecha>
	 * : Fecha del pago (Y-m-d).
	 *
	 * [--anio=<anio>]
	 * : Cuota a la que se imputa. Por defecto, el año de la fecha.
	 *
	 * [--medio=<medio>]
	 * : transferencia, efectivo o deposito.
	 *
	 * [--nota=<nota>]
	 * : Nota interna.
	 *
	 * [--avisar]
	 * : Envía la constancia de pago al socio.
	 *
	 * @subcommand registrar-pago
	 */
	public function registrar_pago( $args, $assoc ) {
		global $wpdb;
		$s = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . rps_tabla( 'socios' ) . ' WHERE numero = %d', $assoc['numero'] ) );
		if ( ! $s ) {
			WP_CLI::error( 'No existe ese número de socio.' );
		}
		$id = rps_cargar_pago(
			$s,
			array(
				'monto'      => absint( $assoc['monto'] ),
				'fecha_pago' => $assoc['fecha'],
				'anio'       => absint( $assoc['anio'] ?? 0 ),
				'medio'      => $assoc['medio'] ?? 'transferencia',
				'nota'       => $assoc['nota'] ?? null,
			)
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( $id->get_error_message() );
		}
		$r = rps_confirmar_pago( $id, null, ! empty( $assoc['avisar'] ) );
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( $r->get_error_message() );
		}
		$s = rps_obtener( $s->id );
		WP_CLI::success( "Pago $id confirmado. {$s->nombre}: " . rps_estado_nombre( $s->estado ) );
	}

	/**
	 * Ejecuta ahora la tarea diaria (recordatorio a Secretaría y limpieza).
	 *
	 * @subcommand tarea-diaria
	 */
	public function tarea_diaria() {
		rps_tarea_diaria();
		WP_CLI::success( 'Tarea diaria ejecutada.' );
	}
}

WP_CLI::add_command( 'repae-socios', 'RPS_CLI' );
