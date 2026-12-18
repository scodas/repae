<?php
/**
 * Plugin Name:       REPAE - Configurador del Directorio
 * Plugin URI:        https://github.com/scodas/repae
 * Description:       Directorio de Profesionales de la REPAE: fichas, buscador y edición del perfil. La visibilidad de cada ficha la decide el plugin REPAE Socios según el estado del socio.
 * Version:           1.1.0
 * Author:            Red Paraguaya de Evaluación
 * Author URI:        https://repae.org.py
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       repae-configurador
 */

// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// 1. Definir Constantes
define( 'REPAE_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );


// 2. Cargar los Componentes (en cada carga de página)
// Antes se cargaba la librería TGM, que detenía todo el sitio si faltaba un archivo.
// Ahora solo se avisa en el escritorio si falta Advanced Custom Fields.
add_action(
    'admin_notices',
    function () {
        if ( ! function_exists( 'acf_form' ) && current_user_can( 'activate_plugins' ) ) {
            echo '<div class="notice notice-error"><p>El Directorio de la REPAE necesita el plugin Advanced Custom Fields activo.</p></div>';
        }
    }
);
require_once REPAE_PLUGIN_DIR . 'includes/post-types.php';
require_once REPAE_PLUGIN_DIR . 'includes/directory-shortcode.php';
require_once REPAE_PLUGIN_DIR . 'includes/ajax-handler.php';
require_once REPAE_PLUGIN_DIR . 'includes/template-loader.php';

// ¡¡CAMBIO DE ORDEN!! Cargamos la lógica de usuario PRIMERO
require_once REPAE_PLUGIN_DIR . 'includes/user-registration.php';
// Cargamos el formulario de perfil SEGUNDO
require_once REPAE_PLUGIN_DIR . 'includes/frontend-profile-form.php';

// Cargar la página de bienvenida (¡NUEVA LÍNEA!)
require_once REPAE_PLUGIN_DIR . 'includes/directory-landing-page.php';

// 3. Registrar los Ganchos (Hooks) de Activación
function repae_plugin_activate() {
    
    require_once REPAE_PLUGIN_DIR . 'includes/acf-import.php';
    repae_auto_import_acf_fields();

    // Añadir roles personalizados al activar el plugin
    add_role(
        'profesional_pendiente',
        __( 'Profesional Pendiente', 'repae-configurador' ),
        array( 'read' => true, )
    );
    // Solo lectura: la ficha se edita desde /mi-perfil/, no desde el escritorio.
    add_role(
        'profesional_aprobado',
        __( 'Profesional Aprobado', 'repae-configurador' ),
        array( 'read' => true )
    );

    require_once REPAE_PLUGIN_DIR . 'includes/post-types.php';
    repae_register_content_types(); 
    
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'repae_plugin_activate' );