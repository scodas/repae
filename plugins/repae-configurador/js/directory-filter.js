// Usamos jQuery (que viene con WordPress) para simplificar
jQuery(document).ready(function ($) {

    var currentRequest = null;
    var lastKeyword = $('#repae_keyword').val();

    // Función para manejar el "submit" o cambio en los filtros
    function fetchResults() {

        // Cancelar petición AJAX previa si está activa
        if (currentRequest && currentRequest.readyState !== 4) {
            currentRequest.abort();
        }

        // Mostrar un indicador de "cargando"
        $('#repae-results-container').fadeTo(300, 0.5);

        // Recolectar los valores de los filtros
        var keyword = $('#repae_keyword').val();
        var area = $('#repae_area').val();
        var idioma = $('#repae_idioma').val();
        var experiencia = $('#repae_experiencia').val();
        var experiencia_eval = $('#repae_experiencia_eval').val();

        // Preparar la solicitud AJAX
        currentRequest = $.ajax({
            url: repae_ajax_object.ajax_url,
            type: 'POST',
            data: {
                action: 'repae_filter_professionals',
                keyword: keyword,
                area: area,
                idioma: idioma,
                experiencia: experiencia,
                experiencia_eval: experiencia_eval,
                nonce: repae_ajax_object.nonce
            },
            success: function (response) {
                // Éxito: Reemplazar el contenido de los resultados
                $('#repae-results-container').html(response);
                $('#repae-results-container').fadeTo(300, 1.0);
            },
            error: function (xhr, textStatus, errorThrown) {
                // Si la petición fue cancelada intencionalmente, no hacemos nada
                if (textStatus === 'abort') {
                    return;
                }
                // Error: Mostrar un mensaje
                $('#repae-results-container').html('<p>Error al cargar los resultados. Por favor, intente de nuevo.</p>');
                $('#repae-results-container').fadeTo(300, 1.0);
            }
        });
    }

    // --- Disparadores (Triggers) ---

    // Disparador 1: Al escribir en el campo de búsqueda
    var typingTimer;
    var doneTypingInterval = 500; // 500ms (medio segundo)

    $('#repae_keyword').on('keyup', function () {
        var val = $(this).val();
        // Si el valor no ha cambiado realmente (ej. presionó flechas, Shift, etc.), no hacer nada
        if (val === lastKeyword) {
            return;
        }
        lastKeyword = val;
        clearTimeout(typingTimer);
        typingTimer = setTimeout(fetchResults, doneTypingInterval);
    });

    // Disparador 2: Al cambiar un <select> (Área, Idioma, Experiencia General o en Evaluación)
    $('#repae_area, #repae_idioma, #repae_experiencia, #repae_experiencia_eval').on('change', function () {
        fetchResults();
    });

    // Disparador 3: Prevenir que el 'Enter' en el formulario recargue la página
    $('#repae-filter-form').on('submit', function (e) {
        e.preventDefault(); // Detener el envío normal
        fetchResults(); // Ejecutar nuestro filtro
    });

    // Disparador 4: Botón de Limpiar Filtros
    $('#repae-filter-reset').on('click', function(e) {
        e.preventDefault(); // Detener el reset normal del formulario

        // Limpiar los campos manualmente
        $('#repae_keyword').val('');
        $('#repae_area').val('');
        $('#repae_idioma').val('');
        $('#repae_experiencia').val('');
        $('#repae_experiencia_eval').val('');

        lastKeyword = ''; // Resetear el control de la última búsqueda

        // Ejecutar el filtro con los campos vacíos
        fetchResults();
    });

    // --- Lógica del Modal Premium ---
    var $modal = $('#repae-profile-modal');
    if ($modal.length) {
        $modal.appendTo('body');
    }
    var $modalContent = $modal.find('.repae-modal-content');
    var loadingHtml = '<div class="repae-modal-loader"><div class="repae-spinner"></div><p>Cargando perfil...</p></div>';

    function openProfileModal(postId) {
        $modalContent.html(loadingHtml);
        $modal.fadeIn(300);
        $('body').addClass('repae-modal-open');

        $.ajax({
            url: repae_ajax_object.ajax_url,
            type: 'POST',
            data: {
                action: 'repae_get_professional_profile',
                post_id: postId
            },
            success: function(response) {
                if (response.success) {
                    $modalContent.html(response.data);
                } else {
                    $modalContent.html('<p class="repae-modal-error">Error al cargar el perfil: ' + (response.data || 'desconocido') + '</p>');
                }
            },
            error: function() {
                $modalContent.html('<p class="repae-modal-error">Error al conectar con el servidor. Intente de nuevo.</p>');
            }
        });
    }

    function closeModal() {
        $modal.fadeOut(300, function() {
            $modalContent.html(loadingHtml);
        });
        $('body').removeClass('repae-modal-open');
    }

    // Interceptar clic en enlaces de abrir modal
    $(document).on('click', '.repae-open-modal', function(e) {
        // Si el usuario presiona Ctrl / Cmd o clic medio, abrir en pestaña nueva normalmente
        if (e.ctrlKey || e.metaKey || e.which === 2) {
            return;
        }
        e.preventDefault();
        var postId = $(this).data('id');
        if (postId) {
            openProfileModal(postId);
        }
    });

    // Cerrar al hacer clic en botón cerrar u overlay (fondo)
    $modal.on('click', '.repae-modal-close, .repae-modal-overlay', function(e) {
        e.preventDefault();
        closeModal();
    });

    // Cerrar al presionar la tecla Escape
    $(document).on('keydown', function(e) {
        if (e.key === 'Escape' && $modal.is(':visible')) {
            closeModal();
        }
    });

    // --- Sidebar Sticky con JavaScript ---
    (function initStickySidebar() {
        var $filters = $('#repae-filters');
        var $container = $('#repae-directory-container');
        if (!$filters.length || !$container.length) return;

        // Crear un placeholder que mantenga el espacio del sidebar en el grid
        var $placeholder = $('<div id="repae-filters-placeholder"></div>');
        $placeholder.hide();
        $filters.before($placeholder);

        // Solo activar en desktop (>= 992px)
        function isDesktop() {
            return window.innerWidth >= 992;
        }

        var stickyOffset = 120; // px debajo del header fijo del tema
        var ticking = false;
        var originalTop = null;
        var filterWidth = null;
        var filterHeight = null;
        var isFixed = false;

        function recalc() {
            // Liberar el sidebar para medir su posición natural
            if (isFixed) {
                $filters.css({ position: '', top: '', width: '', left: '' });
                $placeholder.hide();
                isFixed = false;
            }
            if (isDesktop()) {
                var rect = $filters[0].getBoundingClientRect();
                originalTop = rect.top + window.pageYOffset;
                filterWidth = $filters.outerWidth();
                filterHeight = $filters.outerHeight();
                // Configurar el placeholder con las mismas dimensiones
                $placeholder.css({
                    width: filterWidth + 'px',
                    height: filterHeight + 'px'
                });
            }
        }

        function onScroll() {
            if (!isDesktop() || originalTop === null) {
                // En mobile, quitar estilos fijos y ocultar placeholder
                if (isFixed) {
                    $filters.css({ position: '', top: '', width: '', left: '' });
                    $placeholder.hide();
                    isFixed = false;
                }
                return;
            }

            var scrollY = window.pageYOffset || document.documentElement.scrollTop;

            if (scrollY + stickyOffset >= originalTop) {
                if (!isFixed) {
                    // Capturar la posición left antes de fijar
                    var rect = $filters[0].getBoundingClientRect();
                    $filters.data('fixedLeft', rect.left);
                }
                // Mostrar el placeholder para mantener el espacio en el grid
                $placeholder.show();
                // Fijar al viewport
                $filters.css({
                    position: 'fixed',
                    top: stickyOffset + 'px',
                    width: filterWidth + 'px',
                    left: $filters.data('fixedLeft') + 'px',
                    zIndex: 100
                });
                isFixed = true;
            } else {
                // Estado natural: ocultar placeholder y liberar sidebar
                if (isFixed) {
                    $filters.css({ position: '', top: '', width: '', left: '', zIndex: '' });
                    $placeholder.hide();
                    isFixed = false;
                }
            }
        }

        function requestTick() {
            if (!ticking) {
                window.requestAnimationFrame(function() {
                    onScroll();
                    ticking = false;
                });
                ticking = true;
            }
        }

        // Inicializar
        recalc();

        $(window).on('scroll', requestTick);
        $(window).on('resize', function() {
            recalc();
            onScroll();
        });

        // Recalcular después de que la página cargue completamente (imágenes, etc.)
        $(window).on('load', function() {
            recalc();
            onScroll();
        });
    })();


});
