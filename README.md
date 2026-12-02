# Portal Escolar · ITVO (Proyecto Final Unidad 3 — Fase 1)

Aplicacion web academica en version endurecida desarrollada para la materia **Seguridad de Aplicaciones Web** (Ingenieria Informatica, Tecnologico Nacional de Mexico · ITVO).

## Versiones utilizadas
- **PHP:** 8.1+ (PDO habilitado, extension `fileinfo` habilitada)
- **Base de datos:** MySQL 8.0+ o MariaDB 10.4+
- **Frontend:** HTML5, CSS3, JavaScript (DOM seguro) y Bootstrap 5.3.3
- **Desarrollo local:** XAMPP
- **Despliegue en vivo (HTTPS):** `https://experimentositvo.infinityfree.io/login.php` (InfinityFree · PHP 8.4 + MariaDB)

## Instalacion local reproducible (XAMPP)
1. Copia la carpeta `portal-escolar-itvo` dentro de `C:\xampp\htdocs\`.
2. Inicia **Apache** y **MySQL** en el panel de XAMPP.
3. Abre `http://localhost/phpmyadmin`, crea la base de datos `portal_escolar_itvo` (`utf8mb4_unicode_ci`) e importa el archivo `database/install.sql`.
4. Verifica que `config/env.php` tenga los datos locales (`db_host: 127.0.0.1`, `db_name: portal_escolar_itvo`, `db_user: root`, `db_pass: ''`).
5. Accede a `http://localhost/portal-escolar-itvo/login.php`.

## Despliegue en hosting gratuito (InfinityFree)
1. Crea tu cuenta, subdominio gratuito y activa el certificado SSL (HTTPS).
2. Crea una base de datos MySQL desde el panel e importa `database/install.sql` mediante phpMyAdmin.
3. Sube todo el contenido de `portal-escolar-itvo/` dentro de `htdocs/` via FTP (FileZilla) o File Manager.
4. Edita `config/env.php` directamente en el servidor con el host, nombre de BD, usuario y contrasena de produccion, y cambia `'app_env' => 'production'`.
5. Verifica desde un telefono o ventana de incognito sobre `https://...` que todos los modulos funcionen y que `/config/env.php` y `/storage/` devuelvan error 403.

## Cuentas ficticias de prueba (entregar al docente por separado)
- **Administrador (`admin`):** `admin@itvo-demo.edu.mx` / `AdminItvo2026!`
- **Docente (`docente`):** `docente@itvo-demo.edu.mx` / `DocenteItvo2026!`

## Modelo relacional y Diagrama Entidad-Relación (6 tablas)
Fuente editable en Mermaid disponible en [`docs/diagrama_er.mmd`](docs/diagrama_er.mmd) (y vista PNG en [`docs/diagrama_er.png`](docs/diagrama_er.png)).

```mermaid
erDiagram
    usuarios {
        INT id PK "AUTO_INCREMENT"
        VARCHAR nombre "VARCHAR(100) NOT NULL"
        VARCHAR email UK "VARCHAR(120) UNIQUE NOT NULL"
        VARCHAR password_hash "VARCHAR(255) bcrypt"
        ENUM rol "admin | docente"
        TIMESTAMP creado_en "DEFAULT CURRENT_TIMESTAMP"
    }

    materias {
        INT id PK "AUTO_INCREMENT"
        VARCHAR clave UK "VARCHAR(20) UNIQUE NOT NULL"
        VARCHAR nombre "VARCHAR(120) NOT NULL"
        TINYINT creditos "UNSIGNED DEFAULT 5"
        TINYINT semestre "UNSIGNED DEFAULT 7"
    }

    alumnos {
        INT id PK "AUTO_INCREMENT"
        VARCHAR matricula UK "VARCHAR(20) UNIQUE NOT NULL"
        VARCHAR nombre "VARCHAR(80) NOT NULL"
        VARCHAR apellidos "VARCHAR(100) NOT NULL"
        VARCHAR email UK "VARCHAR(120) UNIQUE NOT NULL"
        VARCHAR grupo "VARCHAR(10) INDEX NOT NULL"
        TINYINT semestre "UNSIGNED NOT NULL"
        VARCHAR carrera "VARCHAR(100) DEFAULT Ingenieria Informatica"
        ENUM estado "activo | baja_temporal | egresado"
        DECIMAL promedio "DECIMAL(4,2) DEFAULT 8.00"
        INT creado_por FK "REFERENCES usuarios(id)"
        TIMESTAMP creado_en "DEFAULT CURRENT_TIMESTAMP"
    }

    inscripciones {
        INT id PK "AUTO_INCREMENT"
        INT alumno_id FK "REFERENCES alumnos(id) CASCADE"
        INT materia_id FK "REFERENCES materias(id) RESTRICT"
        VARCHAR periodo "VARCHAR(20) DEFAULT 2026-2"
        DECIMAL calificacion "DECIMAL(4,2) NULL"
    }

    avisos {
        INT id PK "AUTO_INCREMENT"
        INT alumno_id FK "NULL, REFERENCES alumnos(id) CASCADE"
        INT usuario_id FK "REFERENCES usuarios(id) CASCADE"
        VARCHAR titulo "VARCHAR(140) NOT NULL"
        TEXT contenido "NOT NULL"
        TIMESTAMP creado_en "DEFAULT CURRENT_TIMESTAMP"
    }

    documentos {
        INT id PK "AUTO_INCREMENT"
        INT alumno_id FK "NULL, REFERENCES alumnos(id) SET NULL"
        INT usuario_id FK "REFERENCES usuarios(id) CASCADE"
        VARCHAR titulo "VARCHAR(140) NOT NULL"
        VARCHAR nombre_original "VARCHAR(255) NOT NULL"
        VARCHAR nombre_fisico UK "VARCHAR(255) UNIQUE NOT NULL"
        VARCHAR mime_type "VARCHAR(100) NOT NULL"
        INT tamano_bytes "UNSIGNED NOT NULL"
        TIMESTAMP creado_en "DEFAULT CURRENT_TIMESTAMP"
    }

    usuarios ||--o{ alumnos : "crea"
    usuarios ||--o{ avisos : "publica"
    usuarios ||--o{ documentos : "sube"
    alumnos ||--o{ inscripciones : "tiene"
    materias ||--o{ inscripciones : "incluye"
    alumnos |o--o{ avisos : "recibe"
    alumnos |o--o{ documentos : "asocia"
```

- `usuarios` (1:N con `alumnos`, `avisos`, `documentos`)
- `materias` (1:N con `inscripciones`)
- `alumnos` (entidad principal, 20 registros ficticios; 1:N con `inscripciones`, `avisos`, `documentos`)
- `inscripciones` (12 registros relacionando `alumnos` y `materias` con calificacion)
- `avisos` (10 comentarios/observaciones almacenadas)
- `documentos` (5 archivos ficticios en `storage/uploads/`)


### Justificacion del modelo relacional y politicas de integridad
- **`usuarios` -> `alumnos` (`ON DELETE RESTRICT`):** Impide borrar un usuario administrativo mientras existan expedientes creados por el, preservando trazabilidad.
- **`alumnos` -> `inscripciones` (`ON DELETE CASCADE`) y `materias` -> `inscripciones` (`ON DELETE RESTRICT`):** Resuelve la relacion N:M con clave unica `(alumno_id, materia_id, periodo)`; al eliminar un alumno se limpian sus inscripciones, pero no se permite borrar una materia con alumnos inscritos.
- **`alumnos` -> `avisos` (`ON DELETE CASCADE`, `alumno_id NULL`):** Permite tanto avisos generales (`alumno_id = NULL`) como observaciones vinculadas a un alumno especifico.
- **`alumnos` -> `documentos` (`ON DELETE SET NULL`, `alumno_id NULL`):** Conserva el registro documental aun si se da de baja el alumno asociado; los archivos fisicos se almacenan con extension neutra `.dat` en `storage/uploads/` para compatibilidad con hostings gratuitos como InfinityFree y prevencion de ejecucion directa.

## Pruebas funcionales y entrega
Consulta la matriz completa de pruebas funcionales y la plantilla de entrega al docente en [`docs/pruebas_funcionales.md`](docs/pruebas_funcionales.md).

## Mapa de modulos y controles de seguridad
| Tema | Archivo principal | Control aplicado en produccion |
| --- | --- | --- |
| Acceso y RBAC | `login.php`, `config/security.php` | `password_hash`/`password_verify`, sesiones `HttpOnly`/`SameSite`, CSRF y RBAC en servidor |
| CRUD principal | `index.php`, `alumno_form.php`, `alumno_eliminar.php` | Validacion en servidor, confirmacion modal, CSRF y rol `admin` |
| XSS reflejado | `index.php` | Escape contextual con `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')` + CSP |
| XSS almacenado | `avisos.php`, `alumno.php` | Almacenamiento en MySQL y codificacion en cada salida HTML |
| XSS basado en DOM | `assets/js/dom_preview.js` | Actualizacion en tiempo real exclusivamente con `textContent` |
| SQLi clasica | `index.php`, `alumno.php` | Consultas preparadas PDO (`ATTR_EMULATE_PREPARES => false`) + allowlist en `ORDER BY` |
| SQLi ciega | `verificar.php` | Consulta preparada booleana (`SELECT 1 ...`) sin exponer datos del registro |
| RFD (Reportes) | `reporte_csv.php` | `Content-Disposition: attachment`, nombre fijo por servidor, `nosniff` y neutralizacion CSV |
| Inyeccion de archivos | `documentos.php`, `descargar.php` | Validacion MIME real (`finfo`), extension, 2 MB max., renombrado aleatorio y descarga autenticada |
| LFI | `visor.php` | Lista blanca cerrada de plantillas locales por identificador |
| RFI | `recursos.php` | Catalogo fijo de URLs HTTPS autorizadas tratadas solo como datos |
