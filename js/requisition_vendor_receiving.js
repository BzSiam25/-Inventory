(function () {
  'use strict';
  function init() {
    const modal = document.getElementById('receiveModal');
    if (modal) {
      const dialog = modal.querySelector('.modal-dialog');
      const content = modal.querySelector('.modal-content');
      const grip = document.createElement('button');
      grip.type = 'button'; grip.className = 'receipt-resize-grip';
      grip.setAttribute('aria-label', 'Resize popup. Use arrow keys or drag. Double-click to reset.');
      grip.title = 'Drag to resize · Arrow keys to adjust · Double-click to reset';
      grip.textContent = '◢'; content.append(grip);
      function resize(width, height, left, top) {
        const minWidth = Math.min(650, innerWidth - 16), minHeight = Math.min(350, innerHeight - 16);
        left = Math.max(8, Math.min(left, innerWidth - minWidth - 8));
        top = Math.max(8, Math.min(top, innerHeight - minHeight - 8));
        width = Math.max(minWidth, Math.min(width, innerWidth - left - 8));
        height = Math.max(minHeight, Math.min(height, innerHeight - top - 8));
        dialog.classList.add('receipt-user-sized');
        Object.entries({position:'fixed',margin:'0',left:left+'px',top:top+'px',width:width+'px',height:height+'px',transform:'none','max-width':'none'}).forEach(([key,value])=>dialog.style.setProperty(key,value,'important'));
      }
      function startResize(event, handle, direction) {
        if (event.button !== 0) return;
        event.preventDefault();event.stopPropagation();
        const start = dialog.getBoundingClientRect(), x = event.clientX, y = event.clientY;
        handle.setPointerCapture(event.pointerId);
        const move = e => {
          const dx = e.clientX - x, dy = e.clientY - y;
          const minWidth = Math.min(650, innerWidth - 16), minHeight = Math.min(350, innerHeight - 16);
          let left = start.left, top = start.top, right = start.right, bottom = start.bottom;
          if (direction.includes('w')) left = Math.max(8, Math.min(start.left + dx, right - minWidth));
          if (direction.includes('e')) right = Math.min(innerWidth - 8, Math.max(start.right + dx, left + minWidth));
          if (direction.includes('n')) top = Math.max(8, Math.min(start.top + dy, bottom - minHeight));
          if (direction.includes('s')) bottom = Math.min(innerHeight - 8, Math.max(start.bottom + dy, top + minHeight));
          resize(right - left, bottom - top, left, top);
        };
        function stop() {handle.removeEventListener('pointermove',move);handle.removeEventListener('pointerup',stop);handle.removeEventListener('pointercancel',stop);handle.removeEventListener('lostpointercapture',stop);}
        handle.addEventListener('pointermove',move);handle.addEventListener('pointerup',stop);handle.addEventListener('pointercancel',stop);handle.addEventListener('lostpointercapture',stop);
      }
      grip.dataset.resizeDirection = 'se';
      grip.addEventListener('pointerdown', event => startResize(event, grip, 'se'));
      ['n','e','s','w','ne','nw','sw'].forEach(direction => {
        const handle = document.createElement('div');
        handle.className = 'receipt-resize-edge receipt-resize-' + direction;
        handle.dataset.resizeDirection = direction;
        handle.setAttribute('aria-hidden', 'true');
        handle.addEventListener('pointerdown', event => startResize(event, handle, direction));
        // Prevent the existing header drag handler from starting while resizing.
        handle.addEventListener('mousedown', event => event.stopPropagation());
        content.append(handle);
      });
      grip.addEventListener('keydown', event => {
        if (!['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(event.key)) return;
        event.preventDefault();const rect = dialog.getBoundingClientRect();
        resize(rect.width + (event.key==='ArrowRight'?20:event.key==='ArrowLeft'?-20:0),rect.height + (event.key==='ArrowDown'?20:event.key==='ArrowUp'?-20:0),rect.left,rect.top);
      });
      grip.addEventListener('dblclick',()=>{dialog.classList.remove('receipt-user-sized');['position','margin','left','top','width','height','transform','max-width'].forEach(key=>dialog.style.removeProperty(key));});
      window.addEventListener('resize',()=>{if(dialog.classList.contains('receipt-user-sized')){const rect=dialog.getBoundingClientRect();resize(rect.width,rect.height,rect.left,rect.top);}});
    }
    // Visual completion indicators only; do not alter values or validation rules.
    ['receiveItemForm', 'receiveDialogForm'].forEach(id => {
      const form = document.getElementById(id);
      if (!form) return;
      function updateStates() {
        form.querySelectorAll('input:not([type="hidden"]),select,textarea').forEach(field => {
          if (['checkbox','radio','submit','button'].includes(field.type)) return;
          const filled = field.type === 'file' ? field.files.length > 0 : String(field.value || '').trim() !== '';
          field.classList.toggle('receipt-field-filled', filled);
          field.classList.toggle('receipt-field-empty', !filled);
        });
      }
      form.addEventListener('input', updateStates);
      form.addEventListener('change', updateStates);
      form.addEventListener('reset', () => setTimeout(updateStates, 0));
      new MutationObserver(updateStates).observe(form, {childList:true,subtree:true});
      updateStates();
    });
    function enhance(root) {
      root.querySelectorAll('input[name^="receiving_now["]').forEach(quantity => {
        if (quantity.type === 'hidden' || quantity.dataset.vendorReady) return;
        quantity.dataset.vendorReady = '1';
        const id = quantity.name.match(/\[(\d+)\]/)?.[1];
        if (!id) return;
        const form = quantity.form;
        const host = quantity.closest('tr')?.cells[0] || quantity.closest('.due-form-row')?.parentElement;
        if (!host || !form) return;
        const box = document.createElement('div'); box.className = 'vendor-split-box';
        const toggle = document.createElement('button'); toggle.type = 'button'; toggle.className = 'vendor-split-toggle';
        toggle.textContent = '+ Vendor allocation'; toggle.setAttribute('aria-expanded', 'false');
        const panel = document.createElement('div'); panel.className = 'vendor-split-panel'; panel.hidden = true;
        const rows = document.createElement('div');
        const add = document.createElement('button'); add.type = 'button'; add.className = 'vendor-split-toggle'; add.textContent = '+ Add vendor';
        const note = document.createElement('div'); note.className = 'vendor-split-note';
        note.textContent = 'Bought from different shops? Add each shop with its quantity, invoice and unit serials. Blank invoice uses the shipment invoice.';
        const total = document.createElement('div'); total.className = 'vendor-split-total'; total.setAttribute('role', 'status');
        panel.append(note, rows, add, total); box.append(toggle, panel); host.append(box);
        let next = 0, original = quantity.value;
        function sync() {
          const sum = Array.from(rows.querySelectorAll('[data-vendor-qty]')).reduce((n, input) => n + (Number(input.value) || 0), 0);
          quantity.value = sum;
          const max = Number(quantity.max);
          quantity.setCustomValidity(sum > max ? 'Vendor quantities exceed remaining due.' : '');
          rows.querySelectorAll('[data-vendor-qty]').forEach(input => input.setCustomValidity(sum > max ? 'Vendor quantities exceed remaining due.' : ''));
          total.textContent = `${sum} allocated / ${max} due`;
          total.classList.toggle('is-invalid', sum > max);
          quantity.dispatchEvent(new Event('input', { bubbles: true }));
        }
        function addRow(initial) {
          const row = document.createElement('div'); row.className = 'vendor-split-row';
          const index = next++;
          const defaults = {
            vendor: form.querySelector('[name="purchase_from"]')?.value || '',
            quantity: initial ? quantity.value : '1',
            unit_price: initial ? (form.querySelector(`[name="unit_price[${id}]"]`)?.value || '') : '',
            invoice: '', serial: initial ? (form.querySelector(`[name="serial_no[${id}]"]`)?.value || '') : ''
          };
          [['vendor','Vendor','text'],['quantity','Qty','number'],['invoice','Invoice / challan','text'],['unit_price','Unit price','number'],['serial','Serial(s), comma separated','text']].forEach(([key, label, type]) => {
            const wrapper = document.createElement('label'); wrapper.textContent = label;
            const input = document.createElement('input'); input.type = type; input.name = `vendor_lines[${id}][${index}][${key}]`;
            input.value = defaults[key]; input.className = 'form-control form-control-sm';
            if (key === 'vendor' || key === 'quantity') input.required = true;
            if (key === 'vendor' || key === 'invoice') input.maxLength = 255;
            if (key === 'quantity') { input.min = '1'; input.max = quantity.max; input.step = '1'; input.dataset.vendorQty = '1'; }
            if (key === 'unit_price') { input.min = '0'; input.step = '.01'; }
            wrapper.append(input); row.append(wrapper);
          });
          if(['receiveItemForm','receiveDialogForm'].includes(form.id)){
            const label=document.createElement('label');label.className='vendor-invoice-upload';label.textContent='Upload Invoice (PDF / JPG / PNG)';
            const input=document.createElement('input');input.type='file';input.multiple=true;input.accept='.pdf,.jpg,.jpeg,.png';input.name=`vendor_invoice_files[${id}][${index}][]`;input.className='form-control form-control-sm';
            input.addEventListener('change',()=>{const files=Array.from(input.files);input.setCustomValidity(files.length>10?'Select at most 10 invoice files.':files.some(f=>!f.size||f.size>20*1024*1024||!/\.(pdf|jpe?g|png)$/i.test(f.name))?'Use PDF/JPG/PNG files up to 20 MB each.':'');});
            label.append(input);row.append(label);
          }
          if(form.id==='receiveDialogForm'){
            row.querySelector('[name$="[serial]"]').type='hidden';
            row.querySelector('[name$="[serial]"]').parentElement.hidden=true;
            const serials=document.createElement('div');serials.className='vendor-unit-serials';row.append(serials);
            let values=[];
            function renderSerials(){const old=Array.from(serials.querySelectorAll('input')).map(i=>i.value);old.forEach((value,i)=>values[i]=value);serials.replaceChildren();const qty=Number(row.querySelector('[data-vendor-qty]').value)||0;for(let unit=0;unit<qty;unit++){const label=document.createElement('label');label.textContent='Unit '+(unit+1)+' hardware serial';const input=document.createElement('input');input.name=`vendor_lines[${id}][${index}][unit_serials][]`;input.className='form-control form-control-sm';input.placeholder='Optional serial number';input.maxLength=150;input.value=values[unit]||'';label.append(input);serials.append(label);}}
            row.querySelector('[data-vendor-qty]').addEventListener('input',renderSerials);renderSerials();
          }
          const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'vendor-split-remove'; remove.textContent = 'Remove';
          remove.addEventListener('click', () => { row.remove(); if (!rows.children.length) disable(); else sync(); });
          row.append(remove); row.addEventListener('input', sync); rows.append(row); sync();
        }
        function disable() {
          rows.replaceChildren(); panel.hidden = true;
          const single=form.querySelector('.due-single-unit-details');if(single){single.hidden=false;single.querySelectorAll('input').forEach(i=>i.disabled=false);} toggle.textContent = '+ Vendor allocation'; toggle.setAttribute('aria-expanded', 'false');
          quantity.readOnly = false; quantity.value = original; quantity.setCustomValidity(''); quantity.dispatchEvent(new Event('input', { bubbles: true }));
        }
        toggle.addEventListener('click', () => {
          if (!panel.hidden) { disable(); return; }
          original = quantity.value; panel.hidden = false; quantity.readOnly = true;
          const single=form.querySelector('.due-single-unit-details');if(single){single.hidden=true;single.querySelectorAll('input').forEach(i=>i.disabled=true);}
          toggle.textContent = 'Use single shipment vendor'; toggle.setAttribute('aria-expanded', 'true'); addRow(true);
        });
        add.addEventListener('click', () => addRow(false));
      });
    }
    ['recv_items_tbody', 'dialog_items_container'].forEach(id => {
      const root = document.getElementById(id); if (!root) return;
      new MutationObserver(() => enhance(root)).observe(root, { childList: true }); enhance(root);
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
