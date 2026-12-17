# REPAE: sitio web y sistema de socios

Código propio del sitio de la Red Paraguaya de Evaluación (repae.org.py, WordPress).

## Contenido

- `plugins/repae-configurador/`: plugin del Directorio de Profesionales, tal como está en producción al 17/12/2026 (versión 1.0.1). Crea el tipo de contenido "profesional", los roles Profesional Pendiente y Aprobado, el registro de usuarios y los códigos cortos `[repae_directorio_inicio]`, `[repae_directorio]` y `[repae_mi_perfil]`.

- `plugins/repae-socios/`: sistema de gestión de socios, fase 1 (desde el 17/12/2026). Formulario de inscripción `[repae_inscripcion]` con confirmación del correo, registro en el panel de la decisión de la Comisión Directiva, correos automáticos, cuentas de usuario, `[repae_mi_cuenta]`, bitácora, exportación CSV, ajustes (cuotas, datos bancarios, correos de los roles) y comandos WP-CLI (`wp repae-socios importar|crear-paginas|estado|tarea-diaria`). Convive con el plugin del directorio hasta la fase 2.
- `entornos/prueba/`: mu-plugin que protege la copia de prueba (sin correos, sin indexación, solo con sesión).
- `scripts/`: despliegue (`desplegar.sh prueba|produccion`), comparación de páginas y prueba de punta a punta del sistema de socios (`ssh repae bash -s < scripts/probar-socios.sh`, solo en la copia de prueba).

El padrón real no se guarda en el repositorio: el CSV de importación queda en el servidor (`~/respaldos`) y en la PC.

Sobre esta base se desarrolla el sistema de gestión de socios: inscripción, aprobación por la Comisión Directiva, pagos de cuotas, estado automático en el directorio y comunicaciones a socios.

## Servidor

- Hosting: InMotion Hosting, acceso SSH con el host `repae` de `~/.ssh/config` (puerto 2222).
- WordPress en `~/public_html`, PHP 8.3, WordPress 7.2.
- Correo saliente: plugin WP Mail SMTP con Brevo.

## Historial

Este repositorio alojaba un prototipo en Meteor de 2023 (registro de evaluaciones), sin uso. Se eliminó el 17/12/2026; queda en el historial de git.
