<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registra el shortcode [repae_mi_perfil]
 */
function repae_register_profile_form_shortcode() {
    add_shortcode( 'repae_mi_perfil', 'repae_display_profile_form' );
}
add_action( 'init', 'repae_register_profile_form_shortcode' );

/**
 * Carga los scripts necesarios de ACF en el <head>
 * Y carga nuestro script de arreglo de etiqueta JS
 */
function repae_profile_form_scripts_and_head() {
    global $post;

    // Carga acf_form_head() si el shortcode está presente
    if ( is_a( $post, 'WP_Post' ) && has_shortcode( $post->post_content, 'repae_mi_perfil' ) ) {
        acf_form_head();
        
        // Carga nuestro script de arreglo de etiqueta
        wp_enqueue_script(
            'repae-profile-form-fix', // Nombre único
            plugin_dir_url( dirname( __FILE__ ) ) . 'js/profile-form-fix.js', // Ruta al nuevo JS
            array( 'jquery', 'acf-input' ), // Depende de jQuery y ACF
            '1.0.0', // Versión
            true // Cargar en el footer
        );
    }
}
// Usamos ganchos separados para head y scripts
add_action( 'wp_head', 'repae_profile_form_scripts_and_head', 5 ); 
add_action( 'wp_enqueue_scripts', 'repae_profile_form_scripts_and_head' ); 


/* * La función 'repae_get_profesional_post_for_user' ha sido MOVIDA
 * a 'user-registration.php' para arreglar una dependencia.
 */


/**
 * Muestra el formulario de edición de perfil.
 */
function repae_display_profile_form() {

    if ( ! function_exists('acf_form') ) {
        return '<p>Error: La función de formularios de ACF no está disponible.</p>';
    }

    if ( ! is_user_logged_in() ) {
        $login_url = wp_login_url( get_permalink() );
        if ( get_option( 'users_can_register' ) ) {
            $register_url = wp_registration_url();
            return '<p class="repae-form-notice">Por favor, <a href="' . esc_url( $login_url ) . '">inicia sesión</a> o <a href="' . esc_url( $register_url ) . '">regístrate</a> para editar tu perfil.</p>';
        } else {
            return '<p class="repae-form-notice">Por favor, <a href="' . esc_url( $login_url ) . '">inicia sesión</a> para editar tu perfil.</p>';
        }
    }

    $user_id = get_current_user_id();
    
    // Esta función ahora existe porque user-registration.php se cargó primero
    $profesional_post = repae_get_profesional_post_for_user( $user_id );

    if ( ! $profesional_post ) {
        return '<p class="repae-form-notice">No se encontró un perfil de profesional asociado a tu cuenta. Por favor, contacta al administrador.</p>';
    }

    ob_start();

    $form_settings = array(
        'post_id'       => $profesional_post->ID,
        'field_groups' => array( 2473, 'group_repae_formacion_academica' ), // ID del Grupo y clave del campo local
        'post_title'    => true,
        'post_content'  => false,
        'submit_value'      => 'Actualizar Perfil',
        'updated_message'   => 'Perfil actualizado con éxito.',
        'html_submit_button'  => '<input type="submit" class="acf-button button button-primary button-large" value="%s" />', 
        // Subida simple de la foto: no requiere el permiso de la biblioteca de medios.
        'uploader'          => 'basic',
    );

    acf_form( $form_settings );

    return ob_get_clean();
}

/**
 * Al guardar el formulario de perfil en el frontend, cambiar el estado del post a 'publish'
 */
function repae_publish_post_on_profile_save( $post_id ) {
    // Si no es el frontend o no es un post tipo profesional, no hacer nada
    if ( is_admin() || get_post_type( $post_id ) !== 'profesional' ) {
        return;
    }
    
    $current_status = get_post_status( $post_id );
    if ( $current_status === 'draft' || $current_status === 'pending' ) {
        // Evitar bucle infinito al actualizar el post desactivando el hook temporalmente
        remove_action( 'acf/save_post', 'repae_publish_post_on_profile_save', 20 );
        wp_update_post( array(
            'ID'          => $post_id,
            'post_status' => 'publish'
        ) );
        add_action( 'acf/save_post', 'repae_publish_post_on_profile_save', 20 );
    }
}
add_action( 'acf/save_post', 'repae_publish_post_on_profile_save', 20 );