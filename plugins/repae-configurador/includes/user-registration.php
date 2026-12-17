<?php
// No permitir el acceso directo al archivo
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


/**
 * 0. FUNCIÓN DE AYUDA
 * -------------------
 * Busca el post "Profesional" que le pertenece al ID de un usuario.
 */
function repae_get_profesional_post_for_user( $user_id ) {
    
    $query_args = array(
        'post_type'      => 'profesional',
        'post_status'    => 'any', 
        'author'         => $user_id,
        'posts_per_page' => 1,
        'cache_results'  => false
    );

    $profesional_query = new WP_Query( $query_args );

    if ( $profesional_query->have_posts() ) { 
        return $profesional_query->posts[0];
    }

    return false;
}


/**
 * 1. CAMBIAR EL ROL POR DEFECTO AL REGISTRARSE
 * --------------------------------------------
 */
function repae_change_default_role_on_register( $user_id ) {
    $user = new WP_User( $user_id );
    $user->set_role(''); 
    $user->add_role('profesional_pendiente');

    repae_notify_admin_on_pending_registration( $user );
}
add_action( 'user_register', 'repae_change_default_role_on_register', 10, 1 );


/**
 * 2. NOTIFICAR AL ADMINISTRADOR
 * -----------------------------
 */
function repae_notify_admin_on_pending_registration( $user ) {
    $admin_email = get_option( 'admin_email' );
    $user_data = get_userdata( $user->ID );
    
    $subject = '[' . get_bloginfo('name') . '] Nuevo Profesional Pendiente de Aprobación';
    $message = "Un nuevo usuario se ha registrado como Profesional Pendiente:\n\n";
    $message .= "Nombre de Usuario: " . $user_data->user_login . "\n";
    $message .= "Email: " . $user_data->user_email . "\n\n";
    $message .= "Por favor, revisa su perfil y cambia su rol a 'Profesional Aprobado' si corresponde:\n";
    $message .= admin_url( 'user-edit.php?user_id=' . $user->ID ) . "\n";
    
    wp_mail( $admin_email, $subject, $message );
}


/**
 * 3. ¡¡ARREGLO DE EMAIL!!
 * DETECTAR ACTUALIZACIÓN DE PERFIL Y CREAR POST
 * --------------------------------------------
 * Usamos 'profile_update' que es más fiable que 'set_user_role' para enviar emails.
 */
function repae_create_profile_on_profile_update( $user_id, $old_user_data ) {
    
    // Obtener los datos nuevos del usuario
    $new_user_data = get_userdata( $user_id );
    
    // Obtener el rol nuevo y el antiguo
    $new_role = ! empty( $new_user_data->roles ) ? $new_user_data->roles[0] : '';
    $old_role = ! empty( $old_user_data->roles ) ? $old_user_data->roles[0] : '';

    // Si el rol CAMBIÓ a 'profesional_aprobado'...
    if ( $new_role === 'profesional_aprobado' && $old_role !== 'profesional_aprobado' ) {
        
        $existing_profile = repae_get_profesional_post_for_user( $user_id );
        
        if ( $existing_profile ) {
            return; // Ya existe, no hacer nada
        }

        // --- No existe perfil, así que lo creamos ---
        $new_profile_data = array(
            'post_type'    => 'profesional',
            'post_title'   => $new_user_data->display_name, 
            'post_status'  => 'draft',
            'post_author'  => $user_id,
        );
        
        $post_id = wp_insert_post( $new_profile_data );
        
        // El envío de email ahora funcionará porque está en un gancho más estable
        if ( $post_id && ! is_wp_error( $post_id ) ) {
            repae_notify_user_profile_created( $user_id );
        }
    }
}
// Enganchamos a 'profile_update' que se dispara al guardar un usuario en el admin
add_action( 'profile_update', 'repae_create_profile_on_profile_update', 10, 2 );


/**
 * 4. NOTIFICAR AL USUARIO SOBRE LA APROBACIÓN
 * ------------------------------------------
 */
function repae_notify_user_profile_created( $user_id ) {
    $user_info = get_userdata( $user_id );
    $profile_page_url = home_url('/mi-perfil/'); 

    $subject = '¡Tu perfil de Profesional en ' . get_bloginfo('name') . ' ha sido aprobado!';
    $message = "Hola " . $user_info->display_name . ",\n\n";
    $message .= "Tu cuenta ha sido aprobada y hemos creado tu perfil de profesional.\n\n";
    $message .= "Por favor, visita el siguiente enlace para iniciar sesión y completar tu información:\n";
    $message .= $profile_page_url . "\n\n";
    $message .= "Gracias,\nEl equipo de " . get_bloginfo('name');
    
    // Forzamos las cabeceras para asegurar que el SMTP lo reconozca
    $headers = array('Content-Type: text/plain; charset=UTF-8');
    
    wp_mail( $user_info->user_email, $subject, $message, $headers );
}


/**
 * 5. ¡¡ARREGLO DE MENSAJE!!
 * Interceptar la redirección de registro.
 * -----------------------------------------------
 */
function repae_custom_registration_redirect( $redirect_to ) {
    // Redirigimos a la página de login con un parámetro nuestro
    return home_url( '/wp-login.php?registration=pending' );
}
// Este filtro se dispara DESPUÉS de que el usuario se registra
add_filter( 'registration_redirect', 'repae_custom_registration_redirect' );


/**
 * 6. ¡¡ARREGLO DE MENSAJE!!
 * Mostrar nuestro mensaje personalizado.
 * -----------------------------------------------
 */
function repae_custom_registration_message( $message ) {
    
    // Si vemos nuestro parámetro personalizado en la URL...
    if ( isset($_GET['registration']) && $_GET['registration'] === 'pending' ) {
        
        // Nuestro nuevo mensaje personalizado
        $new_message = '¡Registro completo! Tu solicitud ha sido enviada a los administradores para su aprobación. Recibirás un correo electrónico de bienvenida una vez que tu perfil sea activado.';
        
        // Devolvemos el mensaje (y SOLO este mensaje)
        return '<p class="message register">' . $new_message . '</p>';
    }

    // Si es la pantalla de registro
    $action = isset( $_GET['action'] ) ? $_GET['action'] : '';
    if ( $action === 'register' ) {
        $register_message = '<strong>Registro de Profesional REPAE</strong><br>Completa este formulario para solicitar tu incorporación al Directorio de Profesionales de la Red Paraguaya de Evaluación. Tu perfil será enviado para revisión.';
        return '<p class="message register">' . $register_message . '</p>';
    }
    
    // Si no, devolvemos el mensaje por defecto (ej. "Contraseña incorrecta")
    return $message;
}
// Enganchamos a 'login_message', que SÍ reemplaza el mensaje por defecto.
add_filter( 'login_message', 'repae_custom_registration_message' );

/**
 * 7. LOGO Y ENLACES PERSONALIZADOS EN PÁGINA DE LOGIN Y REGISTRO
 * -------------------------------------------------------------
 */
function repae_login_logo_url() {
    return home_url();
}
add_filter( 'login_headerurl', 'repae_login_logo_url' );

function repae_login_logo_url_title() {
    return get_bloginfo( 'name' );
}
add_filter( 'login_headertext', 'repae_login_logo_url_title' );

/**
 * 8. DISEÑO PREMIUM PARA PÁGINA DE LOGIN Y REGISTRO
 * -------------------------------------------------
 */
function repae_custom_login_styles() {
    $logo_url = '';
    $custom_logo_id = get_theme_mod( 'custom_logo' );
    if ( $custom_logo_id ) {
        $logo_url = wp_get_attachment_image_url( $custom_logo_id, 'full' );
    }
    
    // Fallback si no hay logo de WP
    if ( ! $logo_url ) {
        $thegem_options = get_option('thegem_theme_options');
        if ( is_array($thegem_options) && !empty($thegem_options['logo_light']) ) {
            $logo_url = $thegem_options['logo_light'];
        } elseif ( is_array($thegem_options) && !empty($thegem_options['logo_header']) ) {
            $logo_url = $thegem_options['logo_header'];
        }
    }
    
    // Fallback manual a la ruta común de TheGem logos
    if ( ! $logo_url ) {
        $logo_url = site_url( '/wp-content/uploads/thegem-logos/logo_ac7caed13efaeb4024bdf99cabb96c23_1x.png' );
    }
    ?>
    <style type="text/css">
        body.login {
            background-color: #f8fafc !important;
            font-family: 'Outfit', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif !important;
            display: flex;
            align-items: center;
            justify-content: center;
            min-height: 100vh;
        }
        #login {
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(15, 23, 42, 0.08) !important;
            padding: 40px 30px !important;
            width: 100%;
            max-width: 440px !important;
            box-sizing: border-box;
        }
        #login h1 a, .login h1 a {
            background-image: url('<?php echo esc_url( $logo_url ); ?>') !important;
            height: 90px !important;
            width: 100% !important;
            background-size: contain !important;
            background-repeat: no-repeat !important;
            background-position: center !important;
            padding-bottom: 10px !important;
            margin: 0 auto 24px auto !important;
        }
        .login form {
            background: none !important;
            border: none !important;
            box-shadow: none !important;
            padding: 0 !important;
            margin: 0 !important;
        }
        .login label {
            color: #475569 !important;
            font-weight: 600 !important;
            font-size: 0.9em !important;
            margin-bottom: 8px !important;
            display: block;
        }
        .login input[type="text"], .login input[type="password"], .login input[type="email"] {
            border: 1px solid #cbd5e1 !important;
            border-radius: 10px !important;
            padding: 10px 14px !important;
            font-size: 1em !important;
            color: #0f172a !important;
            background-color: #f8fafc !important;
            transition: all 0.25s ease !important;
            box-shadow: none !important;
            margin-bottom: 16px !important;
            width: 100% !important;
            box-sizing: border-box !important;
        }
        .login input[type="text"]:focus, .login input[type="password"]:focus, .login input[type="email"]:focus {
            border-color: #d9534f !important;
            box-shadow: 0 0 0 3px rgba(217, 83, 79, 0.15) !important;
            background-color: #ffffff !important;
            outline: none !important;
        }
        .login input[type="submit"] {
            background: #d9534f !important;
            border: none !important;
            border-radius: 10px !important;
            color: #ffffff !important;
            font-weight: 700 !important;
            padding: 12px 20px !important;
            font-size: 1em !important;
            width: 100% !important;
            height: auto !important;
            line-height: normal !important;
            margin-top: 10px !important;
            box-shadow: 0 4px 6px -1px rgba(217, 83, 79, 0.25) !important;
            transition: all 0.2s ease !important;
            text-shadow: none !important;
            cursor: pointer !important;
        }
        .login input[type="submit"]:hover {
            background: #c9302c !important;
            box-shadow: 0 10px 15px -3px rgba(217, 83, 79, 0.3) !important;
            transform: translateY(-1px) !important;
        }
        .login input[type="submit"]:active {
            transform: translateY(0) !important;
        }
        .login #nav, .login #backtoblog {
            margin: 20px 0 0 0 !important;
            padding: 0 !important;
            text-align: center;
            font-size: 0.85em;
        }
        .login #nav a, .login #backtoblog a {
            color: #64748b !important;
            font-weight: 500 !important;
            text-decoration: none !important;
            transition: color 0.2s ease !important;
        }
        .login #nav a:hover, .login #backtoblog a:hover {
            color: #d9534f !important;
            text-decoration: underline !important;
        }
        .login .message, .login #login_error {
            background-color: #f8fafc !important;
            border-left: 4px solid #d9534f !important;
            border-radius: 0 8px 8px 0;
            box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02) !important;
            padding: 14px 18px !important;
            color: #334155 !important;
            font-size: 0.88em !important;
            line-height: 1.5 !important;
            margin-bottom: 20px !important;
        }
        .login .message.register {
            background-color: rgba(217, 83, 79, 0.03) !important;
            border-left-color: #d9534f !important;
        }
        .login #login_error {
            border-left-color: #ef4444 !important;
            background-color: #fef2f2 !important;
            color: #991b1b !important;
        }
        .language-switcher {
            margin-top: 15px !important;
            text-align: center !important;
        }
        .language-switcher select {
            border-radius: 6px !important;
            border: 1px solid #cbd5e1 !important;
            padding: 4px 8px !important;
            font-size: 0.8em !important;
            color: #64748b !important;
        }
    </style>
    <?php
}
add_action( 'login_enqueue_scripts', 'repae_custom_login_styles' );