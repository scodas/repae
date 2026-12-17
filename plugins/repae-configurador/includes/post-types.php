<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Función para registrar todos nuestros tipos de contenido y taxonomías.
 */
function repae_register_content_types() {

    // --- INICIO: REGISTRAR EL CUSTOM POST TYPE (CPT) "PROFESIONAL" ---

    $labels_cpt = array(
        'name'          => _x( 'Profesionales', 'Post Type General Name', 'repae-configurador' ),
        'singular_name' => _x( 'Profesional', 'Post Type Singular Name', 'repae-configurador' ),
        'menu_name'     => __( 'Directorio', 'repae-configurador' ),
        'all_items'     => __( 'Todos los Profesionales', 'repae-configurador' ),
        'add_new_item'  => __( 'Añadir Nuevo Profesional', 'repae-configurador' ),
        'edit_item'     => __( 'Editar Profesional', 'repae-configurador' ),
    );
    $args_cpt = array(
        'label'         => __( 'Profesional', 'repae-configurador' ),
        'description'   => __( 'Directorio de Profesionales de REPAE', 'repae-configurador' ),
        'labels'        => $labels_cpt,
        'supports'      => array( 'title', 'editor', 'thumbnail', 'revisions', 'author' ),
        'hierarchical'  => false,
        'public'        => true,
        'show_ui'       => true,
        'show_in_menu'  => true,
        'menu_position' => 5,
        'menu_icon'     => 'dashicons-businessperson',
        'has_archive'   => 'profesionales',
        'rewrite'       => array( 'slug' => 'profesionales' ),
    );
    register_post_type( 'profesional', $args_cpt );

    // --- FIN: REGISTRAR CPT "PROFESIONAL" ---


    // --- INICIO: REGISTRAR TAXONOMÍA "ÁREAS DE ESPECIALIDAD" ---

    $labels_tax_area = array(
        'name'          => _x( 'Áreas de Especialidad', 'Taxonomy General Name', 'repae-configurador' ),
        'singular_name' => _x( 'Área de Especialidad', 'Taxonomy Singular Name', 'repae-configurador' ),
    );
    $args_tax_area = array(
        'labels'        => $labels_tax_area,
        'hierarchical'  => true,
        'public'        => true,
        'show_ui'       => true,
        'show_admin_column' => true,
    );
    register_taxonomy( 'area_especialidad', array( 'profesional' ), $args_tax_area );

    // --- FIN: REGISTRAR TAXONOMÍA "ÁREAS DE ESPECIALIDAD" ---


    // --- INICIO: REGISTRAR TAXONOMÍA "IDIOMAS DE TRABAJO" ---

    $labels_tax_idioma = array(
        'name'          => _x( 'Idiomas de Trabajo', 'Taxonomy General Name', 'repae-configurador' ),
        'singular_name' => _x( 'Idioma de Trabajo', 'Taxonomy Singular Name', 'repae-configurador' ),
    );
    $args_tax_idioma = array(
        'labels'        => $labels_tax_idioma,
        'hierarchical'  => false,
        'public'        => true,
        'show_ui'       => true,
        'show_admin_column' => true,
    );
    register_taxonomy( 'idioma_trabajo', array( 'profesional' ), $args_tax_idioma );

    // --- FIN: REGISTRAR TAXONOMÍA "IDIOMAS DE TRABAJO" ---


    // --- INICIO: REGISTRAR TAXONOMÍA "NIVEL DE EXPERIENCIA GENERAL" ---

    $labels_tax_exp = array(
        'name'          => _x( 'Nivel de experiencia general', 'Taxonomy General Name', 'repae-configurador' ),
        'singular_name' => _x( 'Nivel de experiencia general', 'Taxonomy Singular Name', 'repae-configurador' ),
    );
    $args_tax_exp = array(
        'labels'        => $labels_tax_exp,
        'hierarchical'  => true,
        'public'        => true,
        'show_ui'       => true,
        'show_admin_column' => true,
    );
    register_taxonomy( 'experiencia', array( 'profesional' ), $args_tax_exp );

    // --- FIN: REGISTRAR TAXONOMÍA "NIVEL DE EXPERIENCIA GENERAL" ---


    // --- INICIO: REGISTRAR TAXONOMÍA "NIVEL DE EXPERIENCIA EN EVALUACIÓN" ---

    $labels_tax_exp_eval = array(
        'name'          => _x( 'Nivel de experiencia en evaluación', 'Taxonomy General Name', 'repae-configurador' ),
        'singular_name' => _x( 'Nivel de experiencia en evaluación', 'Taxonomy Singular Name', 'repae-configurador' ),
    );
    $args_tax_exp_eval = array(
        'labels'        => $labels_tax_exp_eval,
        'hierarchical'  => true,
        'public'        => true,
        'show_ui'       => true,
        'show_admin_column' => true,
    );
    register_taxonomy( 'experiencia_evaluacion', array( 'profesional' ), $args_tax_exp_eval );

    // --- FIN: REGISTRAR TAXONOMÍA "NIVEL DE EXPERIENCIA EN EVALUACIÓN" ---

}

add_action( 'init', 'repae_register_content_types', 0 );

/**
 * Registrar el campo local "Formación académica" para el CPT Profesional.
 */
add_action('acf/init', 'repae_register_academic_field');
function repae_register_academic_field() {
    if ( function_exists('acf_add_local_field_group') ) {
        acf_add_local_field_group(array(
            'key' => 'group_repae_formacion_academica',
            'title' => 'Formación académica',
            'fields' => array(
                array(
                    'key' => 'field_formacion_academica',
                    'label' => 'Formación académica',
                    'name' => 'formacion_academica',
                    'type' => 'text',
                    'instructions' => 'Ingrese su formación académica principal (ej: Lic. en Sociología, Magíster en Evaluación)',
                    'required' => 0,
                    'conditional_logic' => 0,
                    'wrapper' => array(
                        'width' => '',
                        'class' => '',
                        'id' => '',
                    ),
                    'default_value' => '',
                    'placeholder' => 'Ej: Lic. en Sociología, Magíster en Evaluación de Proyectos',
                    'prepend' => '',
                    'append' => '',
                    'maxlength' => '',
                )
            ),
            'location' => array(
                array(
                    array(
                        'param' => 'post_type',
                        'operator' => '==',
                        'value' => 'profesional',
                    ),
                ),
            ),
            'menu_order' => 10,
            'position' => 'normal',
            'style' => 'default',
            'label_placement' => 'top',
            'instruction_placement' => 'label',
            'hide_on_screen' => '',
            'active' => true,
            'description' => '',
        ));
    }
}

/**
 * Sincronizar los campos de taxonomía de ACF con los términos reales de taxonomía.
 * ACF guarda el valor en meta pero no siempre llama a wp_set_object_terms().
 */
add_action('acf/save_post', 'repae_sync_taxonomy_terms_on_save', 15);
function repae_sync_taxonomy_terms_on_save($post_id) {
    // Solo para nuestro CPT
    if (get_post_type($post_id) !== 'profesional') {
        return;
    }

    // Sincronizar experiencia general
    $exp_general = get_field('experiencia', $post_id);
    if (!empty($exp_general)) {
        $term_ids = is_array($exp_general) ? $exp_general : array($exp_general);
        wp_set_object_terms($post_id, $term_ids, 'experiencia', false);
    }

    // Sincronizar experiencia en evaluación
    $exp_eval = get_field('experiencia_evaluacion', $post_id);
    if (!empty($exp_eval)) {
        $term_ids = is_array($exp_eval) ? $exp_eval : array($exp_eval);
        wp_set_object_terms($post_id, $term_ids, 'experiencia_evaluacion', false);
    }
}

/**
 * También sincronizar al guardar desde el backend de WordPress
 */
add_action('save_post_profesional', 'repae_sync_taxonomy_terms_on_save_backend', 10, 1);
function repae_sync_taxonomy_terms_on_save_backend($post_id) {
    // Evitar autosaves y revisiones
    if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
    if (wp_is_post_revision($post_id)) return;
    if (wp_is_post_autosave($post_id)) return;

    repae_sync_taxonomy_terms_on_save($post_id);
}
