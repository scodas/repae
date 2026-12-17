<?php
/**
 * Plantilla para mostrar un Perfil de Profesional individual
 * (Versión con ESTRUCTURA CORREGIDA)
 */

// Carga el encabezado de tu tema (header.php)
get_header();
?>

<article id="post-<?php the_ID(); ?>" <?php post_class('profesional-article'); ?>>

    <div id="profesional-profile-container">

        <?php
        // Inicia el Loop de WordPress
        while ( have_posts() ) : the_post();
        ?>

            <header class="profesional-header">

                <?php
                $foto = get_field('fotografia'); // Puede ser URL, ID o Array
                if ( $foto ) :
                ?>
                    <div class="profesional-foto-grande">
                        <?php
                        if ( is_numeric( $foto ) ) {
                            echo wp_get_attachment_image( $foto, 'large' );
                        } elseif ( is_array( $foto ) && isset( $foto['id'] ) ) {
                            echo wp_get_attachment_image( $foto['id'], 'large' );
                        } else {
                            // Intentar obtener ID desde la URL
                            $attachment_id = attachment_url_to_postid( $foto );
                            if ( $attachment_id ) {
                                echo wp_get_attachment_image( $attachment_id, 'large' );
                            } else {
                                // Fallback: mostrar la URL directamente
                                echo '<img src="' . esc_url( $foto ) . '" alt="' . esc_attr( get_the_title() ) . '">';
                            }
                        }
                        ?>
                    </div>
                <?php endif; ?>

                <div class="profesional-titulo">
                    <h1 class="entry-title"><?php the_title(); ?></h1>

                    <?php
                    $nivel_general = get_the_terms( get_the_ID(), 'experiencia' );
                    $nivel_eval = get_the_terms( get_the_ID(), 'experiencia_evaluacion' );
                    ?>

                    <div class="profesional-niveles">
                        <?php if ( $nivel_general && ! is_wp_error( $nivel_general ) ) : ?>
                            <div class="profesional-nivel">
                                <span class="nivel-label">Experiencia general:</span>
                                <?php foreach ( $nivel_general as $nivel ) : ?>
                                    <span class="nivel-tag"><?php echo esc_html( $nivel->name ); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>

                        <?php if ( $nivel_eval && ! is_wp_error( $nivel_eval ) ) : ?>
                            <div class="profesional-nivel">
                                <span class="nivel-label">Experiencia en evaluación:</span>
                                <?php foreach ( $nivel_eval as $nivel ) : ?>
                                    <span class="nivel-tag"><?php echo esc_html( $nivel->name ); ?></span>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

            </header> <div class="profesional-body-content">

                <aside class="profesional-sidebar">

                    <div class="contact-info box">
                        <h3>Información de Contacto</h3>
                        <ul>
                            <?php $linkedin = get_field('perfil_linkedin'); ?>
                            <?php if ( $linkedin ) : ?>
                                <li><strong>LinkedIn:</strong> <a href="<?php echo esc_url( $linkedin ); ?>" target="_blank" rel="noopener noreferrer">Ver Perfil</a></li>
                            <?php endif; ?>

                            <?php $website = get_field('sitio_web_profesional'); ?>
                            <?php if ( $website ) : ?>
                                <li><strong>Sitio Web:</strong> <a href="<?php echo esc_url( $website ); ?>" target="_blank" rel="noopener noreferrer">Visitar Sitio</a></li>
                            <?php endif; ?>

                            <?php $email = get_field('correo_electronico_contacto'); ?>
                            <?php if ( $email ) : ?>
                                <li><strong>Email:</strong> <a href="mailto:<?php echo esc_attr( $email ); ?>"><?php echo esc_html( $email ); ?></a></li>
                            <?php endif; ?>

                            <?php $telefono = get_field('telefono_contacto'); ?>
                            <?php if ( $telefono ) : ?>
                                <li><strong>Teléfono:</strong> <?php echo esc_html( $telefono ); ?></li>
                            <?php endif; ?>
                        </ul>
                    </div>

                    </aside> <div class="profesional-main">

                    <?php $resena = get_field('resena_breve'); ?>
                    <?php if ( $resena ) : ?>
                        <div class="profesional-resena-breve">
                            <p><?php echo esc_html( $resena ); ?></p>
                        </div>
                    <?php endif; ?>

                    <div class="entry-content">
                        <?php the_content(); ?>
                    </div>

                    <?php
                    $areas = get_the_terms( get_the_ID(), 'area_especialidad' );
                    if ( $areas && ! is_wp_error( $areas ) ) : ?>
                        <div class="tax-info box">
                            <h3>Áreas de Especialidad</h3>
                            <ul class="tax-tags">
                                <?php foreach ( $areas as $area ) : ?>
                                    <li><?php echo esc_html( $area->name ); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <?php
                    $idiomas = get_the_terms( get_the_ID(), 'idioma_trabajo' );
                    if ( $idiomas && ! is_wp_error( $idiomas ) ) : ?>
                        <div class="tax-info box">
                            <h3>Idiomas de Trabajo</h3>
                            <ul class="tax-tags">
                                <?php foreach ( $idiomas as $idioma ) : ?>
                                    <li><?php echo esc_html( $idioma->name ); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    </div> </div> <?php
        // Fin del Loop
        endwhile;
        ?>

    </div> </article> <?php
// Carga el pie de página de tu tema (footer.php)
get_footer();
