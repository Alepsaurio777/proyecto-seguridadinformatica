# Pruebas Funcionales y Lista de Entrega — Portal Escolar ITVO

Este documento registra las pruebas funcionales obligatorias (Secciones 04 y 08 de la guía de Unidad 3 · Fase 1) y los pasos de verificación en producción sobre HTTPS.

## 1. Matriz de pruebas funcionales

| Caso de prueba | Módulo | Entrada / Acción | Resultado esperado |
| --- | --- | --- | --- |
| Inicio de sesión válido (`admin`) | `login.php` | `admin@itvo-demo.edu.mx` / `AdminItvo2026!` | Inicia sesión, regenera ID de sesión, muestra botón **Nuevo alumno**, **Editar** y **Eliminar**. |
| Inicio de sesión válido (`docente`) | `login.php` | `docente@itvo-demo.edu.mx` / `DocenteItvo2026!` | Inicia sesión con vista de consulta; no muestra botones de alta/edición/eliminación. |
| Control de acceso en servidor (RBAC) | `alumno_form.php`, `alumno_eliminar.php` | Acceder directo por URL como `docente` | Respuesta HTTP `403 Forbidden` (acceso denegado en servidor). |
| Alta y edición con campos vacíos | `alumno_form.php` | Enviar formulario vacío o `semestre=99` | Validación en servidor rechaza el registro y muestra mensajes de error. |
| Eliminación con confirmación | `index.php`, `alumno_eliminar.php` | Clic en **Eliminar** y confirmar en modal | Solicita confirmación modal, valida token CSRF y elimina el registro. |
| Búsqueda válida y sin resultados | `index.php` | Buscar `Camila`, filtrar grupo `7A`, luego buscar `ZZZ999` | Muestra `Resultados para: ...` escapado y mensaje vacío cuando no hay coincidencias. |
| XSS reflejado / almacenado / DOM | `index.php`, `avisos.php`, `alumno_form.php` | Ingresar `<script>alert(1)</script>` | Se renderiza como texto literal seguro (sin ejecutar JavaScript). |
| SQLi clásica y ciega | `index.php`, `alumno.php`, `verificar.php` | Ingresar `' OR 1=1 --` en buscador o verificador | Sin errores SQL ni fuga de datos; `verificar.php` devuelve únicamente `REGISTRADO` o `DISPONIBLE`. |
| Subida de archivo válido y rechazado | `documentos.php` | Subir PDF/JPG/PNG/TXT ≤ 2 MB vs `.php` renombrado o archivo > 2 MB | Acepta solo archivos reales permitidos; rechaza ejecutables/extensiones falsas y archivos > 2 MB. |
| Visualización y descarga segura | `documentos.php`, `descargar.php` | Clic en **Ver** y en **Descargar** | **Ver** abre en nueva pestaña (`inline` + CSP sandbox); **Descargar** fuerza descarga (`attachment`). |
| Reporte CSV filtrado (RFD) | `reporte_csv.php` | Aplicar filtros y clic en **Exportar CSV filtrado** | Descarga archivo `reporte_alumnos_YYYYMMDD_HHMMSS.csv` con neutralización de fórmulas CSV. |
| Plantillas locales (LFI) | `visor.php` | Probar `?doc=ficha` vs `?doc=../../config/env.php` | Muestra plantillas autorizadas y devuelve `400` para identificadores fuera de lista blanca. |
| Recursos externos (RFI) | `recursos.php` | Probar `?ref=owasp_xss` vs `?ref=http://evil.test` | Muestra catálogo autorizado como enlaces/datos y devuelve `400` para referencias no permitidas. |

## 2. Plantilla de entrega al docente (enviar por separado)

- **URL HTTPS del sistema:** `https://<tu-subdominio-gratuito>/login.php`
- **Cuenta Administrador (ficticia):** `admin@itvo-demo.edu.mx` / `AdminItvo2026!`
- **Cuenta Docente (ficticia):** `docente@itvo-demo.edu.mx` / `DocenteItvo2026!`
- **Verificación en otro dispositivo:** Comprobar desde celular o modo incógnito que `/config/env.php` y `/storage/uploads/` devuelvan `403 Forbidden`.
