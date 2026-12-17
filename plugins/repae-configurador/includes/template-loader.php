<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Filtro para interceptar la jerarquía de plantillas de WordPress.
 *
 * Cuando WordPress va a mostrar un post individual, comprueba si es
 * de nuestro CPT "profesional". Si lo es, le forzamos a usar
 * nuestra plantilla personalizada de /templates/single-profesional.php
 */
function repae_load_single_profesional_template( $template ) {

    // Comprueba si estamos viendo un post individual ('is_single')
    // y si el tipo de post es 'profesional'
    if ( is_singular( 'profesional' ) ) {
        
        // Esta es la ruta a nuestra plantilla personalizada
        $plugin_template = REPAE_PLUGIN_DIR . 'templates/single-profesional.php';

        // Comprobamos si el archivo existe en nuestra carpeta /templates/
        if ( file_exists( $plugin_template ) ) {
            // Si existe, le decimos a WordPress que use este archivo
            return $plugin_template;
        }
    }

    // Si no es un CPT "profesional", WordPress continúa
    // con su proceso normal y usa la plantilla del tema.
    return $template;
}

// Enganchamos nuestra función al filtro 'single_template'
add_filter( 'single_template', 'repae_load_single_profesional_template' );