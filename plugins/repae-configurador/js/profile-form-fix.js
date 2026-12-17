/*
 * REPAE - Arreglo de Etiqueta del Formulario de Perfil
 * Cambia la etiqueta "Title" a "Nombre Completo".
 */
jQuery(document).ready(function ($) {
    // Busca la etiqueta <label> que está asociada al campo de título
    // El input tiene id="acf-_post_title", la label tiene for="acf-_post_title"
    var $titleLabel = $('label[for="acf-_post_title"]');

    // Si la encuentra...
    if ($titleLabel.length > 0) {
        // Cambia su texto
        $titleLabel.text('Nombre Completo');
    }
});