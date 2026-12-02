'use strict';

document.addEventListener('DOMContentLoaded', () => {
  const norm = (s) => (s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

  // 1) Vista previa en vivo de avisos (solo textContent)
  const titleInput = document.querySelector('[data-preview-source="titulo"]');
  const bodyInput = document.querySelector('[data-preview-source="contenido"]');
  const destSelect = document.querySelector('[data-preview-source="destinatario"]');
  const titleOut = document.querySelector('[data-preview-target="titulo"]');
  const bodyOut = document.querySelector('[data-preview-target="contenido"]');
  const destOut = document.querySelector('[data-preview-target="destinatario"]');
  const titleCounter = document.querySelector('[data-char-counter="titulo"]');

  if (titleInput && titleOut) {
    const fallbackTitle = titleOut.dataset.placeholder || 'Asunto del comunicado...';
    const syncTitle = () => {
      titleOut.textContent = titleInput.value.trim() || fallbackTitle;
      if (titleCounter) {
        const maxLen = titleInput.getAttribute('maxlength') || '140';
        titleCounter.textContent = `${titleInput.value.length}/${maxLen}`;
      }
    };
    titleInput.addEventListener('input', syncTitle);
    syncTitle();
  }

  if (bodyInput && bodyOut) {
    const fallbackBody = bodyOut.dataset.placeholder || 'El contenido aparecerá aquí conforme escribes.';
    const syncBody = () => {
      bodyOut.textContent = bodyInput.value.trim() || fallbackBody;
    };
    bodyInput.addEventListener('input', syncBody);
    syncBody();
  }

  if (destSelect && destOut) {
    const syncDest = () => {
      const opt = destSelect.options[destSelect.selectedIndex];
      destOut.textContent = opt ? opt.textContent.trim() : 'General';
    };
    destSelect.addEventListener('change', syncDest);
    syncDest();
  }

  // 2) Filtro rapido en tabla (insensible a acentos, usa data-search si existe)
  const quickFilter = document.getElementById('quickFilterInput');
  const tableBody = document.getElementById('alumnosTableBody');
  const countLabel = document.getElementById('quickFilterCount');
  const emptyRow = document.getElementById('quickFilterEmpty');
  if (quickFilter && tableBody) {
    const applyQuickFilter = () => {
      const term = norm(quickFilter.value.trim());
      let visible = 0;
      tableBody.querySelectorAll('tr[data-student-row]').forEach((row) => {
        const haystack = norm(row.dataset.search || row.textContent || '');
        const show = term === '' || haystack.includes(term);
        row.style.display = show ? '' : 'none';
        if (show) visible++;
      });
      if (emptyRow) {
        emptyRow.classList.toggle('d-none', visible > 0 || term === '');
      }
      if (countLabel) {
        countLabel.textContent = `Mostrando ${visible} expediente${visible === 1 ? '' : 's'}`;
      }
    };
    quickFilter.addEventListener('input', applyQuickFilter);
    if (quickFilter.value.trim() !== '') applyQuickFilter();
  }

  // 3) Login: autocompletado rapido de roles y mostrar/ocultar contrasena
  const loginForm = document.querySelector('[data-login-form]');
  if (loginForm) {
    const feedbackEl = loginForm.querySelector('[data-quick-feedback]');
    const highlight = (el) => {
      el.classList.remove('is-filled');
      void el.offsetWidth;
      el.classList.add('is-filled');
    };

    loginForm.querySelectorAll('[data-role-fill]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const emailInput = document.querySelector(btn.dataset.targetEmail || '#email');
        const passInput = document.querySelector(btn.dataset.targetPassword || '#password');
        if (!emailInput || !passInput) return;

        emailInput.value = btn.dataset.roleEmail || '';
        passInput.value = btn.dataset.rolePassword || '';
        highlight(emailInput);
        highlight(passInput);

        if (feedbackEl) {
          feedbackEl.textContent = `Acceso listo: ${btn.dataset.roleLabel || ''}`;
        }
        const submitBtn = loginForm.querySelector('button[type="submit"]');
        if (submitBtn && !submitBtn.disabled) submitBtn.focus();
      });
    });

    loginForm.querySelectorAll('[data-toggle-password]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const target = document.querySelector(btn.dataset.togglePassword || '#password');
        if (!target) return;
        const hidden = target.type === 'password';
        target.type = hidden ? 'text' : 'password';
        btn.textContent = hidden ? 'Ocultar' : 'Mostrar';
        btn.setAttribute('aria-pressed', String(hidden));
      });
    });
  }

  // 4) Verificador: modo dinamico (matricula / email / ambos) y sugerencia de matricula
  const verCampo = document.getElementById('verCampo');
  const verValor = document.getElementById('verValor');
  const verValorLabel = document.getElementById('verValorLabel');
  const verEmailWrap = document.getElementById('verEmailWrap');
  const verEmailInput = document.getElementById('verEmail');
  if (verCampo && verValor) {
    const syncVerMode = () => {
      const mode = verCampo.value;
      if (mode === 'email') {
        if (verValorLabel) verValorLabel.textContent = 'Correo institucional';
        verValor.placeholder = 'camila.mendoza@demo-itvo.mx';
        verValor.setAttribute('inputmode', 'email');
        if (verEmailWrap) verEmailWrap.classList.add('d-none');
        if (verEmailInput) verEmailInput.required = false;
      } else if (mode === 'ambos') {
        if (verValorLabel) verValorLabel.textContent = 'Matrícula';
        verValor.placeholder = '20260021';
        verValor.setAttribute('inputmode', 'text');
        if (verEmailWrap) verEmailWrap.classList.remove('d-none');
        if (verEmailInput) verEmailInput.required = true;
      } else {
        if (verValorLabel) verValorLabel.textContent = 'Matrícula';
        verValor.placeholder = '20260001';
        verValor.setAttribute('inputmode', 'text');
        if (verEmailWrap) verEmailWrap.classList.add('d-none');
        if (verEmailInput) verEmailInput.required = false;
      }
    };
    verCampo.addEventListener('change', syncVerMode);
    syncVerMode();

    document.querySelectorAll('[data-fill-matricula]').forEach((btn) => {
      btn.addEventListener('click', () => {
        if (verCampo.value === 'email') {
          verCampo.value = 'matricula';
          syncVerMode();
        }
        verValor.value = btn.dataset.fillMatricula || '';
        verValor.focus();
      });
    });
  }

  // 5) Modales reutilizables de confirmacion de borrado (fuera de tablas/listas)
  document.querySelectorAll('[data-reusable-delete-modal]').forEach((modalEl) => {
    modalEl.addEventListener('show.bs.modal', (ev) => {
      const trigger = ev.relatedTarget;
      if (!trigger) return;
      const idInput = modalEl.querySelector('[data-modal-delete-id]');
      const labelEl = modalEl.querySelector('[data-modal-delete-label]');
      if (idInput) idInput.value = trigger.dataset.deleteId || '';
      if (labelEl) labelEl.textContent = trigger.dataset.deleteLabel || '';
    });
  });

  // 6) Pre-validacion de archivo en documentos.php (peso max + sugerencia de titulo)
  const fileInput = document.querySelector('input[type="file"][data-max-bytes]');
  if (fileInput) {
    const feedback = document.getElementById('fileUploadFeedback');
    const titleField = document.querySelector('input[name="titulo"][data-autofill-title]');
    const maxBytes = parseInt(fileInput.dataset.maxBytes || '2097152', 10);
    fileInput.addEventListener('change', () => {
      const f = fileInput.files && fileInput.files[0];
      if (!f) {
        if (feedback) feedback.textContent = '';
        return;
      }
      const sizeStr = f.size >= 1048576
        ? `${(f.size / 1048576).toFixed(2)} MB`
        : `${(f.size / 1024).toFixed(1)} KB`;
      if (feedback) {
        if (f.size === 0) {
          feedback.textContent = 'El archivo seleccionado está vacío (0 B).';
          feedback.className = 'form-text text-danger';
        } else if (f.size > maxBytes) {
          feedback.textContent = `Archivo demasiado grande (${sizeStr}). Límite máximo: 2 MB.`;
          feedback.className = 'form-text text-danger';
        } else {
          feedback.textContent = `Listo para subir: ${f.name} (${sizeStr}).`;
          feedback.className = 'form-text text-success';
        }
      }
      if (titleField && titleField.value.trim() === '') {
        const clean = f.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').trim();
        if (clean !== '') {
          titleField.value = clean.charAt(0).toUpperCase() + clean.slice(1, 140);
        }
      }
    });
  }

  // 7) Boton imprimir y selectores auto-submit
  document.querySelectorAll('[data-action="print"]').forEach((btn) => {
    btn.addEventListener('click', () => window.print());
  });

  document.querySelectorAll('select[data-auto-submit]').forEach((sel) => {
    sel.addEventListener('change', () => {
      if (!sel.form) return;
      if (typeof sel.form.requestSubmit === 'function') {
        sel.form.requestSubmit();
      } else {
        sel.form.submit();
      }
    });
  });
});
