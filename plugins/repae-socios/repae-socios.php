<?php
/**
 * Plugin Name:       REPAE - Gestión de socios
 * Plugin URI:        https://github.com/scodas/repae
 * Description:       Inscripción, admisión por la Comisión Directiva, padrón, cuentas y comunicaciones de socios de la Red Paraguaya de Evaluación.
 * Version:           0.4.0
 * Requires at least: 6.4
 * Requires PHP:      8.1
 * Author:            Red Paraguaya de Evaluación
 * Author URI:        https://repae.org.py
 * License:           GPL v2 or later
 * Text Domain:       repae-socios
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'RPS_VERSION', '0.4.0' );
define( 'RPS_DB_VERSION', '4' );
define( 'RPS_FILE', __FILE__ );
define( 'RPS_DIR', plugin_dir_path( __FILE__ ) );
define( 'RPS_URL', plugin_dir_url( __FILE__ ) );

require_once RPS_DIR . 'includes/datos.php';
require_once RPS_DIR . 'includes/ajustes.php';
require_once RPS_DIR . 'includes/correo.php';
require_once RPS_DIR . 'includes/admision.php';
require_once RPS_DIR . 'includes/inscripcion.php';
require_once RPS_DIR . 'includes/mi-cuenta.php';
require_once RPS_DIR . 'includes/pagos.php';
require_once RPS_DIR . 'includes/ciclo.php';
require_once RPS_DIR . 'includes/directorio.php';
require_once RPS_DIR . 'includes/constancia.php';
require_once RPS_DIR . 'includes/envios.php';
require_once RPS_DIR . 'includes/lista.php';
require_once RPS_DIR . 'includes/cron.php';

if ( is_admin() ) {
	require_once RPS_DIR . 'includes/admin.php';
	require_once RPS_DIR . 'includes/admin-envios.php';
	require_once RPS_DIR . 'includes/panel.php';
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once RPS_DIR . 'includes/cli.php';
}

/**
 * Activación: tablas, roles, ajustes por defecto y tarea diaria.
 */
function rps_activar() {
	rps_crear_tablas();
	rps_crear_roles();
	rps_ajustes_por_defecto();
	if ( ! wp_next_scheduled( 'rps_tarea_diaria' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 08:00' ), 'daily', 'rps_tarea_diaria' );
	}
	if ( ! wp_next_scheduled( 'rps_cola_envios' ) ) {
		wp_schedule_event( time() + 300, 'rps_5min', 'rps_cola_envios' );
	}
}
register_activation_hook( __FILE__, 'rps_activar' );

function rps_desactivar() {
	wp_clear_scheduled_hook( 'rps_tarea_diaria' );
	wp_clear_scheduled_hook( 'rps_cola_envios' );
}
register_deactivation_hook( __FILE__, 'rps_desactivar' );

/**
 * Actualiza la base si cambió la versión del esquema (despliegue sin reactivar).
 */
add_action(
	'plugins_loaded',
	function () {
		if ( get_option( 'rps_db_version' ) !== RPS_DB_VERSION ) {
			rps_activar();
		}
	}
);

/**
 * Roles y permisos.
 * - rps_gestionar: Secretaría y administradores (padrón y solicitudes).
 * - rps_ver: Comisión Directiva (consulta).
 * - rps_tesoreria: Tesorería y administradores (pagos y comprobantes).
 * - rps_enviar: Secretaría, Presidencia y administradores (comunicados a socios).
 * - Rol "Socio REPAE": solo lectura; edita su ficha desde el sitio.
 */
function rps_crear_roles() {
	add_role( 'socio_repae', 'Socio REPAE', array( 'read' => true ) );
	add_role( 'secretaria_repae', 'Secretaría REPAE', array( 'read' => true, 'rps_gestionar' => true, 'rps_ver' => true, 'rps_enviar' => true, 'upload_files' => true ) );
	add_role( 'presidencia_repae', 'Presidencia REPAE', array( 'read' => true, 'rps_ver' => true, 'rps_enviar' => true, 'upload_files' => true ) );
	// add_role no cambia un rol que ya existe: se agregan los permisos nuevos.
	$sec = get_role( 'secretaria_repae' );
	if ( $sec ) {
		$sec->add_cap( 'rps_enviar' );
		$sec->add_cap( 'upload_files' );
	}
	add_role( 'comision_repae', 'Comisión Directiva REPAE', array( 'read' => true, 'rps_ver' => true ) );
	add_role( 'tesoreria_repae', 'Tesorería REPAE', array( 'read' => true, 'rps_ver' => true, 'rps_tesoreria' => true ) );

	$admin = get_role( 'administrator' );
	if ( $admin ) {
		$admin->add_cap( 'rps_gestionar' );
		$admin->add_cap( 'rps_ver' );
		$admin->add_cap( 'rps_tesoreria' );
		$admin->add_cap( 'rps_enviar' );
	}

	// El rol del directorio heredaba los permisos de Autor (podía publicar en el blog y subir archivos).
	// La ficha se edita desde /mi-perfil/, así que alcanza con "read".
	$prof = get_role( 'profesional_aprobado' );
	if ( $prof ) {
		foreach ( array_keys( $prof->capabilities ) as $cap ) {
			if ( 'read' !== $cap ) {
				$prof->remove_cap( $cap );
			}
		}
		$prof->add_cap( 'read' );
	}
}

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_register_style( 'repae-socios', RPS_URL . 'assets/socios.css', array(), RPS_VERSION );
	}
);
