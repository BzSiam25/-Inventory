(() => {
    const entry = document.getElementById('exchangeEntry');
    if (!entry) return;

    const byId = id => document.getElementById(id);
    const form = byId('exchangeForm');
    const categorySelect = byId('exchangeCategory');
    const deviceSearch = byId('exchangeDeviceSearch');
    const deviceClear = byId('exchangeDeviceClear');
    const deviceSuggestions = byId('exchangeDeviceSuggestions');
    const deviceStatus = byId('exchangeDeviceStatus');
    const sourceSelect = byId('exchangeSourceDevice');
    const sourceHolder = byId('exchangeSourceHolder');
    const sourceConfig = byId('exchangeSourceConfig');
    const sourceConfigFields = byId('exchangeSourceConfigFields');
    const installedBox = byId('exchangeInstalledBox');
    const installedStatus = byId('exchangeInstalledStatus');
    const installedList = byId('exchangeInstalledList');
    const lines = byId('exchangeEventLines');
    const addEventBtn = byId('exchangeAddEvent');
    const status = byId('exchangeStatus');
    const previewButton = byId('exchangePreviewButton');
    const preview = byId('exchangePreview');
    const previewContent = byId('exchangePreviewContent');
    const editBtn = byId('exchangeEdit');
    const confirmBtn = byId('exchangeConfirm');

    let sourceDevice = null;
    let previewData = null;
    let deviceListRequest = 0;
    let sourceDetailRequest = 0;
    let searchTimer = null;
    let searchAbort = null;
    let activeSuggestion = -1;
    const targetCache = new Map();

    function message(text) {
        status.textContent = text;
    }

    function setBusy(button, busy) {
        button.disabled = busy;
        if (busy) {
            button.setAttribute('aria-busy', 'true');
        } else {
            button.removeAttribute('aria-busy');
        }
    }

    function invalidate() {
        previewData = null;
        preview.hidden = true;
    }

    async function request(api, params = {}, body = null, signal = null) {
        const url = new URL('asset_upgrades.php', location.href);
        url.search = new URLSearchParams({ company: entry.dataset.office, api, ...params });
        const options = { cache: 'no-store', headers: { Accept: 'application/json' } };
        if (signal) options.signal = signal;
        if (body) {
            options.method = 'POST';
            options.headers['Content-Type'] = 'application/json';
            options.headers['X-CSRF-Token'] = entry.dataset.csrf;
            options.body = JSON.stringify(body);
        }
        const response = await fetch(url, options);
        const data = await response.json();
        if (!response.ok || data.error) {
            throw Object.assign(new Error(data.error || 'Unable to process component exchange.'), { status: response.status });
        }
        return data.data;
    }

    function fillSelect(select, rows, placeholder, formatLabel) {
        select.replaceChildren(new Option(placeholder, ''));
        for (const row of rows) {
            select.add(new Option(formatLabel(row), row.id));
        }
    }

    function formatDeviceLabel(row) {
        const parts = [row.tag || ('Asset #' + row.id)];
        if (row.model) parts.push(row.model);
        if (row.holder) parts.push(row.holder);
        else if (row.serial) parts.push('S/N: ' + row.serial);
        return parts.join(' · ');
    }

    function detailList(fields) {
        const dl = document.createElement('dl');
        dl.className = 'upgrade-details';
        for (const [label, value] of fields) {
            if (!value) continue;
            const wrap = document.createElement('div');
            const dt = document.createElement('dt');
            const dd = document.createElement('dd');
            dt.textContent = label;
            dd.textContent = value;
            wrap.append(dt, dd);
            dl.append(wrap);
        }
        return dl;
    }

    function updateLineControls() {
        const count = lines.children.length;
        Array.from(lines.children).forEach((row, idx) => {
            row.querySelector('legend').textContent = 'Event ' + (idx + 1);
            row.querySelector('[data-action="remove"]').hidden = count === 1;
        });
        addEventBtn.disabled = count >= 20;
    }

    function populateComponentSelect(row, preserveValue = true) {
        const select = row.querySelector('[data-field="component_id"]');
        const prev = preserveValue ? select.value : '';
        select.replaceChildren(new Option('Built-in / untracked component', ''));
        if (sourceDevice && Array.isArray(sourceDevice.installed_components)) {
            for (const comp of sourceDevice.installed_components) {
                const label = `${comp.component_code} · ${comp.component_type_label} · ${comp.spec_label}`;
                select.add(new Option(label, String(comp.id)));
            }
        }
        if (prev && Array.from(select.options).some(opt => opt.value === prev)) {
            select.value = prev;
        } else {
            select.value = '';
        }
    }

    function refreshRowSpecs(row, forceAutoSpec = false) {
        const field = name => row.querySelector(`[data-field="${name}"]`);
        const type = field('component_type').value;
        const typeName = field('component_type_name').value.trim();
        const compType = type === 'other' ? 'other_component:' + typeName.toLowerCase() : type;
        const rawSpec = sourceDevice ? (sourceDevice.specs[compType] || '') : '';
        field('from_before').value = sourceDevice ? (rawSpec || 'Not recorded') : '';

        if (!field('component_id').value) {
            const specInput = field('spec_label');
            const currentVal = specInput.value.trim();
            const prevAuto = specInput.dataset.autoSpec || '';
            if (forceAutoSpec || currentVal === '' || currentVal === prevAuto) {
                specInput.value = rawSpec;
                specInput.dataset.autoSpec = rawSpec;
            }
        }

        const toAssetId = Number(field('to_asset_id').value || 0);
        const target = targetCache.get(toAssetId);
        field('to_before').value = target ? (target.specs[compType] || 'Not recorded') : '';
    }

    function updateCustomType(row, trackedName = '') {
        const isOther = row.querySelector('[data-field="component_type"]').value === 'other';
        const name = row.querySelector('[data-field="component_type_name"]');
        row.querySelector('[data-field="component_type_name_wrap"]').hidden = !isOther;
        name.disabled = !isOther;
        name.required = isOther;
        name.readOnly = !!trackedName;
        name.value = trackedName;
    }

    function applyEventPanelVisibility(row) {
        const field = name => row.querySelector(`[data-field="${name}"]`);
        const type = field('event_type').value;
        row.querySelector('[data-panel="transfer_to_device"]').hidden = type !== 'transfer_to_device';
        row.querySelector('[data-panel="old_stock_in"]').hidden = type !== 'old_stock_in';
        row.querySelector('[data-panel="scrap"]').hidden = type !== 'scrap';

        const isTransfer = type === 'transfer_to_device';
        field('to_category_id').required = isTransfer;
        field('to_asset_id').required = isTransfer;
        field('to_after_spec').required = isTransfer;
    }

    function addEventRow(preselectComponentId = '') {
        if (lines.children.length >= 20) return null;
        invalidate();
        const row = byId('exchangeEventTemplate').content.firstElementChild.cloneNode(true);
        const field = name => row.querySelector(`[data-field="${name}"]`);

        populateComponentSelect(row, false);
        applyEventPanelVisibility(row);
        updateCustomType(row);

        field('event_type').addEventListener('change', () => {
            invalidate();
            applyEventPanelVisibility(row);
        });

        field('component_id').addEventListener('change', () => {
            invalidate();
            const cid = Number(field('component_id').value || 0);
            const comp = sourceDevice?.installed_components?.find(c => c.id === cid);
            if (comp) {
                field('component_type').value = comp.component_type;
                field('component_type').disabled = true;
                field('spec_label').value = comp.spec_label || '';
                field('spec_label').dataset.autoSpec = '';
                field('brand_model').value = comp.brand_model || '';
                field('serial_number').value = comp.serial_number || '';
                updateCustomType(row, comp.component_type_name || '');
                refreshRowSpecs(row);
            } else {
                field('component_type').disabled = false;
                updateCustomType(row);
                refreshRowSpecs(row, true);
            }
        });

        field('component_type').addEventListener('change', () => {
            invalidate();
            updateCustomType(row);
            refreshRowSpecs(row);
        });
        field('component_type_name').addEventListener('input', () => refreshRowSpecs(row));

        const targetCategory = field('to_category_id');
        const targetSearch = field('to_device_search');
        const targetSelect = field('to_asset_id');
        const targetStatus = field('to_device_status');
        let targetSearchTimer;
        let targetListRequest = 0;

        function scheduleTargetSearch(delay = 0) {
            invalidate();
            clearTimeout(targetSearchTimer);
            const stamp = ++targetListRequest;
            const catId = targetCategory.value;
            const term = targetSearch.value.trim();
            const excludeId = sourceSelect.value;
            field('to_before').value = '';
            targetSearch.disabled = !catId;
            targetSelect.disabled = true;
            targetStatus.hidden = true;
            targetStatus.textContent = '';
            if (!catId) {
                fillSelect(targetSelect, [], 'Select destination category first…', formatDeviceLabel);
                return;
            }
            fillSelect(targetSelect, [], term ? 'Searching…' : 'Loading devices…', formatDeviceLabel);
            targetSearchTimer = setTimeout(async () => {
                try {
                    const params = { category_id: catId, q: term };
                    if (excludeId) params.exclude_id = excludeId;
                    const devices = await request('exchange_devices', params);
                    if (stamp !== targetListRequest || !row.isConnected) return;
                    const emptyLabel = term ? 'No matching devices' : 'No eligible devices in this category';
                    fillSelect(targetSelect, devices, devices.length ? 'Select destination device…' : emptyLabel, formatDeviceLabel);
                    targetSelect.disabled = !devices.length;
                    targetStatus.textContent = devices.length ? `${devices.length} matching device${devices.length === 1 ? '' : 's'}` : emptyLabel;
                    targetStatus.hidden = !term && devices.length > 0;
                } catch (err) {
                    if (stamp !== targetListRequest || !row.isConnected) return;
                    fillSelect(targetSelect, [], 'Failed to load devices', formatDeviceLabel);
                    targetStatus.hidden = false;
                    targetStatus.textContent = err.message;
                }
            }, delay);
        }

        targetCategory.addEventListener('change', () => {
            targetSearch.value = '';
            scheduleTargetSearch();
        });
        targetSearch.addEventListener('input', () => scheduleTargetSearch(200));
        targetSearch.addEventListener('keydown', event => {
            if (event.key === 'Enter' && !event.isComposing) {
                event.preventDefault();
                if (!targetSelect.disabled) targetSelect.focus();
            }
        });

        targetSelect.addEventListener('change', async () => {
            invalidate();
            const id = Number(targetSelect.value || 0);
            if (!id) {
                field('to_before').value = '';
                return;
            }
            if (targetCache.has(id)) {
                refreshRowSpecs(row);
                return;
            }
            field('to_before').value = 'Loading…';
            try {
                const detail = await request('exchange_device', { id: String(id) });
                targetCache.set(id, detail);
                if (row.isConnected && Number(targetSelect.value || 0) === id) {
                    refreshRowSpecs(row);
                }
            } catch (err) {
                if (!row.isConnected || Number(targetSelect.value || 0) !== id) return;
                field('to_before').value = '';
                message(err.message);
            }
        });

        row.querySelector('[data-action="remove"]').addEventListener('click', () => {
            if (lines.children.length === 1) return;
            clearTimeout(targetSearchTimer);
            row.remove();
            invalidate();
            updateLineControls();
        });

        row.addEventListener('input', invalidate);
        lines.append(row);
        updateLineControls();

        if (preselectComponentId) {
            field('component_id').value = String(preselectComponentId);
            field('component_id').dispatchEvent(new Event('change'));
        } else {
            refreshRowSpecs(row);
        }
        return row;
    }

    function renderSourceDetails(detail) {
        sourceDevice = detail;
        sourceHolder.replaceChildren();
        const strong = document.createElement('strong');
        strong.textContent = `${detail.tag || ('Asset #' + detail.id)} · ${detail.model || detail.category}`;
        const span = document.createElement('span');
        const emp = detail.employee || {};
        span.textContent = `Holder: ${emp.holder_label || 'Not recorded'}${emp.emp_id ? ' (' + emp.emp_id + ')' : ''}`;
        sourceHolder.append(strong, span);

        sourceConfigFields.replaceChildren();
        for (const item of detail.configuration || []) {
            const wrap = document.createElement('div');
            const dt = document.createElement('dt');
            const dd = document.createElement('dd');
            dt.textContent = item.label;
            dd.textContent = item.value;
            wrap.append(dt, dd);
            sourceConfigFields.append(wrap);
        }
        sourceConfig.hidden = !(detail.configuration && detail.configuration.length);

        installedList.replaceChildren();
        const comps = detail.installed_components || [];
        installedBox.hidden = !comps.length;
        if (comps.length) {
            installedStatus.textContent = `${comps.length} tracked component(s):`;
            for (const comp of comps) {
                const li = document.createElement('li');
                li.className = 'exchange-installed-item';
                const info = document.createElement('div');
                const code = document.createElement('code');
                code.textContent = comp.component_code;
                const desc = document.createElement('span');
                desc.textContent = ` · ${comp.component_type_label}: ${comp.spec_label}` + (comp.last_from_tag ? ` (from ${comp.last_from_tag})` : '');
                info.append(code, desc);
                const btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-sm btn-outline-primary';
                btn.textContent = 'Select';
                btn.addEventListener('click', () => {
                    // Use first empty row or add a new row
                    let targetRow = Array.from(lines.children).find(r => !r.querySelector('[data-field="component_id"]').value && !r.querySelector('[data-field="spec_label"]').value.trim());
                    if (targetRow) {
                        const sel = targetRow.querySelector('[data-field="component_id"]');
                        sel.value = String(comp.id);
                        sel.dispatchEvent(new Event('change'));
                    } else {
                        addEventRow(String(comp.id));
                    }
                });
                li.append(info, btn);
                installedList.append(li);
            }
        }

        for (const row of lines.children) {
            populateComponentSelect(row, false);
            row.querySelector('[data-field="component_type"]').disabled = false;
            updateCustomType(row);
            refreshRowSpecs(row, true);
        }
    }

    function clearSourceDetails() {
        sourceDevice = null;
        sourceHolder.replaceChildren();
        sourceConfigFields.replaceChildren();
        sourceConfig.hidden = true;
        installedList.replaceChildren();
        installedBox.hidden = true;
        for (const row of lines.children) {
            populateComponentSelect(row, false);
            row.querySelector('[data-field="component_type"]').disabled = false;
            updateCustomType(row);
            refreshRowSpecs(row, true);
        }
    }

    function closeSuggestions() {
        deviceSuggestions.hidden = true;
        deviceSuggestions.replaceChildren();
        activeSuggestion = -1;
        deviceSearch.setAttribute('aria-expanded', 'false');
        deviceSearch.removeAttribute('aria-activedescendant');
    }

    function setActiveSuggestion(index) {
        const options = Array.from(deviceSuggestions.children);
        if (!options.length) {
            activeSuggestion = -1;
            return;
        }
        activeSuggestion = (index + options.length) % options.length;
        options.forEach((opt, idx) => {
            const selected = idx === activeSuggestion;
            opt.setAttribute('aria-selected', String(selected));
            if (selected) {
                deviceSearch.setAttribute('aria-activedescendant', opt.id);
                opt.scrollIntoView({ block: 'nearest' });
            }
        });
    }

    function chooseSuggestion(option) {
        const assetId = option.dataset.assetId;
        deviceSearch.value = option.dataset.label || '';
        deviceClear.hidden = deviceSearch.value.trim() === '';
        closeSuggestions();
        clearTimeout(searchTimer);
        if (assetId && Array.from(sourceSelect.options).some(opt => opt.value === assetId)) {
            sourceSelect.value = assetId;
            sourceSelect.dispatchEvent(new Event('change'));
        }
    }

    function showSuggestions(devices) {
        closeSuggestions();
        if (document.activeElement !== deviceSearch || deviceSearch.value.trim() === '') return;
        const limit = devices.slice(0, 12);
        limit.forEach((row, index) => {
            const option = document.createElement('li');
            option.id = `exchangeDeviceSuggestions-${index}`;
            option.dataset.assetId = String(row.id);
            option.dataset.label = row.tag || row.serial || row.model || String(row.id);
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');

            const title = document.createElement('strong');
            title.textContent = option.dataset.label;
            option.append(title);

            const ownerText = [row.holder, row.holder_id ? `(${row.holder_id})` : ''].filter(Boolean).join(' ');
            if (ownerText) {
                const owner = document.createElement('span');
                owner.className = 'asset-search-user';
                owner.textContent = ownerText;
                option.append(owner);
            }

            const detail = document.createElement('span');
            detail.textContent = [row.serial, row.model].filter(v => v && v !== title.textContent).join(' · ');
            if (detail.textContent) {
                option.append(detail);
            }

            option.addEventListener('mousedown', e => {
                e.preventDefault();
                chooseSuggestion(option);
            });
            deviceSuggestions.append(option);
        });
        deviceSuggestions.hidden = limit.length === 0;
        deviceSearch.setAttribute('aria-expanded', String(!deviceSuggestions.hidden));
    }

    async function loadSourceDevices({ openList = false } = {}) {
        invalidate();
        clearSourceDetails();
        message('');
        const catId = categorySelect.value;
        const term = deviceSearch.value.trim();
        deviceClear.hidden = term === '';
        if (!catId) {
            closeSuggestions();
            deviceSearch.disabled = true;
            deviceClear.hidden = true;
            sourceSelect.disabled = true;
            fillSelect(sourceSelect, [], 'Select a category first…', formatDeviceLabel);
            deviceStatus.textContent = '';
            return;
        }
        deviceSearch.disabled = false;
        searchAbort?.abort();
        searchAbort = new AbortController();
        const stamp = ++deviceListRequest;
        deviceStatus.textContent = term ? 'Searching…' : 'Loading devices…';
        try {
            const devices = await request(
                'exchange_devices',
                { category_id: catId, q: term },
                null,
                searchAbort.signal
            );
            if (stamp !== deviceListRequest) return;
            fillSelect(
                sourceSelect,
                devices,
                devices.length ? 'Select source device…' : 'No matching devices found',
                formatDeviceLabel
            );
            sourceSelect.disabled = !devices.length;
            if (term) {
                deviceStatus.textContent = devices.length === 0
                    ? 'No matching devices.'
                    : `${devices.length} matching ${devices.length === 1 ? 'device' : 'devices'}.`;
                if (openList) showSuggestions(devices);
            } else {
                closeSuggestions();
                deviceStatus.textContent = devices.length
                    ? `${devices.length} eligible device(s) found.`
                    : 'No eligible active devices found in this category.';
            }
        } catch (err) {
            if (err.name === 'AbortError' || stamp !== deviceListRequest) return;
            closeSuggestions();
            deviceStatus.textContent = err.message;
            fillSelect(sourceSelect, [], 'Failed to load devices', formatDeviceLabel);
        }
    }

    categorySelect.addEventListener('change', () => {
        clearTimeout(searchTimer);
        closeSuggestions();
        deviceSearch.value = '';
        deviceClear.hidden = true;
        loadSourceDevices();
    });

    deviceSearch.addEventListener('input', () => {
        clearTimeout(searchTimer);
        const term = deviceSearch.value.trim();
        deviceClear.hidden = term === '';
        if (!categorySelect.value) return;
        searchTimer = setTimeout(() => {
            loadSourceDevices({ openList: term !== '' });
        }, 200);
    });

    deviceSearch.addEventListener('focus', () => {
        if (deviceSearch.value.trim() !== '' && deviceSuggestions.children.length) {
            deviceSuggestions.hidden = false;
            deviceSearch.setAttribute('aria-expanded', 'true');
        }
    });

    deviceSearch.addEventListener('keydown', e => {
        const options = Array.from(deviceSuggestions.children);
        if (e.key === 'ArrowDown' && !deviceSuggestions.hidden && options.length) {
            e.preventDefault();
            setActiveSuggestion(activeSuggestion + 1);
        } else if (e.key === 'ArrowUp' && !deviceSuggestions.hidden && options.length) {
            e.preventDefault();
            setActiveSuggestion(activeSuggestion <= 0 ? options.length - 1 : activeSuggestion - 1);
        } else if (e.key === 'Escape') {
            closeSuggestions();
        } else if (e.key === 'Enter') {
            e.preventDefault();
            if (!deviceSuggestions.hidden && activeSuggestion >= 0 && options[activeSuggestion]) {
                chooseSuggestion(options[activeSuggestion]);
            } else if (!deviceSuggestions.hidden && options.length === 1) {
                chooseSuggestion(options[0]);
            } else {
                clearTimeout(searchTimer);
                loadSourceDevices({ openList: deviceSearch.value.trim() !== '' });
            }
        }
    });

    deviceClear.addEventListener('click', () => {
        clearTimeout(searchTimer);
        deviceSearch.value = '';
        deviceClear.hidden = true;
        closeSuggestions();
        loadSourceDevices();
        deviceSearch.focus();
    });

    document.addEventListener('click', e => {
        if (!e.target.closest('.exchange-search-wrap')) {
            closeSuggestions();
        }
    });

    sourceSelect.addEventListener('change', async () => {
        invalidate();
        message('');
        const id = Number(sourceSelect.value || 0);
        if (!id) {
            clearSourceDetails();
            return;
        }
        const stamp = ++sourceDetailRequest;
        deviceStatus.textContent = 'Loading device configuration and installed components…';
        try {
            const detail = await request('exchange_device', { id: String(id) });
            if (stamp !== sourceDetailRequest) return;
            deviceStatus.textContent = '';
            renderSourceDetails(detail);
        } catch (err) {
            if (stamp !== sourceDetailRequest) return;
            deviceStatus.textContent = err.message;
            clearSourceDetails();
        }
    });

    addEventBtn.addEventListener('click', () => addEventRow());

    function collectPayload() {
        const events = Array.from(lines.children).map(row => {
            const field = name => row.querySelector(`[data-field="${name}"]`);
            const eventType = field('event_type').value;
            const cid = Number(field('component_id').value || 0);
            const item = {
                event_type: eventType,
                component_id: cid || null,
                component_type: field('component_type').value,
                component_type_name: field('component_type_name').value.trim(),
                spec_label: field('spec_label').value.trim(),
                brand_model: field('brand_model').value.trim(),
                serial_number: field('serial_number').value.trim(),
                from_after_spec: field('from_after_spec').value.trim(),
                reason: field('reason').value.trim(),
            };
            if (eventType === 'transfer_to_device') {
                item.to_asset_id = Number(field('to_asset_id').value || 0);
                item.to_after_spec = field('to_after_spec').value.trim();
            } else if (eventType === 'old_stock_in') {
                item.condition = field('old_condition').value;
                item.location = field('location').value.trim();
            } else {
                item.condition = field('scrap_condition').value.trim();
            }
            return item;
        });

        return {
            source_asset_id: Number(sourceSelect.value || 0),
            performed_at: byId('exchangeDate').value,
            note: byId('exchangeNote').value.trim(),
            events,
        };
    }

    function buildReviewSideCard(role, badgeText, titleText, subtitleText, rows, specLabel, beforeSpec, afterSpec, variant = '') {
        const side = document.createElement('section');
        side.className = `exchange-review-card exchange-review-${role}` + (variant ? ` exchange-review-${variant}` : '');

        const top = document.createElement('div');
        top.className = 'exchange-review-card-top';
        const badge = document.createElement('span');
        badge.className = `exchange-review-pill exchange-review-pill-${variant || role}`;
        badge.textContent = badgeText;
        top.append(badge);

        const title = document.createElement('h5');
        title.className = 'exchange-review-card-title';
        title.textContent = titleText;
        side.append(top, title);

        if (subtitleText) {
            const sub = document.createElement('p');
            sub.className = 'exchange-review-card-sub';
            sub.textContent = subtitleText;
            side.append(sub);
        }

        if (rows.length) {
            const list = detailList(rows);
            list.className = 'exchange-review-meta';
            side.append(list);
        }

        if (specLabel && afterSpec) {
            const specBox = document.createElement('div');
            specBox.className = 'exchange-review-spec-box';
            const specKey = document.createElement('span');
            specKey.className = 'exchange-review-spec-key';
            specKey.textContent = specLabel;
            const specVal = document.createElement('div');
            specVal.className = 'exchange-review-spec-val';
            const before = document.createElement('span');
            before.className = 'exchange-spec-before';
            before.textContent = beforeSpec || 'Not recorded';
            const arrow = document.createElement('i');
            arrow.className = 'fa-solid fa-arrow-right';
            arrow.setAttribute('aria-hidden', 'true');
            const after = document.createElement('strong');
            after.className = 'exchange-spec-after';
            after.textContent = afterSpec;
            specVal.append(before, arrow, after);
            specBox.append(specKey, specVal);
            side.append(specBox);
        }

        return side;
    }

    function renderPreview(data) {
        previewContent.replaceChildren();

        const metaBar = document.createElement('div');
        metaBar.className = 'exchange-review-bar';
        const metaItems = [
            ['Work date/time (Dhaka)', data.performed_at],
            ['Total events', String(data.events.length)],
        ];
        if (data.note) {
            metaItems.push(['Batch notes', data.note]);
        }
        metaBar.append(detailList(metaItems));
        previewContent.append(metaBar);

        const srcEmp = data.source.employee || {};
        const srcHolder = [srcEmp.holder_label || 'Not recorded', srcEmp.emp_id ? `(${srcEmp.emp_id})` : ''].filter(Boolean).join(' ');

        for (const ev of data.events) {
            const wrapper = document.createElement('article');
            wrapper.className = 'exchange-review-event';

            const head = document.createElement('header');
            head.className = 'exchange-review-event-head';
            const leftHead = document.createElement('div');
            const h4 = document.createElement('h4');
            h4.textContent = ev.component_type_label;
            const code = document.createElement('code');
            code.className = 'exchange-review-code';
            code.textContent = ev.component_code_preview;
            h4.append(' ', code);
            const specLine = document.createElement('p');
            specLine.className = 'exchange-review-event-spec';
            specLine.textContent = [
                ev.spec_label,
                ev.brand_model,
                ev.serial_number ? `S/N: ${ev.serial_number}` : '',
            ].filter(Boolean).join(' · ');
            leftHead.append(h4, specLine);

            const eventBadge = document.createElement('span');
            eventBadge.className = `exchange-badge exchange-badge-${ev.event_type}`;
            eventBadge.textContent = ev.event_label;
            head.append(leftHead, eventBadge);
            wrapper.append(head);

            const flow = document.createElement('div');
            flow.className = 'exchange-review-flow';

            const fromCard = buildReviewSideCard(
                'from',
                'From · Source Device',
                data.source.tag || ('Asset #' + data.source.id),
                [data.source.category, data.source.model].filter(Boolean).join(' · '),
                [
                    ['Holder', srcHolder],
                    ['Hardware serial', data.source.serial || '—'],
                ],
                ev.component_type_label,
                ev.from_before_spec,
                ev.from_after_spec
            );

            const connector = document.createElement('div');
            connector.className = 'exchange-review-connector';
            connector.setAttribute('aria-hidden', 'true');
            const arrowCircle = document.createElement('span');
            arrowCircle.innerHTML = '<i class="fa-solid fa-arrow-right"></i>';
            connector.append(arrowCircle);

            let toCard;
            if (ev.event_type === 'transfer_to_device' && ev.to_target) {
                const toEmp = ev.to_target.employee || {};
                const toHolder = [toEmp.holder_label || 'Not recorded', toEmp.emp_id ? `(${toEmp.emp_id})` : ''].filter(Boolean).join(' ');
                toCard = buildReviewSideCard(
                    'to',
                    'To · Destination Device',
                    ev.to_target.tag || ('Asset #' + ev.to_target.id),
                    [ev.to_target.category, ev.to_target.model].filter(Boolean).join(' · '),
                    [
                        ['Holder', toHolder],
                        ['Hardware serial', ev.to_target.serial || '—'],
                    ],
                    ev.component_type_label,
                    ev.to_before_spec,
                    ev.to_after_spec,
                    'transfer'
                );
            } else if (ev.event_type === 'old_stock_in') {
                toCard = buildReviewSideCard(
                    'to',
                    'To · Old Stock In',
                    'Old Stock In',
                    ev.location || 'IT Store',
                    [
                        ['Condition', ev.condition_label || 'Working'],
                        ['Stock location', ev.location || 'IT Store'],
                    ],
                    '',
                    '',
                    '',
                    'oldstock'
                );
            } else {
                toCard = buildReviewSideCard(
                    'to',
                    'To · Scrap',
                    'Scrap Register',
                    ev.condition_label || 'Faulty / Scrap',
                    [
                        ['Condition', ev.condition_label || 'Faulty / Scrap'],
                        ['Reference', ev.component_code_preview],
                    ],
                    '',
                    '',
                    '',
                    'scrap'
                );
            }

            flow.append(fromCard, connector, toCard);
            wrapper.append(flow);

            if (ev.reason) {
                const reasonFoot = document.createElement('div');
                reasonFoot.className = 'exchange-review-reason';
                const strong = document.createElement('strong');
                strong.textContent = 'Reason / note: ';
                reasonFoot.append(strong, document.createTextNode(ev.reason));
                wrapper.append(reasonFoot);
            }

            previewContent.append(wrapper);
        }
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        message('');
        if (!sourceSelect.value) {
            message('Select a source product category and device first.');
            return;
        }
        const payload = collectPayload();
        const missingDestination = Array.from(lines.children).find((row, index) =>
            payload.events[index].event_type === 'transfer_to_device' && !payload.events[index].to_asset_id);
        if (missingDestination) {
            message('Select a destination device for each transfer.');
            missingDestination.querySelector('[data-field="to_device_search"]').focus();
            return;
        }
        setBusy(previewButton, true);
        try {
            const data = await request('exchange_preview', {}, payload);
            previewData = { payload, token: data.preview_token, requestKey: data.request_key };
            renderPreview(data);
            preview.hidden = false;
            byId('exchangePreviewTitle').focus();
            preview.scrollIntoView({ behavior: 'smooth', block: 'start' });
        } catch (err) {
            message(err.message);
        } finally {
            setBusy(previewButton, false);
        }
    });

    editBtn.addEventListener('click', () => {
        preview.hidden = true;
        previewButton.focus();
    });

    confirmBtn.addEventListener('click', async () => {
        if (!previewData) return;
        message('');
        setBusy(confirmBtn, true);
        try {
            const result = await request('exchange_confirm', {}, {
                ...previewData.payload,
                preview_token: previewData.token,
                request_key: previewData.requestKey,
            });
            if (result.approval_id) {
                location.assign(`inventory_operation_approvals.php?id=${result.approval_id}`);
                return;
            }
            const dest = new URL('asset_upgrades.php', location.href);
            dest.search = new URLSearchParams({
                company: entry.dataset.office,
                exchange_batch: String(result.batch_id),
            });
            location.href = dest.toString();
        } catch (err) {
            message(err.message);
            setBusy(confirmBtn, false);
        }
    });

    // Initialize with one event row
    addEventRow();
})();
