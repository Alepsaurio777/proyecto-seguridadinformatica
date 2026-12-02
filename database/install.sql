-- Script de instalacion reproducible: Portal Escolar ITVO (Unidad 3 - Fase 1)
-- Compatible con MySQL 8.0+ y MariaDB 10.4+
-- Todos los datos son 100% ficticios para fines academicos.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS documentos;
DROP TABLE IF EXISTS avisos;
DROP TABLE IF EXISTS inscripciones;
DROP TABLE IF EXISTS alumnos;
DROP TABLE IF EXISTS materias;
DROP TABLE IF EXISTS usuarios;

SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE usuarios (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    rol ENUM('admin', 'docente') NOT NULL DEFAULT 'docente',
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE materias (
    id INT AUTO_INCREMENT PRIMARY KEY,
    clave VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(120) NOT NULL,
    creditos TINYINT UNSIGNED NOT NULL DEFAULT 5,
    semestre TINYINT UNSIGNED NOT NULL DEFAULT 7
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE alumnos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    matricula VARCHAR(20) NOT NULL UNIQUE,
    nombre VARCHAR(80) NOT NULL,
    apellidos VARCHAR(100) NOT NULL,
    email VARCHAR(120) NOT NULL UNIQUE,
    grupo VARCHAR(10) NOT NULL,
    semestre TINYINT UNSIGNED NOT NULL,
    carrera VARCHAR(100) NOT NULL DEFAULT 'Ingeniería Informática',
    estado ENUM('activo', 'baja_temporal', 'egresado') NOT NULL DEFAULT 'activo',
    promedio DECIMAL(4,2) NOT NULL DEFAULT 8.00,
    creado_por INT NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_alumnos_grupo (grupo),
    INDEX idx_alumnos_estado (estado),
    CONSTRAINT fk_alumnos_usuario FOREIGN KEY (creado_por) REFERENCES usuarios(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inscripciones (
    id INT AUTO_INCREMENT PRIMARY KEY,
    alumno_id INT NOT NULL,
    materia_id INT NOT NULL,
    periodo VARCHAR(20) NOT NULL DEFAULT '2026-2',
    calificacion DECIMAL(4,2) DEFAULT NULL,
    UNIQUE KEY uk_inscripcion (alumno_id, materia_id, periodo),
    CONSTRAINT fk_insc_alumno FOREIGN KEY (alumno_id) REFERENCES alumnos(id) ON DELETE CASCADE,
    CONSTRAINT fk_insc_materia FOREIGN KEY (materia_id) REFERENCES materias(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE avisos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    alumno_id INT NULL,
    usuario_id INT NOT NULL,
    titulo VARCHAR(140) NOT NULL,
    contenido TEXT NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_avisos_alumno FOREIGN KEY (alumno_id) REFERENCES alumnos(id) ON DELETE CASCADE,
    CONSTRAINT fk_avisos_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE documentos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    alumno_id INT NULL,
    usuario_id INT NOT NULL,
    titulo VARCHAR(140) NOT NULL,
    nombre_original VARCHAR(255) NOT NULL,
    nombre_fisico VARCHAR(255) NOT NULL UNIQUE,
    mime_type VARCHAR(100) NOT NULL,
    tamano_bytes INT UNSIGNED NOT NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_docs_alumno FOREIGN KEY (alumno_id) REFERENCES alumnos(id) ON DELETE SET NULL,
    CONSTRAINT fk_docs_usuario FOREIGN KEY (usuario_id) REFERENCES usuarios(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 1) Dos cuentas ficticias de roles distintos (admin y docente)
-- Credenciales de prueba (entregar aparte al docente):
--   admin@itvo-demo.edu.mx   / AdminItvo2026!
--   docente@itvo-demo.edu.mx / DocenteItvo2026!
INSERT INTO usuarios (nombre, email, password_hash, rol) VALUES
('Coordinación Escolar', 'admin@itvo-demo.edu.mx', '$2y$10$dkVFUdnXc4aPYgniJj3bYOP0Mn7MPg5.da3jg9UN44id3cPSmQjru', 'admin'),
('Docente de Ingeniería', 'docente@itvo-demo.edu.mx', '$2y$10$2mOP9h7K2vAbBi/BQJJdpueq7smZIYk2zbhWhyc/cn5gztPzA1ETq', 'docente');

-- 2) Seis materias
INSERT INTO materias (clave, nombre, creditos, semestre) VALUES
('SEG-701', 'Seguridad de Aplicaciones Web', 5, 7),
('BD-501', 'Administracion de Bases de Datos', 5, 5),
('RED-601', 'Redes de Computadoras', 5, 6),
('ISW-602', 'Ingenieria de Software', 5, 6),
('IA-702', 'Redes Neuronales Artificiales', 5, 7),
('PW-502', 'Programacion Web', 5, 5);

-- 3) Veinte alumnos ficticios (entidad principal)
INSERT INTO alumnos (matricula, nombre, apellidos, email, grupo, semestre, carrera, estado, promedio, creado_por) VALUES
('20260001', 'Camila', 'Mendoza Ortiz', 'camila.mendoza@demo-itvo.mx', '7A', 7, 'Ingeniería Informática', 'activo', 9.20, 1),
('20260002', 'Diego', 'Hernandez Cruz', 'diego.hernandez@demo-itvo.mx', '7A', 7, 'Ingeniería Informática', 'activo', 8.70, 1),
('20260003', 'Valeria', 'Rojas Pacheco', 'valeria.rojas@demo-itvo.mx', '7A', 7, 'Ingeniería Informática', 'activo', 9.50, 1),
('20260004', 'Mateo', 'Lopez Castellanos', 'mateo.lopez@demo-itvo.mx', '7B', 7, 'Ingeniería Informática', 'activo', 8.10, 1),
('20260005', 'Sofia', 'Ramirez Aquino', 'sofia.ramirez@demo-itvo.mx', '7B', 7, 'Ingeniería Informática', 'activo', 9.00, 1),
('20260006', 'Sebastian', 'Gomez Bautista', 'sebastian.gomez@demo-itvo.mx', '7B', 7, 'Ingeniería Informática', 'baja_temporal', 7.40, 1),
('20260007', 'Fernanda', 'Vasquez Morales', 'fernanda.vasquez@demo-itvo.mx', '5A', 5, 'Ingeniería Informática', 'activo', 8.90, 1),
('20260008', 'Emiliano', 'Torres Santiago', 'emiliano.torres@demo-itvo.mx', '5A', 5, 'Ingeniería Informática', 'activo', 8.30, 1),
('20260009', 'Mariana', 'Perez Velasco', 'mariana.perez@demo-itvo.mx', '5A', 5, 'Ingeniería Informática', 'activo', 9.40, 1),
('20260010', 'Alejandro', 'Garcia Martinez', 'alejandro.garcia@demo-itvo.mx', '7A', 7, 'Ingeniería Informática', 'activo', 8.80, 1),
('20260011', 'Renata', 'Diaz Juarez', 'renata.diaz@demo-itvo.mx', '7A', 7, 'Ingeniería Informática', 'egresado', 9.10, 1),
('20260012', 'Daniel', 'Sanchez Reyes', 'daniel.sanchez@demo-itvo.mx', '7B', 7, 'Ingeniería Informática', 'activo', 7.90, 1),
('20260013', 'Ximena', 'Castro Jimenez', 'ximena.castro@demo-itvo.mx', '5A', 5, 'Ingeniería Informática', 'activo', 9.30, 1),
('20260014', 'Gael', 'Flores Aguilar', 'gael.flores@demo-itvo.mx', '5A', 5, 'Ingeniería Informática', 'baja_temporal', 7.20, 1),
('20260015', 'Andrea', 'Navarro Ruiz', 'andrea.navarro@demo-itvo.mx', '7A', 7, 'Ingeniería Informática', 'activo', 8.60, 1),
('20260016', 'Bruno', 'Silva Mendez', 'bruno.silva@demo-itvo.mx', '7B', 7, 'Ingeniería Informática', 'activo', 8.00, 1),
('20260017', 'Regina', 'Ortega Luna', 'regina.ortega@demo-itvo.mx', '7B', 7, 'Ingeniería Informática', 'egresado', 9.60, 1),
('20260018', 'Iker', 'Vargas Cabrera', 'iker.vargas@demo-itvo.mx', '5A', 5, 'Ingeniería Informática', 'activo', 8.40, 1),
('20260019', 'Natalia', 'Chavez Rios', 'natalia.chavez@demo-itvo.mx', '7A', 7, 'Ingeniería Informática', 'activo', 9.00, 1),
('20260020', 'Leonardo', 'Pineda Cortes', 'leonardo.pineda@demo-itvo.mx', '7B', 7, 'Ingeniería Informática', 'activo', 8.50, 1);

-- 4) Dieciocho inscripciones multiperiodo (incluye historial 2026-1, caso reprobado y materias en curso)
INSERT INTO inscripciones (alumno_id, materia_id, periodo, calificacion) VALUES
(1, 3, '2026-1', 9.10),
(2, 4, '2026-1', 8.60),
(6, 3, '2026-1', 6.40),
(1, 1, '2026-2', 9.50),
(1, 5, '2026-2', 9.00),
(2, 1, '2026-2', 8.80),
(2, 5, '2026-2', NULL),
(3, 1, '2026-2', 9.60),
(4, 1, '2026-2', 8.20),
(5, 5, '2026-2', 9.10),
(7, 2, '2026-2', 8.90),
(8, 6, '2026-2', 8.40),
(9, 2, '2026-2', 9.40),
(10, 1, '2026-2', 8.90),
(10, 5, '2026-2', NULL),
(12, 4, '2026-2', 7.90),
(14, 2, '2026-2', 7.20),
(15, 3, '2026-2', 8.70);

-- Sincronizar promedio almacenado en alumnos con sus inscripciones evaluadas
UPDATE alumnos a
INNER JOIN (
    SELECT alumno_id, ROUND(AVG(calificacion), 2) AS prom
    FROM inscripciones
    WHERE calificacion IS NOT NULL
    GROUP BY alumno_id
) calc ON calc.alumno_id = a.id
SET a.promedio = calc.prom;

-- 5) Diez avisos y observaciones escolares realistas
INSERT INTO avisos (alumno_id, usuario_id, titulo, contenido) VALUES
(NULL, 1, 'Cierre de evaluaciones de tercera unidad', 'Se informa a los grupos 5A, 7A y 7B que la entrega de proyectos finales concluye el viernes 4 de diciembre de 2026.'),
(NULL, 2, 'Horario de asesorías académicas', 'Las asesorías de Ingeniería Informática se atienden de lunes a jueves de 11:00 a 13:00 h en el Edificio de Sistemas.'),
(1, 2, 'Reconocimiento por desempeño académico', 'Estudiante con promedio sobresaliente (9.20) y asistencia completa durante el periodo 2026-2.'),
(2, 2, 'Actualización de kárdex parcial', 'Se adjuntó el historial académico actualizado para el trámite de servicio social y becas.'),
(3, 1, 'Autorización de Residencia Profesional', 'Expediente completo; se expidió carta de presentación para vinculación con el sector productivo.'),
(4, 2, 'Seguimiento de tutoría individual', 'Se acordó plan de repaso semanal para fortalecer los temas de desarrollo web y bases de datos.'),
(6, 1, 'Resolución de baja temporal', 'Solicitud de baja temporal aprobada por la Coordinación de Carrera para el periodo Agosto–Diciembre 2026.'),
(7, 2, 'Participación destacada en talleres', 'Excelente desempeño en las prácticas de modelado relacional y administración de servidores.'),
(10, 2, 'Validación de créditos complementarios', 'Constancia de actividades extraescolares registrada en el expediente de Servicios Escolares.'),
(15, 1, 'Confirmación de correo institucional', 'Cuenta institucional verificada y vinculada correctamente para recepción de circulares oficiales.');

-- 6) Cinco documentos ficticios de prueba (archivos presentes en storage/uploads/)
INSERT INTO documentos (alumno_id, usuario_id, titulo, nombre_original, nombre_fisico, mime_type, tamano_bytes) VALUES
(1, 1, 'Constancia de Estudios', 'constancia_camila.pdf', 'demo_constancia_01.dat', 'application/pdf', 3469),
(2, 1, 'Kárdex Académico Parcial', 'kardex_diego.pdf', 'demo_kardex_02.dat', 'application/pdf', 3664),
(3, 2, 'Carta de Residencia Profesional', 'carta_residencia_valeria.pdf', 'demo_carta_03.dat', 'application/pdf', 3123),
(NULL, 1, 'Calendario Académico 2026-2', 'calendario_escolar_2026_2.pdf', 'demo_calendario_04.dat', 'application/pdf', 4618),
(NULL, 2, 'Guía de Trámites y Lineamientos', 'lineamientos_servicios_escolares.pdf', 'demo_normas_05.dat', 'application/pdf', 4399);
