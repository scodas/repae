<?php
/**
 * Limpieza del contenido de demostración del tema (TheGem) que quedó publicado desde 2020.
 * No borra nada: pasa a borrador las páginas y entradas de demostración, saca las páginas reales
 * de los contenedores de demostración (/pages/, /contact-us/, /blog/) y corrige la página de contacto.
 * WordPress redirige las direcciones viejas (por ejemplo /pages/actividades/) a las nuevas.
 *
 * Uso: ssh repae 'cd ~/public_html && wp eval-file - [aplicar]' < scripts/limpieza-contenido.php
 * Sin "aplicar" solo lista lo que haría.
 */

$aplicar = in_array( 'aplicar', $args ?? array(), true );
$hacer   = function ( $texto, $fn ) use ( $aplicar ) {
	WP_CLI::log( ( $aplicar ? '' : '[simulación] ' ) . $texto );
	if ( $aplicar ) {
		$fn();
	}
};

// 1. Páginas reales que viven dentro de contenedores de demostración: pasan al primer nivel.
foreach ( array( 131, 104, 976, 958 ) as $id ) {
	$p = get_post( $id );
	if ( $p && $p->post_parent ) {
		$hacer( "Mover al primer nivel: $id \"{$p->post_title}\" (" . get_permalink( $p ) . ')', fn() => wp_update_post( array( 'ID' => $id, 'post_parent' => 0 ) ) );
	}
}

// 2. Páginas de demostración publicadas en 2020 (y sus contenedores).
$conservar = array( 1024, 110, 104, 2165, 2481, 2489, 2501, 2417, 2354, 1121, 976, 958, 131, 2587, 2588, 2589 );
$borrador  = array();
foreach ( get_posts( array( 'post_type' => 'page', 'post_status' => 'publish', 'numberposts' => -1 ) ) as $p ) {
	if ( ! in_array( $p->ID, $conservar, true ) && $p->post_date < '2021-01-01' ) {
		$borrador[ $p->ID ] = $p;
	}
}
// Copia vieja de la portada.
if ( 'publish' === get_post_status( 1147 ) ) {
	$borrador[1147] = get_post( 1147 );
}
// Entradas de demostración del tema (enero de 2017) y entradas de 2020 con texto de relleno en inglés.
foreach ( array( 17, 20, 23, 25, 27, 31, 961, 964, 966 ) as $id ) {
	$p = get_post( $id );
	if ( $p && 'publish' === $p->post_status && ( $id < 900 || false !== strpos( $p->post_content, 'Advocates of BSM' ) ) ) {
		$borrador[ $id ] = $p;
	}
}
foreach ( $borrador as $p ) {
	$hacer( "Borrador: {$p->ID} {$p->post_type} \"{$p->post_title}\"", fn() => wp_update_post( array( 'ID' => $p->ID, 'post_status' => 'draft' ) ) );
}

// 3. Contacto: correo institucional, horario con error de tipeo y formulario de un plugin que ya no está.
$c = get_post( 104 );
if ( $c ) {
	$nuevo = str_replace(
		array( 'redparaguayadeevaluacion@gmail.com', '05:000 pm' ),
		array( '<a href="mailto:comision.directiva@repae.org.py">comision.directiva@repae.org.py</a>', '05:00 pm' ),
		$c->post_content
	);
	$nuevo = preg_replace( '/\[contact-form-7[^\]]*\]/u', '<p style="text-align: center;">Escribinos a <a href="mailto:comision.directiva@repae.org.py">comision.directiva@repae.org.py</a>. Para asociarte, completá la <a href="/asociarte/">solicitud de membresía</a>.</p>', $nuevo );
	if ( $nuevo !== $c->post_content ) {
		$hacer( 'Contacto: correo institucional, horario y formulario', fn() => wp_update_post( array( 'ID' => 104, 'post_content' => $nuevo ) ) );
	}
}

WP_CLI::log( count( $borrador ) . ' elementos a borrador.' );
