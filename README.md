# Menu Simplifier

Plugin para GLPI 12.0.2+ que permite simplificar el menú de navegación seleccionando, **por cada grupo de GLPI**, qué secciones y botones están visibles.

## Características

- **Desactivación global (Todos los grupos)**: permite ocultar de una sola vez secciones o botones que no se utilizan en ningún grupo.
- **Configuración por grupo**: selecciona cualquier grupo de GLPI y activa o desactiva secciones enteras o botones individuales (incluidos los paneles/dashboards y entradas añadidas por otros plugins).
- **Ocultación automática de secciones vacías**: si todos los botones de una sección quedan ocultos, el botón de la sección desaparece completamente del menú.
- **Unión de permisos entre grupos**: si un usuario pertenece a varios grupos con simplificación activa, verá la unión de los botones permitidos por sus grupos. Si no pertenece a ningún grupo configurado, verá el menú habitual de GLPI.
- **Protección para administradores**: los usuarios con permiso de actualización en `Configuración` siempre mantienen acceso a **Configuración → Plugins**.
- **Copiar configuración entre grupos**: duplica rápidamente la configuración de un grupo ya definido a otro.

## Instalación

1. Copia el directorio `menusimplifier` en el directorio `plugins/` de tu instalación de GLPI.
2. En GLPI, ve a **Configuración → Plugins**, instala y activa **Menu Simplifier**.
3. Si GLPI no detecta la ruta de configuración inmediatamente, limpia la caché:
   ```bash
   sudo -u www-data php bin/console cache:clear
   ```
4. Haz clic en el icono de configuración del plugin para elegir los grupos y botones visibles.
