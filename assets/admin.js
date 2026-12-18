(function () {
    'use strict';

    if (typeof OLBPM === 'undefined') return;

    const $ = (selector, root) => (root || document).querySelector(selector);
    const $$ = (selector, root) => Array.from((root || document).querySelectorAll(selector));
    const state = {
        page: 1,
        maxPages: 1,
        total: 0,
        rowCount: 0,
        products: [],
        selected: new Set(),
        dirty: new Map(),
        failed: new Map(),
        timers: new Map(),
        saveQueue: new Set(),
        saveWorker: null,
        preview: null,
        activeJobId: null,
        jobWorker: false,
        searchTimer: null,
        loadRequestId: 0
    };

    function escapeHtml(value) {
        return String(value == null ? '' : value).replace(/[&<>"']/g, function (char) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[char];
        });
    }

    function post(action, payload) {
        const form = new URLSearchParams();
        form.set('action', 'olbpm_' + action);
        form.set('nonce', OLBPM.nonce);
        Object.keys(payload || {}).forEach(function (key) {
            const value = payload[key];
            form.set(key, value !== null && typeof value === 'object' ? JSON.stringify(value) : String(value == null ? '' : value));
        });
        return fetch(OLBPM.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: form.toString()
        }).then(function (response) {
            return response.json().catch(function () { throw new Error('Sunucudan okunabilir bir yanıt alınamadı.'); });
        }).then(function (json) {
            if (!json || !json.success) {
                const message = json && json.data && json.data.message ? json.data.message : 'İstek tamamlanamadı.';
                throw new Error(message);
            }
            return json.data || {};
        });
    }

    function showToast(message, type) {
        window.OUI.toast(message, type);
    }

    function setSaveStatus(message, type) {
        const element = $('#olbpm-save-status');
        if (!element) return;
        element.textContent = message || '';
        element.className = 'oui-status' + (type ? ' is-' + type : '');
    }

    function getRow(id) {
        return $('[data-row-id="' + String(Number(id)) + '"]');
    }

    function readRow(id) {
        const row = getRow(id);
        if (!row) return null;
        const regular = $('[data-field="regular_price"]', row);
        const sale = $('[data-field="sale_price"]', row);
        if (!regular || !sale) return null;
        return { id: Number(id), regular_price: regular.value.trim(), sale_price: sale.value.trim() };
    }

    function setRowStatus(id, text, type, detail) {
        const row = getRow(id);
        if (!row) return;
        const status = $('[data-row-status]', row);
        if (!status) return;
        status.textContent = text;
        status.className = 'oui-status olbpm-row-status' + (type ? ' is-' + type : '');
        status.title = detail || '';
    }

    function visibleSelectionCount() {
        return state.selected.size;
    }

    function updateSelectionLabels() {
        const scope = $('#olbpm-scope');
        if (scope) {
            const option = scope.querySelector('option[value="selected"]');
            if (option) option.textContent = 'Seçili fiyat satırları (' + visibleSelectionCount() + ')';
        }
        const selectAll = $('#olbpm-select-all');
        if (selectAll) {
            const ids = state.products.map(function (p) { return String(p.id); });
            const picked = ids.filter(function (id) { return state.selected.has(id); }).length;
            selectAll.checked = ids.length > 0 && picked === ids.length;
            selectAll.indeterminate = picked > 0 && picked < ids.length;
        }
    }

    function renderRows() {
        const tbody = $('#olbpm-product-rows');
        if (!tbody) return;
        if (!state.products.length) {
            tbody.innerHTML = '<tr><td colspan="5" class="oui-table-msg">' + escapeHtml(OLBPM.strings.noProducts) + '</td></tr>';
            updateSelectionLabels();
            return;
        }
        tbody.innerHTML = state.products.map(function (product) {
            const id = String(product.id);
            const selected = state.selected.has(id) ? ' checked' : '';
            const displayName = product.variation ? product.name + ' — ' + product.variation : product.name;
            const editLink = product.edit_url ? '<a class="olbpm-product-name" href="' + escapeHtml(product.edit_url) + '" target="_blank" rel="noopener noreferrer">' + escapeHtml(product.name) + '</a>' : '<span class="olbpm-product-name">' + escapeHtml(product.name) + '</span>';
            const variation = product.variation ? '<span class="olbpm-product-meta olbpm-variation-label">Varyasyon: ' + escapeHtml(product.variation) + ' · Ana ürün ID: ' + escapeHtml(product.parent_id) + '</span>' : '';
            const sku = product.sku ? '<span class="olbpm-product-meta">SKU: ' + escapeHtml(product.sku) + '</span>' : '';
            const currentStatus = state.dirty.has(id) ? '<span class="oui-status olbpm-row-status is-pending" data-row-status>Kaydedilmemiş değişiklik</span>' : '<span class="oui-status olbpm-row-status" data-row-status>—</span>';
            return '<tr data-row-id="' + escapeHtml(id) + '">' +
                '<td class="olbpm-check-column"><input type="checkbox" class="olbpm-product-checkbox" data-product-id="' + escapeHtml(id) + '" aria-label="' + escapeHtml(displayName) + ' fiyat satırını seç"' + selected + '></td>' +
                '<td class="olbpm-name-cell"><div class="olbpm-product-title">' + editLink + '</div>' + variation + '<span class="olbpm-product-meta">Fiyat satırı ID: ' + escapeHtml(id) + '</span>' + sku + '</td>' +
                '<td class="olbpm-price-cell"><label class="screen-reader-text" for="olbpm-regular-' + escapeHtml(id) + '">Normal fiyat: ' + escapeHtml(product.name) + '</label><input id="olbpm-regular-' + escapeHtml(id) + '" type="text" inputmode="decimal" autocomplete="off" class="olbpm-price-input" data-field="regular_price" value="' + escapeHtml(product.regular_price) + '" aria-label="' + escapeHtml(product.name) + ' normal fiyat"></td>' +
                '<td class="olbpm-price-cell"><label class="screen-reader-text" for="olbpm-sale-' + escapeHtml(id) + '">İndirimli fiyat: ' + escapeHtml(product.name) + '</label><input id="olbpm-sale-' + escapeHtml(id) + '" type="text" inputmode="decimal" autocomplete="off" class="olbpm-price-input" data-field="sale_price" value="' + escapeHtml(product.sale_price) + '" aria-label="' + escapeHtml(product.name) + ' indirimli fiyat" placeholder="—"></td>' +
                '<td class="olbpm-row-status-cell">' + currentStatus + '</td>' +
                '</tr>';
        }).join('');
        updateSelectionLabels();
    }

    async function loadProducts(options) {
        options = options || {};
        const requestId = ++state.loadRequestId;
        if (state.dirty.size && !options.skipSave) {
            await saveAll();
            if (requestId !== state.loadRequestId) return;
            if (state.dirty.size) {
                showToast('Kaydedilemeyen değişiklikler var. Lütfen hata gösterilen fiyatları düzeltin veya yeniden deneyin.', 'error');
                return;
            }
        }
        const requestedPage = options.page || state.page;
        const tbody = $('#olbpm-product-rows');
        if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="oui-table-msg">' + escapeHtml(OLBPM.strings.loading) + '</td></tr>';
        const count = $('#olbpm-product-count');
        if (count) count.textContent = OLBPM.strings.loading;
        try {
            const response = await post('get_products', {
                page: requestedPage,
                category: $('#olbpm-list-category').value || 'all',
                search: $('#olbpm-search').value || ''
            });
            if (requestId !== state.loadRequestId) return;
            state.products = response.products || [];
            state.total = Number(response.total || 0);
            state.rowCount = Number(response.rowCount || state.products.length);
            state.maxPages = Math.max(1, Number(response.maxPages || 1));
            state.page = Number(response.page || 1);
            // Checkboxes are scoped to the visible page; changing filters clears old selection.
            state.selected.clear();
            renderRows();
            if (count) count.textContent = state.total.toLocaleString('tr-TR') + ' ana ürün · ' + state.rowCount.toLocaleString('tr-TR') + ' fiyat satırı';
            const summary = $('#olbpm-page-summary');
            if (summary) {
                const from = state.total ? ((state.page - 1) * OLBPM.pageSize) + 1 : 0;
                const to = Math.min(state.page * OLBPM.pageSize, state.total);
                summary.textContent = from + '–' + to + ' / ' + state.total.toLocaleString('tr-TR') + ' ana ürün · Bu sayfada ' + state.rowCount.toLocaleString('tr-TR') + ' fiyat satırı gösteriliyor; varyasyonlar ayrı satırlardır.';
            }
            const pageNumber = $('#olbpm-page-number');
            if (pageNumber) pageNumber.textContent = state.page + ' / ' + state.maxPages;
            const prev = $('#olbpm-prev-page');
            const next = $('#olbpm-next-page');
            if (prev) prev.disabled = state.page <= 1;
            if (next) next.disabled = state.page >= state.maxPages;
            updateSelectionLabels();
        } catch (error) {
            if (requestId !== state.loadRequestId) return;
            if (tbody) tbody.innerHTML = '<tr><td colspan="5" class="oui-table-msg oui-text-err">' + escapeHtml(error.message) + '</td></tr>';
            if (count) count.textContent = '—';
            showToast(error.message, 'error');
        }
    }

    function markDirty(id) {
        const rowValue = readRow(id);
        if (!rowValue) return;
        const key = String(id);
        state.dirty.set(key, rowValue);
        state.failed.delete(key);
        setRowStatus(id, OLBPM.strings.pending, 'pending');
        setSaveStatus('Kaydedilmemiş değişiklikler var', 'pending');
        window.clearTimeout(state.timers.get(key));
        state.timers.set(key, window.setTimeout(function () {
            state.saveQueue.add(key);
            runSaveQueue();
        }, 900));
    }

    function enqueueDirtyRows() {
        state.dirty.forEach(function (value, id) {
            window.clearTimeout(state.timers.get(id));
            state.saveQueue.add(String(id));
        });
    }

    function saveAll() {
        enqueueDirtyRows();
        return runSaveQueue();
    }

    function runSaveQueue() {
        if (state.saveWorker) return state.saveWorker;
        state.saveWorker = (async function () {
            while (state.saveQueue.size) {
                const ids = Array.from(state.saveQueue).slice(0, 100);
                ids.forEach(function (id) { state.saveQueue.delete(id); });
                const snapshots = [];
                ids.forEach(function (id) {
                    const current = readRow(id);
                    const dirty = state.dirty.get(id);
                    if (current && dirty) snapshots.push({ id: Number(id), regular_price: current.regular_price, sale_price: current.sale_price });
                });
                if (!snapshots.length) continue;
                snapshots.forEach(function (item) { setRowStatus(item.id, OLBPM.strings.saving, 'saving'); });
                setSaveStatus(OLBPM.strings.saving, 'saving');
                try {
                    const response = await post('save_rows', { changes: snapshots });
                    const resultMap = new Map((response.results || []).map(function (result) { return [String(result.id), result]; }));
                    snapshots.forEach(function (snapshot) {
                        const key = String(snapshot.id);
                        const result = resultMap.get(key);
                        const current = readRow(key);
                        if (!result || !result.success) {
                            const message = result && result.message ? result.message : OLBPM.strings.saveFailed;
                            state.failed.set(key, message);
                            setRowStatus(key, OLBPM.strings.saveFailed, 'error', message);
                            return;
                        }
                        if (current && current.regular_price === snapshot.regular_price && current.sale_price === snapshot.sale_price) {
                            state.dirty.delete(key);
                            state.failed.delete(key);
                            if (current.regular_price !== String(result.regular_price == null ? '' : result.regular_price)) {
                                $('[data-field="regular_price"]', getRow(key)).value = result.regular_price == null ? '' : result.regular_price;
                            }
                            if (current.sale_price !== String(result.sale_price == null ? '' : result.sale_price)) {
                                $('[data-field="sale_price"]', getRow(key)).value = result.sale_price == null ? '' : result.sale_price;
                            }
                            setRowStatus(key, OLBPM.strings.saved, 'saved');
                        } else {
                            // The user edited this row while a save was in flight. Keep the newer value dirty.
                            state.dirty.set(key, current || state.dirty.get(key));
                            state.saveQueue.add(key);
                        }
                    });
                    if (state.dirty.size && state.failed.size === 0) {
                        setSaveStatus('Yeni değişiklikler bekliyor', 'pending');
                    } else if (state.failed.size) {
                        setSaveStatus(state.failed.size + ' fiyat satırında kayıt hatası', 'error');
                    } else {
                        setSaveStatus('Tüm değişiklikler kaydedildi', 'saved');
                    }
                } catch (error) {
                    snapshots.forEach(function (snapshot) {
                        const key = String(snapshot.id);
                        state.failed.set(key, error.message);
                        setRowStatus(key, OLBPM.strings.saveFailed, 'error', error.message);
                    });
                    setSaveStatus('Kayıt başarısız', 'error');
                    showToast(error.message, 'error');
                    // Do not loop endlessly on a server/network failure. A button click or edit retries.
                    state.saveQueue.clear();
                    break;
                }
            }
            return { pending: state.dirty.size, failed: state.failed.size };
        })().finally(function () {
            state.saveWorker = null;
            if (state.saveQueue.size) runSaveQueue();
        });
        return state.saveWorker;
    }

    function currency(value) {
        if (value === null || value === undefined || value === '') return '—';
        const number = Number(String(value).replace(',', '.'));
        if (!Number.isFinite(number)) return String(value);
        return number.toLocaleString('tr-TR', { minimumFractionDigits: 0, maximumFractionDigits: Math.max(0, Number(OLBPM.priceDecimals || 2)) }) + ' ' + OLBPM.currencySymbol;
    }

    function getBulkPayload() {
        return {
            scope: $('#olbpm-scope').value,
            category: $('#olbpm-scope').value === 'category' ? $('#olbpm-bulk-category').value : '',
            operation: $('#olbpm-operation').value,
            rate: $('#olbpm-operation').value === 'clear_sale' ? '' : $('#olbpm-rate').value.trim(),
            selected_ids: Array.from(state.selected).map(Number)
        };
    }

    function operationLabel(operation) {
        return ({
            discount: 'İndirimli fiyatı yüzdeye göre yeniden hesapla',
            additional_discount: 'Mevcut indirimli fiyata ek indirim uygula',
            increase_regular: 'Normal fiyatı yüzde artır',
            decrease_regular: 'Normal fiyatı yüzde düşür',
            clear_sale: 'İndirimli fiyatları temizle'
        })[operation] || operation;
    }

    function scopeLabel(payload) {
        if (payload.scope === 'all') return 'Tüm yayınlanmış ürün ve varyasyonlar';
        if (payload.scope === 'selected') return 'Seçili fiyat satırları (' + payload.selected_ids.length + ')';
        const select = $('#olbpm-bulk-category');
        return 'Kategori: ' + (select && select.selectedOptions[0] ? select.selectedOptions[0].textContent : payload.category);
    }

    function invalidatePreview() {
        const preview = $('#olbpm-preview-panel');
        if (preview) preview.hidden = true;
        state.preview = null;
    }

    function updateRateVisibility() {
        const operation = $('#olbpm-operation').value;
        const isClear = operation === 'clear_sale';
        const wrapper = $('.olbpm-rate-wrap');
        const rateInput = $('#olbpm-rate');
        if (wrapper) wrapper.hidden = isClear;
        if (rateInput) {
            // Keep the input guidance consistent with the server-side limits.
            rateInput.max = ['discount', 'additional_discount', 'decrease_regular'].includes(operation) ? '99.99' : '1000';
        }
        invalidatePreview();
    }

    function updateScopeVisibility() {
        const isCategory = $('#olbpm-scope').value === 'category';
        const wrapper = $('.olbpm-category-scope');
        if (wrapper) wrapper.hidden = !isCategory;
        invalidatePreview();
    }

    function renderPreview(data, payload) {
        const panel = $('#olbpm-preview-panel');
        if (!panel) return;
        state.preview = { data: data, payload: payload };
        const sampleRows = (data.samples || []).map(function (sample) {
            return '<tr><td><strong>' + escapeHtml(sample.name) + '</strong><small>ID: ' + escapeHtml(sample.id) + '</small></td>' +
                '<td>' + currency(sample.old_regular) + '</td><td>' + currency(sample.old_sale) + '</td>' +
                '<td>' + (sample.error ? '<span class="oui-text-err">' + escapeHtml(sample.error) + '</span>' : currency(sample.new_regular)) + '</td>' +
                '<td>' + (sample.error ? '—' : currency(sample.new_sale)) + '</td></tr>';
        }).join('');
        const errorCount = (data.samples || []).filter(function (sample) { return !!sample.error; }).length;
        panel.innerHTML = '<div class="oui-sub__head"><div><strong>İşlem ön izlemesi</strong><p>' + escapeHtml(scopeLabel(payload)) + ' · ' + escapeHtml(operationLabel(payload.operation)) + (payload.rate ? ' · %' + escapeHtml(payload.rate) : '') + '</p></div><span class="oui-badge oui-badge--neon">' + Number(data.total).toLocaleString('tr-TR') + ' fiyat satırı</span></div>' +
            '<p class="olbpm-preview-note">Her istekte en fazla ' + escapeHtml(data.batchSize) + ' fiyat satırı işlenecek. Varyasyonlar ayrı fiyat satırı olarak hesaplanır. PHP zaman aşımı veya bağlantı hatasında işlem kontrol noktasıyla devam ettirilebilir. Aşağıda örnek fiyat satırları gösterilir.</p>' +
            '<div class="oui-table-wrap"><table class="oui-table olbpm-preview-table"><thead><tr><th>Ürün</th><th>Eski normal</th><th>Eski indirimli</th><th>Yeni normal</th><th>Yeni indirimli</th></tr></thead><tbody>' + (sampleRows || '<tr><td colspan="5">Örnek ürün gösterilemiyor.</td></tr>') + '</tbody></table></div>' +
            (errorCount ? '<p class="oui-text-err">Örneklenen ürünlerin ' + errorCount + ' tanesi şu an hesaplanamıyor. Bu ürünler işlem sırasında hata listesine alınır.</p>' : '') +
            '<div class="olbpm-preview-actions"><button type="button" class="oui-btn" id="olbpm-cancel-preview">İptal</button><button type="button" class="oui-btn oui-btn--primary" id="olbpm-start-job">' + window.OUI.icon('play') + 'İşlemi başlat</button></div>';
        panel.hidden = false;
        $('#olbpm-cancel-preview').addEventListener('click', function () { panel.hidden = true; state.preview = null; });
        $('#olbpm-start-job').addEventListener('click', startBulkJob);
    }

    async function previewBulk() {
        if (state.dirty.size) {
            const outcome = await saveAll();
            if (outcome.pending || outcome.failed) {
                showToast('Toplu işlemden önce fiyat satırlarındaki kaydedilmemiş değişiklikleri düzeltin.', 'error');
                return;
            }
        }
        const payload = getBulkPayload();
        if (payload.scope === 'selected' && !payload.selected_ids.length) {
            showToast('Önce ürün tablosundan bir veya daha fazla fiyat satırı seçin.', 'error');
            return;
        }
        if (payload.operation !== 'clear_sale' && !payload.rate) {
            showToast('Lütfen toplu işlem için bir oran girin. Varsayılan oran bulunmaz.', 'error');
            $('#olbpm-rate').focus();
            return;
        }
        const button = $('#olbpm-preview-bulk');
        button.disabled = true;
        button.textContent = 'Ön izleme hazırlanıyor…';
        try {
            const data = await post('preview_bulk', payload);
            renderPreview(data, payload);
        } catch (error) {
            showToast(error.message, 'error');
        } finally {
            button.disabled = false;
            button.innerHTML = window.OUI.icon('search') + 'İşlemi ön izle';
        }
    }

    function renderJob(job, options) {
        options = options || {};
        const panel = $('#olbpm-job-panel');
        if (!panel || !job || !job.exists) {
            if (panel) panel.hidden = true;
            return;
        }
        state.activeJobId = job.id || null;
        const total = Number(job.total || 0);
        const processed = Number(job.processed || 0);
        const percent = total ? Math.min(100, Math.round(processed / total * 100)) : 0;
        const runningInBrowser = state.jobWorker && options.worker;
        panel.classList.toggle('is-running', !!runningInBrowser && job.status !== 'complete');
        let actions = '';
        if (job.status !== 'complete' && !runningInBrowser) {
            actions += '<button type="button" class="oui-btn oui-btn--primary" id="olbpm-resume-job">' + window.OUI.icon('play') + 'Devam et</button>';
        }
        if (job.status === 'complete' && Number(job.errorsCount || 0) > 0 && !runningInBrowser) {
            actions += '<button type="button" class="oui-btn" id="olbpm-retry-job">' + window.OUI.icon('refresh-cw') + 'Başarısız fiyat satırlarını yeniden dene</button>'; 
        }
        const errorRows = (job.errors || []).map(function (error) {
            return '<li><strong>' + escapeHtml(error.name || ('Fiyat satırı #' + error.id)) + '</strong> <span>ID: ' + escapeHtml(error.id) + '</span><p>' + escapeHtml(error.message || '') + '</p></li>';
        }).join('');
        const statusText = job.status === 'complete' ? 'İşlem tamamlandı' : (runningInBrowser ? 'İşlem devam ediyor…' : 'İşlem bekliyor veya durdu');
        panel.innerHTML = '<div class="oui-sub__head"><div><strong>' + escapeHtml(statusText) + '</strong><p>' + escapeHtml(operationLabel(job.operation)) + (job.rate ? ' · %' + escapeHtml(job.rate) : '') + '</p></div><span class="oui-badge oui-badge--neon">' + processed.toLocaleString('tr-TR') + ' / ' + total.toLocaleString('tr-TR') + '</span></div>' +
            '<div class="oui-progress" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="' + percent + '"><span style="width:' + percent + '%"></span></div>' +
            '<div class="olbpm-job-stats"><span>Başarılı: <strong>' + Number(job.succeeded || 0).toLocaleString('tr-TR') + '</strong></span><span>Hata: <strong>' + Number(job.errorsCount || 0).toLocaleString('tr-TR') + '</strong></span><span>Grup boyutu: <strong>' + Number(job.batchSize || 25) + '</strong></span></div>' +
            (job.status === 'complete' ? '<p class="olbpm-job-finished">İşlenen ' + processed.toLocaleString('tr-TR') + ' fiyat satırının ' + Number(job.succeeded || 0).toLocaleString('tr-TR') + ' tanesi kaydedildi. Başarısız satırlar varsa ayrıntıları aşağıda görebilirsiniz.</p>' : '<p class="olbpm-preview-note">Bir istek kesilirse sayfayı yenileyip “Devam et” düğmesiyle kaldığınız noktadan ilerleyebilirsiniz. Hedef fiyatlar her grup için kontrol noktasına yazılır.</p>') +
            (errorRows ? '<details class="oui-details olbpm-error-list"><summary>Başarısız fiyat satırları (son ' + (job.errors || []).length + ' kayıt)</summary><ul>' + errorRows + '</ul></details>' : '') +
            (actions ? '<div class="olbpm-job-actions">' + actions + '</div>' : '');
        panel.hidden = false;
        const resume = $('#olbpm-resume-job');
        if (resume) resume.addEventListener('click', function () { runBulkJob(job.id); });
        const retry = $('#olbpm-retry-job');
        if (retry) retry.addEventListener('click', retryFailed);
    }

    async function startBulkJob() {
        if (!state.preview) return;
        const payload = state.preview.payload;
        const previewData = state.preview.data;
        const approved = await window.OUI.confirm({
            title: 'Toplu işlem başlatılsın mı?',
            text: Number(previewData.total).toLocaleString('tr-TR') + ' fiyat satırı için “' + operationLabel(payload.operation) + '” uygulanacak. İşlem doğrudan WooCommerce fiyatlarını değiştirir.',
            confirmText: 'İşlemi başlat',
            danger: true
        });
        if (!approved) return;
        const startButton = $('#olbpm-start-job');
        if (startButton) { startButton.disabled = true; startButton.textContent = 'İşlem hazırlanıyor…'; }
        try {
            const response = await post('start_bulk', payload);
            state.preview = null;
            $('#olbpm-preview-panel').hidden = true;
            renderJob(response.job, { worker: false });
            await runBulkJob(response.job.id);
        } catch (error) {
            showToast(error.message, 'error');
            if (startButton) { startButton.disabled = false; startButton.innerHTML = window.OUI.icon('play') + 'İşlemi başlat'; }
        }
    }

    async function runBulkJob(jobId) {
        if (state.jobWorker) return;
        if (state.dirty.size) {
            const result = await saveAll();
            if (result.pending || result.failed) {
                showToast('Önce fiyat satırlarındaki bekleyen kayıt hatalarını düzeltin.', 'error');
                return;
            }
        }
        state.jobWorker = true;
        state.activeJobId = jobId;
        const panel = $('#olbpm-job-panel');
        if (panel) panel.hidden = false;
        try {
            while (state.jobWorker) {
                const response = await post('bulk_step', { job_id: jobId });
                renderJob(response.job, { worker: true });
                if (response.finished || (response.job && response.job.status === 'complete')) {
                    state.jobWorker = false;
                    renderJob(response.job, { worker: false });
                    showToast(OLBPM.strings.jobDone, 'success');
                    await loadProducts({ skipSave: true, page: state.page });
                    break;
                }
            }
        } catch (error) {
            state.jobWorker = false;
            try {
                const response = await post('get_job', {});
                renderJob(response.job, { worker: false });
            } catch (ignored) { /* Keep the visible last progress state. */ }
            showToast(OLBPM.strings.jobPaused + ' ' + error.message, 'error');
        }
    }

    async function retryFailed() {
        const jobId = state.activeJobId;
        if (!jobId) return;
        const button = $('#olbpm-retry-job');
        if (button) button.disabled = true;
        try {
            const response = await post('retry_failed', { job_id: jobId });
            renderJob(response.job, { worker: false });
            await runBulkJob(response.job.id);
        } catch (error) {
            showToast(error.message, 'error');
            if (button) button.disabled = false;
        }
    }

    async function restoreJob() {
        try {
            const response = await post('get_job', {});
            if (response.job && response.job.exists && response.job.status !== 'complete') {
                renderJob(response.job, { worker: false });
                showToast('Devam eden veya duraklatılmış bir toplu işlem bulundu.', 'info');
            }
        } catch (error) {
            // Product editing should still work if retrieving old job metadata fails.
        }
    }

    function bindEvents() {
        const rows = $('#olbpm-product-rows');
        rows.addEventListener('input', function (event) {
            const field = event.target.closest('[data-field]');
            const row = event.target.closest('[data-row-id]');
            if (field && row) markDirty(row.getAttribute('data-row-id'));
        });
        rows.addEventListener('change', function (event) {
            const checkbox = event.target.closest('.olbpm-product-checkbox');
            if (!checkbox) return;
            const id = String(checkbox.getAttribute('data-product-id'));
            if (checkbox.checked) {
                if (state.selected.size >= (OLBPM.maxSelectedTargets || 1000) && !state.selected.has(id)) {
                    checkbox.checked = false;
                    showToast('Tek işlemde en fazla 1000 fiyat satırı seçebilirsiniz. Daha büyük işlemler için kategori veya tüm katalog kapsamını kullanın.', 'error');
                    return;
                }
                state.selected.add(id);
            } else {
                state.selected.delete(id);
            }
            updateSelectionLabels();
            invalidatePreview();
        });
        $$('.olbpm-save-all').forEach(function (button) {
            button.addEventListener('click', async function () {
                const result = await saveAll();
                if (!result.pending && !result.failed) showToast('Tüm bekleyen fiyat değişiklikleri kaydedildi.', 'success');
                else if (result.failed) showToast(result.failed + ' fiyat satırında hata var. Satır durumundaki açıklamayı kontrol edin.', 'error');
            });
        });
        $('#olbpm-prev-page').addEventListener('click', async function () {
            if (state.page > 1) { await loadProducts({ page: state.page - 1 }); }
        });
        $('#olbpm-next-page').addEventListener('click', async function () {
            if (state.page < state.maxPages) { await loadProducts({ page: state.page + 1 }); }
        });
        $('#olbpm-list-category').addEventListener('change', function () { state.selected.clear(); invalidatePreview(); loadProducts({ page: 1 }); });
        $('#olbpm-search').addEventListener('input', function () {
            // Invalidate any in-flight response immediately, not after the debounce.
            // Otherwise an older query can overwrite the latest results while the user is typing.
            state.loadRequestId += 1;
            window.clearTimeout(state.searchTimer);
            state.searchTimer = window.setTimeout(function () {
                state.selected.clear();
                invalidatePreview();
                loadProducts({ page: 1 });
            }, 350);
        });
        $('#olbpm-select-page').addEventListener('click', function () {
            const pageIds = state.products.map(function (product) { return String(product.id); });
            if (pageIds.length > (OLBPM.maxSelectedTargets || 1000)) {
                showToast('Bu sayfada 1000’den fazla fiyat satırı var. Daha dar bir kategori veya ürün aramasıyla seçim yapın; tüm katalog için toplu işlem kapsamını kullanabilirsiniz.', 'error');
                return;
            }
            state.selected = new Set(pageIds);
            renderRows();
            invalidatePreview();
        });
        $('#olbpm-select-all').addEventListener('change', function (event) {
            if (event.target.checked) {
                const pageIds = state.products.map(function (product) { return String(product.id); });
                if (pageIds.length > (OLBPM.maxSelectedTargets || 1000)) {
                    event.target.checked = false;
                    showToast('Bu sayfada 1000’den fazla fiyat satırı var. Daha dar bir kategori veya ürün aramasıyla seçim yapın.', 'error');
                    return;
                }
                state.selected = new Set(pageIds);
            } else {
                state.selected.clear();
            }
            renderRows();
            invalidatePreview();
        });
        $('#olbpm-scope').addEventListener('change', updateScopeVisibility);
        $('#olbpm-operation').addEventListener('change', updateRateVisibility);
        $('#olbpm-bulk-category').addEventListener('change', invalidatePreview);
        $('#olbpm-rate').addEventListener('input', invalidatePreview);
        $('#olbpm-preview-bulk').addEventListener('click', previewBulk);
    }

    async function init() {
        bindEvents();
        updateScopeVisibility();
        updateRateVisibility();
        await loadProducts({ page: 1, skipSave: true });
        await restoreJob();
    }

    document.addEventListener('DOMContentLoaded', init);
})();
