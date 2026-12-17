<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * El "Handler" que escucha la solicitud AJAX.
 * El nombre de la función se construye con:
 * 'wp_ajax_' + (el 'action' que definimos en JS: 'repae_filter_professionals')
 */
add_action( 'wp_ajax_repae_filter_professionals', 'repae_ajax_filter_handler' );

/**
 * WordPress también necesita un hook para usuarios NO logueados
 * (visitantes públicos del directorio)
 */
add_action( 'wp_ajax_nopriv_repae_filter_professionals', 'repae_ajax_filter_handler' );


/**
 * Esta es la función que se ejecuta cuando llega la solicitud AJAX.
 */
function repae_ajax_filter_handler() {

    // 1. Seguridad: Verificar el 'nonce' (solo para usuarios logueados, para evitar fallos de caché en visitantes públicos)
    if ( is_user_logged_in() ) {
        if ( ! check_ajax_referer( 'repae_ajax_nonce', 'nonce', false ) ) {
            wp_send_json_error( 'Nonce de seguridad inválido.' );
            wp_die(); // Detener ejecución
        }
    }

    // 2. Construir los argumentos de la consulta (WP_Query)
    // basado en los filtros recibidos
    $args = array(
        'post_type'      => 'profesional',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    );

    // 3. Recibir y "sanitizar" (limpiar) los datos del filtro
    $keyword = isset( $_POST['keyword'] ) ? sanitize_text_field( $_POST['keyword'] ) : '';
    $area    = isset( $_POST['area'] ) ? sanitize_text_field( $_POST['area'] ) : '';
    $idioma  = isset( $_POST['idioma'] ) ? sanitize_text_field( $_POST['idioma'] ) : '';
    $experiencia = isset( $_POST['experiencia'] ) ? sanitize_text_field( $_POST['experiencia'] ) : '';

    // 4. Añadir filtro de Palabra Clave (si existe)
    // 's' es el parámetro de búsqueda nativo de WordPress (busca en Título y Contenido)
    if ( ! empty( $keyword ) ) {
        $args['s'] = $keyword;
    }

    // 5. Añadir filtros de Taxonomía (si existen)
    $args['tax_query'] = array(
        'relation' => 'AND', // Ambos filtros deben cumplirse
    );

    if ( ! empty( $area ) ) {
        $args['tax_query'][] = array(
            'taxonomy' => 'area_especialidad',
            'field'    => 'slug',
            'terms'    => $area,
        );
    }

    if ( ! empty( $idioma ) ) {
        $args['tax_query'][] = array(
            'taxonomy' => 'idioma_trabajo',
            'field'    => 'slug',
            'terms'    => $idioma,
        );
    }
    
    if ( ! empty( $experiencia ) ) {
        $args['tax_query'][] = array(
            'taxonomy' => 'experiencia',
            'field'    => 'slug',
            'terms'    => $experiencia,
        );
    }

    // 6. Ejecutar la consulta y obtener el HTML
    // ¡Reutilizamos la función que creamos en el Paso 5!
    // Esta es la belleza del código modular.
    $html_results = repae_get_directory_loop( $args );

    // 7. Devolver el HTML al JavaScript
    echo $html_results;

    // ¡Importante! Siempre 'wp_die()' al final de un handler de AJAX
    wp_die(); 
}

/**
 * Registrar el endpoint de AJAX para obtener los detalles de perfil del profesional
 */
add_action( 'wp_ajax_repae_get_professional_profile', 'repae_ajax_get_profile_handler' );
add_action( 'wp_ajax_nopriv_repae_get_professional_profile', 'repae_ajax_get_profile_handler' );

function repae_ajax_get_profile_handler() {
    // 1. Obtener y sanitizar el ID del post
    $post_id = isset( $_POST['post_id'] ) ? intval( $_POST['post_id'] ) : 0;
    if ( ! $post_id ) {
        wp_send_json_error( 'ID de profesional inválido.' );
        wp_die();
    }

    $post = get_post( $post_id );
    if ( ! $post || $post->post_type !== 'profesional' ) {
        wp_send_json_error( 'Profesional no encontrado.' );
        wp_die();
    }

    // Permitir ver el perfil si está publicado, O si el usuario actual tiene permisos de edición (autor o administrador)
    if ( $post->post_status !== 'publish' && ! current_user_can( 'edit_post', $post_id ) ) {
        wp_send_json_error( 'Profesional no encontrado.' );
        wp_die();
    }

    // 2. Generar el HTML para el modal
    ob_start();
    ?>
    <div class="repae-modal-profile-header">
        <?php 
        $foto = get_field('fotografia', $post_id);
        if ( $foto ) : 
        ?>
            <div class="repae-modal-profile-foto">
                <?php 
                if ( is_numeric( $foto ) ) {
                    echo wp_get_attachment_image( $foto, 'medium' );
                } elseif ( is_array( $foto ) && isset( $foto['id'] ) ) {
                    echo wp_get_attachment_image( $foto['id'], 'medium' );
                } else {
                    $attachment_id = attachment_url_to_postid( $foto );
                    if ( $attachment_id ) {
                        echo wp_get_attachment_image( $attachment_id, 'medium' );
                    } else {
                        echo '<img src="' . esc_url( $foto ) . '" alt="' . esc_attr( get_the_title( $post_id ) ) . '">';
                    }
                }
                ?>
            </div>
        <?php endif; ?>
        
        <div class="repae-modal-profile-title-block">
            <h2 class="repae-modal-profile-name"><?php echo esc_html( get_the_title( $post_id ) ); ?></h2>
            <?php 
            $niveles = get_the_terms( $post_id, 'experiencia' );
            if ( $niveles && ! is_wp_error( $niveles ) ) {
                echo '<div class="repae-modal-profile-nivel">';
                foreach ( $niveles as $nivel ) {
                    echo '<span class="nivel-tag">' . esc_html( $nivel->name ) . '</span>';
                }
                echo '</div>';
            }
            ?>

            <?php 
            $formacion = get_field('formacion_academica', $post_id);
            if ( $formacion ) : 
            ?>
                <div class="repae-modal-profile-academic">
                    <span class="academic-icon">🎓</span> <?php echo esc_html( $formacion ); ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="repae-modal-profile-body">
        <div class="repae-modal-profile-sidebar">
            <div class="repae-modal-box repae-modal-contact">
                <h3>Contacto</h3>
                <ul>
                    <?php $linkedin = get_field('perfil_linkedin', $post_id); ?>
                    <?php if ( $linkedin ) : ?>
                        <li><strong>LinkedIn:</strong> <a href="<?php echo esc_url( $linkedin ); ?>" target="_blank" rel="noopener noreferrer">Ver Perfil</a></li>
                    <?php endif; ?>

                    <?php $website = get_field('sitio_web_profesional', $post_id); ?>
                    <?php if ( $website ) : ?>
                        <li><strong>Sitio Web:</strong> <a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener noreferrer">Visitar Sitio</a></li>
                    <?php endif; ?>

                    <?php $email = get_field('correo_electronico_contacto', $post_id); ?>
                    <?php if ( $email ) : ?>
                        <li><strong>Email:</strong> <a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a></li>
                    <?php endif; ?>

                    <?php $telefono = get_field('telefono_contacto', $post_id); ?>
                    <?php if ( $telefono ) : ?>
                        <li><strong>Teléfono:</strong> <?php echo esc_html( $telefono ); ?></li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>

        <div class="repae-modal-profile-main">
            <?php $resena = get_field('resena_breve', $post_id); ?>
            <?php if ( $resena ) : ?>
                <div class="repae-modal-resena">
                    <p><em><?php echo esc_html( $resena ); ?></em></p>
                </div>
            <?php endif; ?>

            <div class="repae-modal-skills-grid">
                <?php 
                $areas = get_the_terms( $post_id, 'area_especialidad' );
                if ( $areas && ! is_wp_error( $areas ) ) : ?>
                    <div class="repae-modal-box">
                        <h3>Áreas de Especialidad</h3>
                        <ul class="repae-modal-tags">
                            <?php foreach ( $areas as $area ) : ?>
                                <li><?php echo esc_html( $area->name ); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <?php 
                $idiomas = get_the_terms( $post_id, 'idioma_trabajo' );
                if ( $idiomas && ! is_wp_error( $idiomas ) ) : ?>
                    <div class="repae-modal-box">
                        <h3>Idiomas de Trabajo</h3>
                        <ul class="repae-modal-tags">
                            <?php foreach ( $idiomas as $idioma ) : ?>
                                <li><?php echo esc_html( $idioma->name ); ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>

            <?php if ( ! empty( trim( $post->post_content ) ) ) : ?>
                <div class="repae-modal-content-full">
                    <h3 class="repae-modal-section-title">Información Adicional</h3>
                    <?php 
                    echo wp_kses_post( apply_filters( 'the_content', $post->post_content ) ); 
                    ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php
    $html = ob_get_clean();
    wp_send_json_success( $html );
    wp_die();
}