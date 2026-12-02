<?php
$pctGlobal = $totalesMaterias['evaluados'] > 0
    ? round(($totalesMaterias['aprobados'] * 100.0) / $totalesMaterias['evaluados'])
    : null;
?>
<div class="border-bottom pb-3 mb-3">
    <div class="small text-uppercase fw-semibold text-muted">Servicios Escolares · <?= $periodoFiltro !== '' ? 'Periodo ' . e($periodoFiltro) : 'Todos los periodos' ?></div>
    <h2 class="h5 fw-bold mb-0">Concentrado de Calificaciones e Índice de Aprobación</h2>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Inscripciones</div>
            <div class="kpi-value"><?= $totalesMaterias['inscritos'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Evaluadas</div>
            <div class="kpi-value"><?= $totalesMaterias['evaluados'] ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Aprobación global</div>
            <div class="kpi-value"><?= $pctGlobal !== null ? ($pctGlobal . '%') : '—' ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Promedio ponderado</div>
            <div class="kpi-value"><?= $totalesMaterias['promedio'] !== null ? number_format($totalesMaterias['promedio'], 2) : '—' ?></div>
        </div>
    </div>
</div>

<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle mb-0">
        <thead>
            <tr>
                <th>Clave</th>
                <th>Asignatura</th>
                <th class="text-center">Inscritos</th>
                <th class="text-center">Eval.</th>
                <th class="text-center">Aprob.</th>
                <th class="text-center">Reprob.</th>
                <th class="text-center">Índice</th>
                <th class="text-end">Promedio</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($resumenMaterias as $m):
            $tot = (int)$m['total_inscritos'];
            $eval = (int)$m['evaluados'];
            $apr = (int)$m['aprobados'];
            $rep = (int)$m['reprobados'];
            $pct = $eval > 0 ? round(($apr * 100.0) / $eval) : null;
            $badgePct = $pct === null ? 'badge-soft-neutral' : ($pct >= 85 ? 'badge-soft-success' : ($pct >= 70 ? 'badge-soft-warning' : 'badge-soft-danger'));
        ?>
            <tr>
                <td class="font-monospace small fw-semibold"><?= e($m['clave']) ?></td>
                <td class="small"><?= e($m['nombre']) ?></td>
                <td class="text-center small"><?= $tot ?></td>
                <td class="text-center small"><?= $eval ?></td>
                <td class="text-center small"><?= $apr ?></td>
                <td class="text-center small"><?= $rep > 0 ? '<span class="text-danger fw-semibold">' . $rep . '</span>' : '0' ?></td>
                <td class="text-center small">
                    <?php if ($tot === 0): ?>
                        <span class="text-muted">Sin inscritos</span>
                    <?php elseif ($pct === null): ?>
                        <span class="badge badge-soft-neutral">En curso</span>
                    <?php else: ?>
                        <span class="badge <?= $badgePct ?>"><?= $pct ?>%</span>
                    <?php endif; ?>
                </td>
                <td class="text-end fw-semibold small"><?= $m['prom'] !== null ? number_format((float)$m['prom'], 2) : 'Sin calificar' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot class="table-light">
            <tr class="fw-semibold small">
                <td colspan="2">Total del concentrado</td>
                <td class="text-center"><?= $totalesMaterias['inscritos'] ?></td>
                <td class="text-center"><?= $totalesMaterias['evaluados'] ?></td>
                <td class="text-center"><?= $totalesMaterias['aprobados'] ?></td>
                <td class="text-center text-danger"><?= $totalesMaterias['reprobados'] ?></td>
                <td class="text-center"><?= $pctGlobal !== null ? ($pctGlobal . '%') : '—' ?></td>
                <td class="text-end"><?= $totalesMaterias['promedio'] !== null ? number_format($totalesMaterias['promedio'], 2) : '—' ?></td>
            </tr>
        </tfoot>
    </table>
</div>
