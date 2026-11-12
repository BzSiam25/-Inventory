document.addEventListener('DOMContentLoaded', initServiceReceiveDialog);

function initServiceReceiveDialog() {
    const dialog = document.getElementById('serviceReceiveDialog');
    if (!dialog) return;
    const form = document.getElementById('serviceReceiveForm');
    const confirm = document.getElementById('serviceReceiveConfirm');
    const error = document.getElementById('serviceReceiveError');
    let requestId = 0;
    let busy = false;
    function showError(message) { error.textContent = message; error.hidden = !message; }
    dialog.querySelectorAll('[data-service-close]').forEach(button => button.addEventListener('click', () => {
        if (!busy) { ++requestId; dialog.close(); }
    }));
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); else ++requestId; });
    form.elements.gate_pass.addEventListener('change', () => {
        const input = form.elements.gate_pass;
        const file = input.files[0];
        input.setCustomValidity(file && (!file.size || file.size > 20971520) ? 'Choose a gate pass no larger than 20 MB.' : '');
    });
    document.addEventListener('click', async event => {
        const button = event.target.closest('[data-action="open-service-receive"]');
        if (!button || busy) return;
        event.preventDefault();
        const loading = ++requestId;
        form.reset(); form.elements.gate_pass.setCustomValidity(''); confirm.disabled = true; showError('Loading service details…'); dialog.showModal();
        document.getElementById('serviceReceiveItem').textContent = button.dataset.itemName;
        document.getElementById('serviceReceiveMeta').textContent = button.dataset.reqId;
        try {
            const url = 'due_products.php?action=get_service_receive_data&req_id=' + encodeURIComponent(button.dataset.reqId) + '&item_id=' + encodeURIComponent(button.dataset.itemId);
            const response = await fetch(url, {credentials:'same-origin',cache:'no-store'});
            const data = await response.json();
            if (loading !== requestId || !dialog.open) return;
            if (!response.ok || !data.success) throw Error(data.message || 'Could not load service details.');
            if (data.due_qty < 1) throw Error('This service item is already fully received. Refresh the due list.');
            form.elements.requisition_id.value = data.requisition_id;
            form.elements.service_item_id.value = data.item.id;
            form.elements.submission_token.value = data.submission_token;
            form.elements.quantity.max = data.due_qty;
            form.elements.quantity.value = data.due_qty;
            document.getElementById('serviceReceiveQuantity').hidden = data.due_qty === 1;
            document.getElementById('serviceReceiveMeta').textContent = data.requisition_id + ' · ' + data.due_qty + ' unit(s) awaiting return';
            showError(''); confirm.disabled = false;
        } catch (problem) { if (loading === requestId && dialog.open) showError(problem.message); }
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (busy || confirm.disabled || !form.reportValidity()) return;
        busy = true; confirm.disabled = true; confirm.textContent = 'Receiving…'; showError('');
        try {
            const response = await fetch('due_products.php', {method:'POST',credentials:'same-origin',headers:{Accept:'application/json'},body:new FormData(form)});
            const result = await response.json();
            if (!response.ok || !result.success) throw Error(result.message || 'Could not receive the service return.');
            dialog.close();
            showDueToast(result.message || 'Service return received.');
            setTimeout(() => window.location.reload(),900);
        } catch (problem) { showError(problem.message || 'Could not confirm receiving. Retry with the same form.'); }
        finally { busy = false; confirm.disabled = false; confirm.textContent = 'Confirm Receive'; }
    });
}
