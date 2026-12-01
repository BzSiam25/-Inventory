(() => {
    const modal = document.getElementById('uploadXlsxModal');
    const form = modal.querySelector('form');
    const input = document.getElementById('emailImportFile');
    const status = document.getElementById('emailImportFileStatus');
    const dropzone = document.getElementById('emailImportDropzone');
    const selection = document.getElementById('emailImportSelection');
    const fileName = document.getElementById('emailImportFileName');
    const remove = document.getElementById('emailImportRemove');
    const submit = document.getElementById('emailImportSubmit');
    const submitLabel = submit.querySelector('span');
    let importing = false;

    function updateSelection(message = '') {
        const file = input.files[0];
        const error = message || (file && !/\.xlsx$/i.test(file.name) ? 'Choose an .xlsx workbook.' : '');
        const ready = Boolean(file && !error);
        const focused = document.activeElement === input;
        input.setCustomValidity(error);
        status.textContent = error;
        status.hidden = !error;
        fileName.textContent = ready ? file.name : '';
        dropzone.hidden = ready;
        selection.hidden = !ready;
        submit.disabled = importing || !ready;
        if (ready && focused) remove.focus();
    }

    input.addEventListener('change', () => updateSelection());
    remove.addEventListener('click', () => {
        if (importing) return;
        input.value = '';
        updateSelection();
        input.focus();
    });
    dropzone.addEventListener('dragover', event => {
        if (!event.dataTransfer.types.includes('Files')) return;
        event.preventDefault();
        event.dataTransfer.dropEffect = 'copy';
        dropzone.classList.add('is-dragging');
    });
    dropzone.addEventListener('dragleave', event => {
        if (!dropzone.contains(event.relatedTarget)) dropzone.classList.remove('is-dragging');
    });
    dropzone.addEventListener('drop', event => {
        event.preventDefault();
        dropzone.classList.remove('is-dragging');
        if (importing) return;
        const files = event.dataTransfer.files;
        if (files.length !== 1) {
            input.value = '';
            updateSelection('Choose one .xlsx workbook.');
            return;
        }
        input.files = files;
        updateSelection();
    });
    form.addEventListener('submit', event => {
        if (importing) {
            event.preventDefault();
            return;
        }
        importing = true;
        submit.disabled = true;
        remove.disabled = true;
        submitLabel.textContent = 'Importing…';
    });
    modal.addEventListener('hidden.bs.modal', () => {
        if (importing) return;
        form.reset();
        updateSelection();
    });
    window.addEventListener('pageshow', () => {
        importing = false;
        submitLabel.textContent = 'Import Workbook';
        remove.disabled = false;
        updateSelection();
    });
    updateSelection();
})();
