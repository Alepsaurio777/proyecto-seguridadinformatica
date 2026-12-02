<div class="border-bottom pb-3 mb-3">
    <div class="small text-uppercase fw-semibold text-muted">Normativa Vigente · Periodo <?= e(PERIODO_ACTUAL) ?></div>
    <h2 class="h5 fw-bold mb-0">Lineamientos de Control Escolar y Evaluación</h2>
</div>
<ol class="small text-secondary lh-lg mb-4">
    <li><strong>Reinscripción y carga académica:</strong> Las inscripciones a materias se registran por ciclo escolar dentro del calendario oficial del periodo <?= e(PERIODO_ACTUAL) ?>.</li>
    <li><strong>Escala de evaluación:</strong> Las calificaciones se expresan en escala de 0.00 a 10.00, siendo <strong><?= number_format(CALIFICACION_MINIMA, 2) ?></strong> la calificación mínima aprobatoria.</li>
    <li><strong>Baja temporal:</strong> Debe tramitarse ante la Coordinación Académica antes del segundo corte evaluativo para conservar la vigencia del expediente.</li>
    <li><strong>Expediente digital:</strong> Se admiten constancias, kárdex y cartas en formato PDF, JPG, PNG o TXT con un peso máximo de 2 MB por archivo.</li>
</ol>
<h3 class="h6 fw-semibold mb-2">Criterios del semáforo de seguimiento académico</h3>
<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle mb-0">
        <thead><tr><th>Indicador</th><th>Criterio</th><th>Acción sugerida</th></tr></thead>
        <tbody class="small">
            <tr><td><span class="badge badge-soft-success">Regular</span></td><td>Promedio ≥ <?= number_format(UMBRAL_EN_RIESGO, 2) ?> y sin materias reprobadas</td><td>Seguimiento ordinario semestral.</td></tr>
            <tr><td><span class="badge badge-soft-warning">En riesgo</span></td><td>Promedio entre <?= number_format(UMBRAL_RIESGO_ALTO, 2) ?> y <?= number_format(UMBRAL_EN_RIESGO - 0.01, 2) ?> sin reprobadas</td><td>Canalizar a asesoría preventiva con tutor.</td></tr>
            <tr><td><span class="badge badge-soft-danger">Riesgo alto</span></td><td>Promedio &lt; <?= number_format(UMBRAL_RIESGO_ALTO, 2) ?> o al menos 1 materia reprobada</td><td>Plan de regularización y seguimiento prioritario.</td></tr>
        </tbody>
    </table>
</div>
