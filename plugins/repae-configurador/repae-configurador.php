<?php
/**
 * Plugin Name:       REPAE - Configurador del Directorio
 * Plugin URI:        https://tu-sitio-web.com
 * Description:       Un plugin "configurador" que crea el directorio de profesionales de REPAE.
 * Version:           1.0.1 
 * Author:            Tu Nombre
 * Author URI:        https://tu-sitio-web.com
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
require_once REPAE_PLUGIN_DIR . 'includes/tgm-setup.php';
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
    add_role(
        'profesional_aprobado',
        __( 'Profesional Aprobado', 'repae-configurador' ),
        get_role('author')->capabilities // Copia las capacidades del rol 'Autor'
    );

    require_once REPAE_PLUGIN_DIR . 'includes/post-types.php';
    repae_register_content_types(); 
    
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'repae_plugin_activate' );