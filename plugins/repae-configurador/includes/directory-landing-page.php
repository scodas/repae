<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Registra el shortcode [repae_directorio_inicio]
 */
function repae_register_landing_shortcode() {
    add_shortcode( 'repae_directorio_inicio', 'repae_display_landing_page_html' );
}
add_action( 'init', 'repae_register_landing_shortcode' );

/**
 * Genera el HTML para la página de bienvenida del directorio
 */
function repae_display_landing_page_html() {
    wp_enqueue_style( 'repae-landing-styles' );
    
    // Obtenemos la URL de la página del directorio (asumiendo que es /directorio/)
    $directory_url = home_url('/directorio/');
    // URL para asociarse (la que nos diste)
    $asociarte_url = 'https://repae.org.py/asociarte/';

    ob_start();
    ?>
    
    <div class="repae-landing-container">
        <div class="repae-landing-card">
            <div class="repae-landing-left">
                <!-- Icono de Red de Profesionales -->
                <div class="repae-landing-icon-wrapper">
                    <svg class="repae-landing-icon-main" width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="#d9534f" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
                </div>
                <span class="repae-badge">Red Paraguaya de Evaluación</span>
                <h1>Directorio de Profesionales</h1>
                <p class="repae-lead">
                    Conectando evaluadores y evaluadoras en Paraguay. Un espacio diseñado para visibilizar a nuestros miembros y facilitar la conexión entre profesionales, organizaciones y demandantes de servicios de evaluación.
                </p>
                <div class="repae-actions">
                    <a href="<?php echo esc_url( $directory_url ); ?>" class="repae-btn repae-btn-primary">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="repae-btn-icon"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
                        Explorar el Directorio
                    </a>
                </div>
            </div>
            <div class="repae-landing-right">
                <!-- Ilustración Decorativa Abstracta -->
                <div class="repae-landing-decor-wrapper">
                    <svg class="repae-landing-illustration" width="100" height="100" viewBox="0 0 24 24" fill="none" stroke="rgba(255, 255, 255, 0.12)" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><path d="M12 2a15.3 15.3 0 0 1 4 10 15.3 15.3 0 0 1-4 10 15.3 15.3 0 0 1-4-10 15.3 15.3 0 0 1 4-10z"></path><path d="M2 12h20"></path></svg>
                </div>
                <div class="repae-member-box">
                    <h2>Beneficio Exclusivo</h2>
                    <p>
                        La participación en este directorio es exclusiva para socios y socias activos de la REPAE. Solicitá tu membresía hoy mismo.
                    </p>
                    <div class="repae-member-actions">
                        <a href="<?php echo esc_url( $asociarte_url ); ?>" class="repae-btn repae-btn-secondary" target="_blank" rel="noopener noreferrer">
                            Solicitar Membresía
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Nueva tarjeta: Acceso para Miembros -->
        <div class="repae-landing-info-card">
            <div class="repae-info-header">
                <div class="repae-info-icon-wrapper">
                    <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="#d9534f" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>
                </div>
                <div>
                    <span class="repae-info-badge">Acceso para Miembros</span>
                    <h2>¿Ya sos socio de REPAE?</h2>
                </div>
            </div>

            <p class="repae-info-description">
                El Directorio de Profesionales es un beneficio exclusivo para miembros activos de la Red Paraguaya de Evaluación. 
                Si ya sos parte de REPAE, seguí estos pasos para obtener tu cuenta y gestionar tu perfil profesional.
            </p>

            <div class="repae-info-steps">
                <div class="repae-info-step">
                    <div class="repae-step-number">1</div>
                    <div class="repae-step-content">
                        <h3>Asociate a REPAE</h3>
                        <p>Si aún no sos socio, completá el formulario en 
                        <a href="<?php echo esc_url( $asociarte_url ); ?>" target="_blank" rel="noopener noreferrer">repae.org.py/asociarte</a> 
                        para solicitar tu membresía a la Red.</p>
                    </div>
                </div>

                <div class="repae-info-step">
                    <div class="repae-step-number">2</div>
                    <div class="repae-step-content">
                        <h3>Registrate en el sitio</h3>
                        <p>Una vez que seas socio, creá tu cuenta en 
                        <a href="<?php echo esc_url( home_url('/wp-login.php?action=register') ); ?>" target="_blank" rel="noopener noreferrer">nuestro formulario de registro</a> 
                        para solicitar tu acceso al directorio.</p>
                    </div>
                </div>

                <div class="repae-info-step">
                    <div class="repae-step-number">3</div>
                    <div class="repae-step-content">
                        <h3>Activación por administración</h3>
                        <p>Una persona administradora de REPAE revisará tu solicitud y activará tu cuenta, 
                        asignándote el rol de profesional en el directorio.</p>
                    </div>
                </div>

                <div class="repae-info-step">
                    <div class="repae-step-number">4</div>
                    <div class="repae-step-content">
                        <h3>Completá y mantené tu perfil</h3>
                        <p>Una vez activada tu cuenta, ingresá a 
                        <a href="<?php echo esc_url( home_url('/mi-perfil/') ); ?>">mi-perfil</a> 
                        para completar tus datos profesionales, áreas de especialidad, experiencia y mantenelos actualizados para ser visible ante toda la comunidad.</p>
                    </div>
                </div>
            </div>

            <div class="repae-info-actions">
                <a href="<?php echo esc_url( home_url('/wp-login.php?action=register') ); ?>" class="repae-btn repae-btn-primary" target="_blank" rel="noopener noreferrer">
                    Crear mi Cuenta
                </a>
            </div>
        </div>
    </div>
    
    <?php
    return ob_get_clean();
}