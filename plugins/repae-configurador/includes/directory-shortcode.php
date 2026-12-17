<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registra nuestro shortcode [repae_directorio]
 */
function repae_register_directory_shortcode() {
    add_shortcode( 'repae_directorio', 'repae_display_directory_html' );
}
add_action( 'init', 'repae_register_directory_shortcode' );


/**
 * La función principal que genera el HTML del directorio.
 */
function repae_display_directory_html() {

    // Encolar assets del directorio cuando el shortcode se ejecuta
    wp_enqueue_style( 'repae-directory-styles' );
    wp_enqueue_script( 'repae-directory-filter' );

    ob_start(); 
    ?>

    <div id="repae-directory-container">

        <div id="repae-filters">
            
            <form id="repae-filter-form">
                
                <div class="filter-item">
                    <label for="repae_keyword">Búsqueda por Nombre:</label>
                    <input type="text" id="repae_keyword" name="repae_keyword" placeholder="Ej: Ana Martínez...">
                </div>

                <div class="filter-item">
                    <label for="repae_area">Área de Especialidad:</label>
                    <select id="repae_area" name="repae_area">
                        <option value="">-- Todas --</option>
                        <?php 
                            $areas = get_terms( array( 'taxonomy' => 'area_especialidad', 'hide_empty' => false ) );
                            foreach ( $areas as $area ) {
                                echo '<option value="' . esc_attr( $area->slug ) . '">' . esc_html( $area->name ) . '</option>';
                            }
                        ?>
                    </select>
                </div>

                <div class="filter-item">
                    <label for="repae_idioma">Idioma de Trabajo:</label>
                    <select id="repae_idioma" name="repae_idioma">
                        <option value="">-- Todos --</option>
                        <?php 
                            $idiomas = get_terms( array( 'taxonomy' => 'idioma_trabajo', 'hide_empty' => false ) );
                            foreach ( $idiomas as $idioma ) {
                                echo '<option value="' . esc_attr( $idioma->slug ) . '">' . esc_html( $idioma->name ) . '</option>';
                            }
                        ?>
                    </select>
                </div>
                
                <div class="filter-item">
                    <label for="repae_experiencia">Nivel de Experiencia:</label>
                    <select id="repae_experiencia" name="repae_experiencia">
                        <option value="">-- Todos --</option>
                        <?php 
                            $niveles = get_terms( array( 'taxonomy' => 'experiencia', 'hide_empty' => false ) );
                            foreach ( $niveles as $nivel ) {
                                echo '<option value="' . esc_attr( $nivel->slug ) . '">' . esc_html( $nivel->name ) . '</option>';
                            }
                        ?>
                    </select>
                </div>

                <button type="reset" id="repae-filter-reset">Limpiar Filtros</button>

            </form> 

        </div> <div id="repae-results-container">
            <?php 
                echo repae_get_directory_loop(); 
            ?>
        </div> 

        <!-- Modal Premium para Perfil -->
        <div id="repae-profile-modal" class="repae-modal" style="display:none;">
            <div class="repae-modal-overlay"></div>
            <div class="repae-modal-wrapper">
                <button class="repae-modal-close" aria-label="Cerrar">&times;</button>
                <div class="repae-modal-content">
                    <div class="repae-modal-loader">
                        <div class="repae-spinner"></div>
                        <p>Cargando perfil...</p>
                    </div>
                </div>
            </div>
        </div>

        </div> <?php
    return ob_get_clean();
}


/**
 * Función que GENERA el HTML para el loop de profesionales.
 * (¡Versión actualizada con icono de LinkedIn!)
 */
function repae_get_directory_loop( $args = array() ) {

    $default_args = array(
        'post_type'      => 'profesional',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    );

    $query_args = wp_parse_args( $args, $default_args );
    $profesionales_query = new WP_Query( $query_args );

    ob_start();

    if ( $profesionales_query->have_posts() ) : ?>
        
        <div class="directory-grid">

            <?php while ( $profesionales_query->have_posts() ) : $profesionales_query->the_post(); ?>
                
                <div class="profesional-card">
                    
                    <?php 
                    $resena       = get_field('resena_breve');
                    $linkedin_url = get_field('perfil_linkedin'); // Obtenemos el LinkedIn
                    $foto         = get_field('fotografia'); // Puede ser URL, ID o Array
                    ?>

                    <?php if ( $foto ) : ?>
                        <div class="profesional-foto">
                            <a href="<?php the_permalink(); ?>" class="repae-open-modal" data-id="<?php the_ID(); ?>">
                                <?php 
                                if ( is_numeric( $foto ) ) {
                                    echo wp_get_attachment_image( $foto, 'medium' );
                                } elseif ( is_array( $foto ) && isset( $foto['id'] ) ) {
                                    echo wp_get_attachment_image( $foto['id'], 'medium' );
                                } else {
                                    // Intentar obtener ID desde la URL
                                    $attachment_id = attachment_url_to_postid( $foto );
                                    if ( $attachment_id ) {
                                        echo wp_get_attachment_image( $attachment_id, 'medium' );
                                    } else {
                                        // Fallback: mostrar la URL directamente
                                        echo '<img src="' . esc_url( $foto ) . '" alt="' . esc_attr( get_the_title() ) . '">';
                                    }
                                }
                                ?>
                            </a>
                        </div>
                    <?php endif; ?>

                    <div class="profesional-card-content">

                        <div class="profesional-nombre-header">
                            <h3 class="profesional-nombre">
                                <a href="<?php the_permalink(); ?>" class="repae-open-modal" data-id="<?php the_ID(); ?>"><?php the_title(); ?></a>
                            </h3>
                            
                            <?php if ( $linkedin_url ) : ?>
                                <a href="<?php echo esc_url( $linkedin_url ); ?>" class="profesional-linkedin-icon" target="_blank" rel="noopener noreferrer" title="Perfil de LinkedIn">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" role="img" aria-label="LinkedIn">
                                        <path d="M20.5 2h-17A1.5 1.5 0 002 3.5v17A1.5 1.5 0 003.5 22h17a1.5 1.5 0 001.5-1.5v-17A1.5 1.5 0 0020.5 2zM8 19H5v-9h3zM6.5 8.25A1.75 1.75 0 118.25 6.5 1.75 1.75 0 016.5 8.25zM19 19h-3v-4.75c0-1.2-1-2.25-2.25-2.25S11.5 13.05 11.5 14.25V19h-3v-9h3V11c1.2-1.8 3.0-2 4.5-2s3.5 1 3.5 3.5z"></path>
                                    </svg>
                                </a>
                            <?php endif; ?>
                        </div>


                        <?php 
                        $niveles = get_the_terms( get_the_ID(), 'experiencia' );
                        if ( $niveles && ! is_wp_error( $niveles ) ) : 
                            $nivel = $niveles[0]; // Usamos solo el primer nivel
                        ?>
                            <div class="profesional-nivel-tag">
                                <span class="nivel-tag"><?php echo esc_html( $nivel->name ); ?></span>
                            </div>
                        <?php endif; ?>



                    </div> </div> <?php endwhile; ?>

        </div> <?php
    wp_reset_postdata(); 

    else :
    ?>
        <p class="no-results">No se encontraron profesionales que coincidan con los criterios de búsqueda.</p>
    <?php
    endif;

    return ob_get_clean();
}


/**
 * Registra y carga nuestros scripts y estilos
 */
function repae_register_directory_assets() {

    // Registrar assets del directorio para poder encolarlos desde el shortcode
    wp_register_style(
        'repae-directory-styles',
        plugin_dir_url( dirname( __FILE__ ) ) . 'css/directory-styles.css',
        array(),
        '1.8.0' // Versión actualizada
    );

    wp_register_script(
        'repae-directory-filter',
        plugin_dir_url( dirname( __FILE__ ) ) . 'js/directory-filter.js',
        array( 'jquery' ),
        '1.8.1', 
        true
    );

    wp_localize_script(
        'repae-directory-filter',
        'repae_ajax_object',
        array(
            'ajax_url' => admin_url( 'admin-ajax.php' ),
            'nonce'    => wp_create_nonce( 'repae_ajax_nonce' )
        )
    );

    // 2. Cargar assets para la PÁGINA DE PERFIL INDIVIDUAL (se carga de forma estándar si es CPT profesional)
    if ( is_singular( 'profesional' ) ) {
        
        wp_enqueue_style(
            'repae-profile-styles', 
            plugin_dir_url( dirname( __FILE__ ) ) . 'css/profile-styles.css',
            array(),
            '2.1.0'
        );
    }
    
    // 3. Registrar assets para la PÁGINA DE BIENVENIDA (se encolará desde su shortcode)
    wp_register_style(
        'repae-landing-styles', 
        plugin_dir_url( dirname( __FILE__ ) ) . 'css/landing-page-styles.css',
        array(),
        '1.3.0'
    );
    
}
add_action( 'wp_enqueue_scripts', 'repae_register_directory_assets' );