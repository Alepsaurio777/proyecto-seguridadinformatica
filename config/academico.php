<?php
declare(strict_types=1);

const PERIODO_ACTUAL = '2026-2';
const PERIODOS_CATALOGO = ['2026-1', '2026-2', '2027-1'];
const CALIFICACION_MINIMA = 7.00;
const UMBRAL_RIESGO_ALTO = 7.00;
const UMBRAL_EN_RIESGO = 7.50;

function obtener_grupos_disponibles(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT DISTINCT grupo FROM alumnos WHERE grupo IS NOT NULL AND TRIM(grupo) <> '' ORDER BY grupo ASC");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function obtener_carreras_disponibles(PDO $pdo): array
{
    $stmt = $pdo->query("SELECT DISTINCT carrera FROM alumnos WHERE carrera IS NOT NULL AND TRIM(carrera) <> '' ORDER BY carrera ASC");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

function normalizar_grupo(string $raw): string
{
    return mb_strtoupper(trim($raw), 'UTF-8');
}

function validar_grupo(string $grupo): bool
{
    return (bool)preg_match('/^[A-Z0-9](?:[A-Z0-9-]{0,8}[A-Z0-9])$/', $grupo);
}

function normalizar_carrera(string $raw): string
{
    return preg_replace('/\s+/u', ' ', trim($raw)) ?? '';
}

function validar_carrera(string $carrera): bool
{
    $len = mb_strlen($carrera, 'UTF-8');
    return $len >= 3 && $len <= 100 && (bool)preg_match('/^[\p{L}\p{N}\s\.\,\-\(\)\/]+$/u', $carrera);
}

function validar_periodo(?string $raw): string
{
    $val = trim((string)($raw ?? ''));
    return in_array($val, PERIODOS_CATALOGO, true) ? $val : '';
}

function formatear_fecha(?string $ts): string
{
    if ($ts === null || trim($ts) === '') {
        return '—';
    }
    $t = strtotime($ts);
    return $t !== false ? date('d/m/Y H:i', $t) : $ts;
}

function formatear_tamano(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

function estado_materia(?float $cal): array
{
    if ($cal === null) {
        return ['En curso', 'badge-soft-neutral'];
    }
    if ($cal >= CALIFICACION_MINIMA) {
        return ['Aprobada', 'badge-soft-success'];
    }
    return ['Reprobada', 'badge-soft-danger'];
}

function indicador_riesgo(?float $promedio, int $reprobadas = 0, int $evaluadas = 1): array
{
    if ($promedio === null || $evaluadas === 0) {
        return ['sin_evaluar', 'Sin evaluar', 'badge-soft-neutral'];
    }
    if ($promedio < UMBRAL_RIESGO_ALTO || $reprobadas > 0) {
        return ['alto', 'Riesgo alto', 'badge-soft-danger'];
    }
    if ($promedio < UMBRAL_EN_RIESGO) {
        return ['medio', 'En riesgo', 'badge-soft-warning'];
    }
    return ['regular', 'Regular', 'badge-soft-success'];
}

function recalcular_promedio_alumno(PDO $pdo, int $alumnoId): void
{
    $stmt = $pdo->prepare('SELECT ROUND(AVG(calificacion), 2) FROM inscripciones WHERE alumno_id = ? AND calificacion IS NOT NULL');
    $stmt->execute([$alumnoId]);
    $avg = $stmt->fetchColumn();
    if ($avg !== false && $avg !== null) {
        $upd = $pdo->prepare('UPDATE alumnos SET promedio = ? WHERE id = ?');
        $upd->execute([(float)$avg, $alumnoId]);
    }
}
