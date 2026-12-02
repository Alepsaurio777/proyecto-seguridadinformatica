<?php
$totAl = (int)($stats['alumnos'] ?? 0);
$pctRiesgo = static fn(int $n) => $totAl > 0 ? round(($n * 100.0) / $totAl) . '%' : '0%';
$sumTot = 0; $sumAct = 0; $sumBaj = 0; $sumEgr = 0; $sumRie = 0;
?>
<div class="border-bottom pb-3 mb-3">
    <div class="small text-uppercase fw-semibold text-muted">Servicios Escolares · Periodo <?= e(PERIODO_ACTUAL) ?></div>
    <h2 class="h5 fw-bold mb-0">Estadística General de Matrícula y Seguimiento</h2>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Matrícula total</div>
            <div class="kpi-value"><?= $totAl ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Activos</div>
            <div class="kpi-value"><?= (int)($stats['activos'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Asignaturas</div>
            <div class="kpi-value"><?= (int)($stats['materias'] ?? 0) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="kpi-card">
            <div class="kpi-label">Promedio general</div>
            <div class="kpi-value"><?= $stats['promedio'] !== null ? number_format((float)$stats['promedio'], 2) : '—' ?></div>
        </div>
    </div>
</div>

<div class="row g-2 mb-4">
    <div class="col-12 col-sm-4">
        <div class="border rounded p-2 px-3 d-flex justify-content-between align-items-center">
            <span class="badge badge-soft-danger">Riesgo alto</span>
            <span class="small fw-semibold"><?= $riesgoResumen['alto'] ?> <span class="text-muted fw-normal">(<?= $pctRiesgo($riesgoResumen['alto']) ?>)</span></span>
        </div>
    </div>
    <div class="col-12 col-sm-4">
        <div class="border rounded p-2 px-3 d-flex justify-content-between align-items-center">
            <span class="badge badge-soft-warning">En riesgo</span>
            <span class="small fw-semibold"><?= $riesgoResumen['medio'] ?> <span class="text-muted fw-normal">(<?= $pctRiesgo($riesgoResumen['medio']) ?>)</span></span>
        </div>
    </div>
    <div class="col-12 col-sm-4">
        <div class="border rounded p-2 px-3 d-flex justify-content-between align-items-center">
            <span class="badge badge-soft-success">Regular</span>
            <span class="small fw-semibold"><?= $riesgoResumen['regular'] ?> <span class="text-muted fw-normal">(<?= $pctRiesgo($riesgoResumen['regular']) ?>)</span></span>
        </div>
    </div>
</div>

<h3 class="h6 fw-semibold mb-2">Desglose por grupo</h3>
<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle mb-0">
        <thead>
            <tr>
                <th>Grupo</th>
                <th class="text-center">Total</th>
                <th class="text-center">Activos</th>
                <th class="text-center">Baja temp.</th>
                <th class="text-center">Egresados</th>
                <th class="text-center">Con riesgo</th>
                <th class="text-end">Promedio</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($desgloseGrupos as $g):
            $sumTot += (int)$g['total'];
            $sumAct += (int)$g['activos'];
            $sumBaj += (int)$g['bajas'];
            $sumEgr += (int)$g['egresados'];
            $sumRie += (int)$g['en_riesgo'];
        ?>
            <tr>
                <td class="fw-semibold small"><?= e($g['grupo']) ?></td>
                <td class="text-center small"><?= (int)$g['total'] ?></td>
                <td class="text-center small"><?= (int)$g['activos'] ?></td>
                <td class="text-center small"><?= (int)$g['bajas'] ?></td>
                <td class="text-center small"><?= (int)$g['egresados'] ?></td>
                <td class="text-center small"><?= (int)$g['en_riesgo'] > 0 ? '<span class="text-danger fw-semibold">' . (int)$g['en_riesgo'] . '</span>' : '0' ?></td>
                <td class="text-end fw-semibold small"><?= $g['prom'] !== null ? number_format((float)$g['prom'], 2) : '—' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot class="table-light">
            <tr class="fw-semibold small">
                <td>Total general</td>
                <td class="text-center"><?= $sumTot ?></td>
                <td class="text-center"><?= $sumAct ?></td>
                <td class="text-center"><?= $sumBaj ?></td>
                <td class="text-center"><?= $sumEgr ?></td>
                <td class="text-center text-danger"><?= $sumRie ?></td>
                <td class="text-end"><?= $stats['promedio'] !== null ? number_format((float)$stats['promedio'], 2) : '—' ?></td>
            </tr>
        </tfoot>
    </table>
</div>
