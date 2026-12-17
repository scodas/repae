<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Esta función se ejecuta UNA SOLA VEZ cuando el plugin se activa
 * (la registramos en nuestro archivo principal repae-configurador.php)
 */
function repae_auto_import_acf_fields() {

    // Primero, verificamos si la función de ACF para importar existe.
    // Esto previene un error fatal si ACF no estuviera activo por alguna razón.
    if ( ! function_exists( 'acf_import_field_group' ) ) {
        // ACF no está activo, así que no hacemos nada.
        return;
    }

    // Definimos la ruta a nuestro archivo JSON
    // (Usamos la constante que definimos en el archivo principal)
    $json_file_path = REPAE_PLUGIN_DIR . 'acf-json/acf-export-profesionales.json';

    // Verificamos que el archivo exista
    if ( ! file_exists( $json_file_path ) ) {
        return; // El archivo no está, no podemos importar.
    }

    // Leemos el contenido del archivo JSON
    $json_data = file_get_contents( $json_file_path );

    // Decodificamos el JSON a un array de PHP
    $field_group = json_decode( $json_data, true );

    // Si el grupo de campos es válido...
    if ( ! empty( $field_group ) ) {
        
        // ¡Importamos el grupo de campos!
        // Esta es la función mágica de ACF.
        acf_import_field_group( $field_group );
    }
}