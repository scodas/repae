<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// ----------------------------------------------------------------
// INICIO DE LA PRUEBA DE DEPURACIÓN "HARD FAIL"
// ----------------------------------------------------------------

// 1. Definir la ruta exacta que estamos probando
$tgm_file_path = dirname( __FILE__ ) . '/tgm/class-tgm-plugin-activation.php';

// 2. Comprobar si el archivo FÍSICAMENTE existe en esa ruta
if ( ! file_exists( $tgm_file_path ) ) {
    
    // Si no existe, DETENER TODO y mostrar este error.
    wp_die( 
        '<strong style="color: red;">[DEBUG REPAE] ERROR FATAL 1:</strong><br>' .
        'El archivo de la librería TGM NO se encuentra.<br>' .
        'Ruta que se buscó: <code>' . $tgm_file_path . '</code><br><br>' .
        'Por favor, verifica que el archivo <code>class-tgm-plugin-activation.php</code> exista exactamente dentro de la carpeta <code>/repae-configurador/includes/tgm/</code>.'
    );
}

// 3. Si llegamos aquí, el archivo SÍ existe. Ahora, vamos a cargarlo.
require_once $tgm_file_path;

// 4. Después de cargarlo, comprobar si la CLASE "TGM_Plugin_Activation" existe.
if ( ! class_exists( 'TGM_Plugin_Activation' ) ) {

    // Si la clase no existe, el archivo está corrupto, vacío o es incorrecto.
    wp_die(
        '<strong style="color: red;">[DEBUG REPAE] ERROR FATAL 2:</strong><br>' .
        'El archivo TGM se cargó correctamente desde <code>' . $tgm_file_path . '</code>...<br>' .
        'PERO la clase <code>TGM_Plugin_Activation</code> NO existe en la memoria.<br><br>' .
        'Esto usualmente significa que el archivo <code>class-tgm-plugin-activation.php</code> está corrupto, vacío o es de una versión muy antigua.'
    );
}

// ----------------------------------------------------------------
// FIN DE LA PRUEBA DE DEPURACIÓN
// ----------------------------------------------------------------


// Si pasamos ambas pruebas, este código (que es el mismo de antes)
// debería funcionar.

add_action( 'plugins_loaded', 'repae_hook_into_tgm', 9 );

function repae_hook_into_tgm() {
    add_action( 'tgm_register', 'repae_register_required_plugins' );
}

function repae_register_required_plugins() {
    $plugins = array(
        array(
            'name'      => 'Advanced Custom Fields',
            'slug'      => 'advanced-custom-fields',
            'required'  => true,
            'force_activation' => true,
        ),
    );

    $config = array(
        'id'           => 'repae-configurador',
        'default_path' => '',
        'menu'         => 'repae-install-plugins',
        'parent_slug'  => 'plugins.php',
        'capability'   => 'manage_options',
        'has_notices'  => true,
        'dismissable'  => false,
        'is_automatic' => false,
    );

    tgmpa( $plugins, $config );
}