# Revisión del plugin del Directorio (repae-configurador 1.0.1)

Revisión del 17/12/2026, sobre el código rescatado de producción. Datos del sitio a esa fecha: 13 usuarios con rol Profesional Aprobado, 8 fichas publicadas y 6 en borrador, registro abierto (`users_can_register = 1`).

## Qué hace

- Registra el tipo de contenido `profesional` (fichas del directorio) y cuatro taxonomías: áreas de especialidad, idiomas de trabajo, nivel de experiencia general y en evaluación.
- Usa Advanced Custom Fields (grupo de campos importado desde `acf-json/`) para foto, reseña, formación, LinkedIn, sitio web, correo y teléfono de contacto.
- Registro de usuarios con WordPress: quien se registra queda como Profesional Pendiente y se avisa al correo del administrador. Al pasar el rol a Profesional Aprobado se crea su ficha en borrador y se le avisa por correo.
- Códigos cortos: `[repae_directorio_inicio]`, `[repae_directorio]` (buscador con filtros por AJAX y ficha en ventana emergente) y `[repae_mi_perfil]` (edición de la ficha con un formulario de ACF).

## Problemas encontrados

| # | Gravedad | Problema | Qué hacer en el plugin de socios |
|---|---|---|---|
| 1 | Alta | El rol Profesional Aprobado copia los permisos del rol Autor: puede subir archivos y publicar entradas del blog de la REPAE | Rol propio con solo `read`; la ficha se edita por el formulario, no por el escritorio de WordPress |
| 2 | Alta | Si falta el archivo de la librería TGM, `tgm-setup.php` llama a `wp_die()` y deja todo el sitio caído | Quitar TGM; verificar ACF con un aviso en el escritorio |
| 3 | Media | La ficha se publica sola cuando el socio la guarda, aunque el manual dice que la revisa el administrador | La visibilidad depende del estado del socio (activo o por renovar) y de una primera revisión de Secretaría |
| 4 | Media | La aprobación es un cambio manual de rol y no tiene relación con la cuota | Estado calculado desde el padrón: admisión votada por la Comisión y pago confirmado |
| 5 | Media | El registro está abierto a cualquiera y crea usuarios sin relación con una solicitud de membresía | El alta de usuario la hace el sistema al admitir a un socio; el registro abierto se cierra |
| 6 | Baja | El formulario de perfil usa el ID fijo del grupo de campos (2473) | Referenciar el grupo por su clave |
| 7 | Baja | La activación reimporta el JSON de ACF cada vez | Importar solo si el grupo no existe |
| 8 | Baja | Nombres genéricos (`REPAE_PLUGIN_DIR`, funciones `repae_*`) y encabezado con datos de plantilla ("Tu Nombre") | Prefijo propio del plugin de socios y encabezado completo |
| 9 | Baja | El buscador trae todas las fichas sin paginar (`posts_per_page = -1`) | Aceptable con menos de 100 fichas; paginar si crece |

Lo que está bien: las salidas se escapan (`esc_html`, `esc_url`, `wp_kses_post`), las consultas AJAX limpian los datos de entrada y el endpoint de ficha solo muestra fichas publicadas o editables por el usuario.

## Qué se reutiliza

- El tipo de contenido, las taxonomías, los campos de ACF y las fichas existentes, sin migrar datos.
- El buscador, la ventana de ficha, la plantilla individual y los estilos.
- El formulario `[repae_mi_perfil]`, con la regla de publicación nueva.

## Cómo se integra

El plugin de socios absorbe este código como módulo "Directorio", en el mismo repositorio. Los tres códigos cortos y las direcciones (`/directorio-inicio/`, `/directorio/`, `/mi-perfil/`, `/profesionales/`) se mantienen para no romper páginas ni enlaces. El cambio se hace en la fase 2, cuando exista el padrón con estados; hasta entonces el plugin actual sigue en producción sin cambios, salvo que se decida corregir antes los problemas 1 y 2.
