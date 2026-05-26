document.addEventListener('DOMContentLoaded', () => {
    const forms = document.querySelectorAll('.needs-validation');

    forms.forEach((form) => {
        form.addEventListener('submit', (event) => {
            if (!form.checkValidity()) {
                event.preventDefault();
                event.stopPropagation();
            }

            form.classList.add('was-validated');
        });
    });

    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (event) => {
            const submitButton = form.querySelector('button[type="submit"], input[type="submit"]');

            if (!submitButton) {
                return;
            }

            if (submitButton.disabled) {
                return;
            }

            if (form.classList.contains('needs-validation') && !form.checkValidity()) {
                return;
            }

            if (submitButton.tagName === 'BUTTON') {
                submitButton.dataset.originalHtml = submitButton.innerHTML;
                submitButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Enviando...';
            } else {
                submitButton.dataset.originalValue = submitButton.value;
                submitButton.value = 'Enviando...';
            }

            submitButton.disabled = true;
        });
    });
});