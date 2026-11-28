/**
 * BookShelf Client-Side Validation & Confirmation Prompts
 */
document.addEventListener('DOMContentLoaded', function () {
  // 1. Bootstrap form validation handler
  const forms = document.querySelectorAll('.needs-validation');
  Array.prototype.slice.call(forms).forEach(function (form) {
    form.addEventListener('submit', function (event) {
      if (!form.checkValidity()) {
        event.preventDefault();
        event.stopPropagation();
      }
      form.classList.add('was-validated');
    }, false);
  });

  // 2. Password confirmation matching
  const confirmInputs = document.querySelectorAll('[data-match-password]');
  confirmInputs.forEach(function (confirmInput) {
    const targetId = confirmInput.getAttribute('data-match-password');
    const sourceInput = document.getElementById(targetId);
    if (!sourceInput) return;

    const validateMatch = function () {
      if (confirmInput.value !== '' && confirmInput.value !== sourceInput.value) {
        confirmInput.setCustomValidity('Passwords do not match.');
      } else {
        confirmInput.setCustomValidity('');
      }
    };

    sourceInput.addEventListener('input', validateMatch);
    confirmInput.addEventListener('input', validateMatch);
  });

  // 3. Confirmation modal for important state-changing actions (avoids window.confirm)
  const confirmForms = document.querySelectorAll('form[data-confirm]');
  if (confirmForms.length > 0 && typeof bootstrap !== 'undefined') {
    const modalHtml =
      '<div class="modal fade" id="bookshelfConfirmModal" tabindex="-1" aria-labelledby="bookshelfConfirmTitle" aria-hidden="true">' +
      '  <div class="modal-dialog modal-dialog-centered">' +
      '    <div class="modal-content">' +
      '      <div class="modal-header">' +
      '        <h5 class="modal-title" id="bookshelfConfirmTitle">Confirm Action</h5>' +
      '        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>' +
      '      </div>' +
      '      <div class="modal-body" id="bookshelfConfirmMessage"></div>' +
      '      <div class="modal-footer">' +
      '        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>' +
      '        <button type="button" class="btn btn-primary" id="bookshelfConfirmProceed">Confirm</button>' +
      '      </div>' +
      '    </div>' +
      '  </div>' +
      '</div>';

    document.body.insertAdjacentHTML('beforeend', modalHtml);
    const modalEl = document.getElementById('bookshelfConfirmModal');
    const modal = new bootstrap.Modal(modalEl);
    const messageEl = document.getElementById('bookshelfConfirmMessage');
    const proceedBtn = document.getElementById('bookshelfConfirmProceed');
    let pendingForm = null;

    confirmForms.forEach(function (form) {
      form.addEventListener('submit', function (event) {
        if (form.dataset.confirmed === 'true') {
          return;
        }
        event.preventDefault();
        pendingForm = form;
        messageEl.textContent = form.getAttribute('data-confirm') || 'Are you sure you want to proceed?';
        const btnStyle = form.getAttribute('data-confirm-style') || 'btn-primary';
        proceedBtn.className = 'btn ' + btnStyle;
        proceedBtn.textContent = form.getAttribute('data-confirm-label') || 'Confirm';
        modal.show();
      });
    });

    proceedBtn.addEventListener('click', function () {
      if (pendingForm) {
        pendingForm.dataset.confirmed = 'true';
        modal.hide();
        pendingForm.submit();
      }
    });
  }

  // 4. Optional live table filter for client-side quick filtering
  const liveFilterInputs = document.querySelectorAll('[data-table-filter]');
  liveFilterInputs.forEach(function (input) {
    const tableSelector = input.getAttribute('data-table-filter');
    const table = document.querySelector(tableSelector);
    if (!table) return;

    input.addEventListener('input', function () {
      const term = input.value.trim().toLowerCase();
      const rows = table.querySelectorAll('tbody tr');
      rows.forEach(function (row) {
        const text = row.textContent.toLowerCase();
        row.style.display = text.indexOf(term) !== -1 ? '' : 'none';
      });
    });
  });
});
