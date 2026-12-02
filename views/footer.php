<?php $periodoFooter = defined('PERIODO_ACTUAL') ? PERIODO_ACTUAL : '2026-2'; ?>
</main>
<footer class="app-footer py-3 mt-auto no-print">
    <div class="container d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2 small text-muted">
        <span>Portal Escolar · Dirección de Servicios Escolares</span>
        <span>Periodo <?= e($periodoFooter) ?></span>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/dom_preview.js?v=<?= (int)(@filemtime(__DIR__ . '/../assets/js/dom_preview.js') ?: 20261202) ?>"></script>
</body>
</html>
