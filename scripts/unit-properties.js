/**
 * ServicePlan-BRA - Heavy Equipment Properties & Diagnostics Inspector
 * Module: scripts/unit-properties.js (Unified Single-View Spec Sheet Layout)
 */

(function () {
    'use strict';

    let currentPropUnitId = null;
    let currentPropPayload = null;
    let previousViewName = 'dashboard';
    let propMapInstance = null;
    let incidentDetailTrigger = null;
    const NO_DATA = 'N/A';

    function configureFieldActions(asset = null) {
        const qr = document.getElementById('propPrintQr');
        const status = document.getElementById('propReportStatus');
        if (qr) {
            qr.disabled = !asset?.asset_id;
            qr.onclick = asset?.asset_id ? () => printQrLabel(asset) : null;
        }
        if (!status) return;
        const permissions = window.FleetAuth?.user?.permissions || [];
        status.hidden = !asset?.asset_id || !permissions.some(key => key === '*' || key === 'assets.write');
        status.onclick = status.hidden ? null : () => window.openIntegratedStatusUpdate?.(asset.asset_id);
    }

    async function loadUnitAvailability(assetId) {
        const field = document.getElementById('propUnitPa');
        const vitalField = document.getElementById('propVitalHealth');
        const vitalSub = document.getElementById('propVitalPaSub');
        if (field) {
            field.textContent = NO_DATA;
            field.removeAttribute('title');
        }
        if (vitalField) {
            vitalField.textContent = 'Memuat...';
            vitalField.style.color = '#64748b';
        }
        try {
            const params = new URLSearchParams({ asset_id: assetId, period: 'all' });
            const response = await fetch('api/kpi.php?' + params, { cache: 'no-store' });
            if (!response.ok) return;
            const unit = (await response.json()).data?.unitBreakdown?.find(row => row.assetId === assetId);
            const value = unit?.kpis?.physicalAvailability?.value;
            if (currentPropUnitId !== assetId) return;
            if (!(unit?.variables?.T > 0) || !Number.isFinite(value)) {
                if (vitalField) {
                    vitalField.textContent = NO_DATA;
                    vitalField.style.color = '#64748b';
                }
                if (vitalSub) vitalSub.textContent = 'Belum ada data jam terjadwal';
                return;
            }
            const formatted = value.toLocaleString('id-ID', { maximumFractionDigits: 2 }) + '%';
            if (field) {
                field.textContent = formatted;
                field.title = 'Kumulatif Semua Periode';
            }
            if (vitalField) {
                vitalField.textContent = formatted;
                vitalField.style.color = value >= 90 ? '#16a34a' : '#dc2626';
            }
            if (vitalSub) {
                vitalSub.textContent = `Target ≥ 90% · T: ${Number(unit.variables.T || 0).toLocaleString('id-ID')}j`;
            }
        } catch (_) {
            if (vitalField) vitalField.textContent = NO_DATA;
        }
    }

    function printQrLabel(asset) {
        if (typeof window.QRCode !== 'function') {
            alert('Pustaka QR belum dimuat. Muat ulang halaman dan coba kembali.');
            return;
        }
        const url = new URL('dashboard.php', window.location.href);
        url.hash = 'unit-properties?id=' + encodeURIComponent(asset.asset_id);
        const printWindow = window.open('about:blank', '_blank', 'width=480,height=500');
        if (!printWindow) {
            alert('Izinkan jendela pop-up untuk mencetak label QR.');
            return;
        }
        const doc = printWindow.document;
        doc.title = 'Label QR · ' + asset.asset_id;
        const style = doc.createElement('style');
        style.textContent = 'body{margin:18px;font:15px system-ui;text-align:center;color:#111} main{display:inline-grid;justify-items:center;gap:8px;padding:16px;border:1px solid #222} .qr{padding:16px;background:#fff} p{margin:0;overflow-wrap:anywhere} small{display:block;margin:12px} @media print{button,small{display:none}}';
        doc.head.append(style);
        const label = doc.createElement('main');
        const code = doc.createElement('div');
        code.className = 'qr';
        const title = doc.createElement('strong');
        title.textContent = asset.asset_id;
        const model = doc.createElement('p');
        model.textContent = displayData(asset.make_model);
        label.append(code, title, model);
        doc.body.append(label);
        try {
            new window.QRCode(code, { text: url.href, width: 200, height: 200, correctLevel: window.QRCode.CorrectLevel.M });
        } catch (error) {
            printWindow.close();
            alert('Label QR tidak dapat dibuat.');
            return;
        }
        const hint = doc.createElement('small');
        hint.textContent = ['localhost', '127.0.0.1', '[::1]'].includes(url.hostname)
            ? 'Label uji localhost. Untuk memindai dari HP, buat label dari alamat server yang dapat dijangkau HP.'
            : url.href;
        const button = doc.createElement('button');
        button.textContent = 'Cetak label';
        button.onclick = () => { printWindow.focus(); printWindow.print(); };
        doc.body.append(hint, button);
    }

    function batchPrintQrLabels(assetsInput) {
        if (typeof window.QRCode !== 'function') {
            alert('Pustaka QR belum dimuat. Muat ulang halaman dan coba kembali.');
            return;
        }
        const source = Array.isArray(assetsInput) ? assetsInput : [];
        const unique = [];
        const seen = new Set();
        source.forEach(item => {
            const assetId = String(item?.asset_id || item?.id || '').trim();
            if (!assetId || seen.has(assetId)) return;
            seen.add(assetId);
            unique.push({
                asset_id: assetId,
                hull_number: item?.hull_number || item?.hullNumber || '',
                make_model: item?.make_model || item?.model || item?.category || '',
                license_plate: item?.license_plate || item?.plateNumber || '',
                project_name: item?.project_name || item?.project || ''
            });
        });
        if (!unique.length) {
            alert('Tidak ada unit pada daftar/filter aktif untuk dicetak label QR.');
            return;
        }
        const maxBatch = 120;
        const list = unique.slice(0, maxBatch);
        const printWindow = window.open('about:blank', '_blank', 'width=960,height=760');
        if (!printWindow) {
            alert('Izinkan jendela pop-up untuk mencetak label QR massal.');
            return;
        }
        const doc = printWindow.document;
        const activeProj = typeof window.getActiveProjectFilter === 'function' ? window.getActiveProjectFilter() : '';
        doc.title = `Label QR Massal (${list.length} Unit)${activeProj ? ' · ' + activeProj : ''}`;
        const style = doc.createElement('style');
        style.textContent = `
            *{box-sizing:border-box}
            body{margin:16px;font:13px/1.35 system-ui,-apple-system,sans-serif;color:#0f172a;background:#fff}
            .toolbar{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;padding-bottom:10px;border-bottom:1px solid #cbd5e1;flex-wrap:wrap}
            .toolbar button{background:#0f766e;color:#fff;border:0;border-radius:6px;padding:8px 14px;font-weight:700;cursor:pointer}
            .grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px}
            .card{border:1.5px solid #1e293b;border-radius:8px;padding:12px 10px;display:flex;flex-direction:column;align-items:center;text-align:center;gap:5px;break-inside:avoid;page-break-inside:avoid}
            .qr{padding:6px;background:#fff}
            .id{font-weight:800;font-size:14px;letter-spacing:.2px}
            .meta{font-size:11px;color:#334155;overflow-wrap:anywhere}
            .proj{font-size:10px;font-weight:700;color:#0f766e;background:#f0fdfa;border:1px solid #99f6e4;border-radius:999px;padding:1px 8px}
            @media print{.toolbar{display:none} body{margin:8mm} .grid{grid-template-columns:repeat(3,1fr);gap:8mm}}
        `;
        doc.head.append(style);

        const toolbar = doc.createElement('div');
        toolbar.className = 'toolbar';
        const info = doc.createElement('div');
        info.innerHTML = `<strong>Cetak Label QR Massal — ${list.length} Unit</strong>` +
            (unique.length > maxBatch ? ` <small>(dibatasi ${maxBatch} dari ${unique.length} unit per cetak)</small>` : '') +
            (activeProj ? `<br><small>Filter Project: ${escapeHtml(activeProj)}</small>` : '');
        const btnPrint = doc.createElement('button');
        btnPrint.type = 'button';
        btnPrint.textContent = 'Cetak Semua Label QR';
        btnPrint.onclick = () => { printWindow.focus(); printWindow.print(); };
        toolbar.append(info, btnPrint);
        doc.body.append(toolbar);

        const grid = doc.createElement('div');
        grid.className = 'grid';
        doc.body.append(grid);

        list.forEach(item => {
            const url = new URL('dashboard.php', window.location.href);
            url.hash = 'unit-properties?id=' + encodeURIComponent(item.asset_id);

            const card = doc.createElement('article');
            card.className = 'card';
            const qrWrap = doc.createElement('div');
            qrWrap.className = 'qr';
            const idEl = doc.createElement('div');
            idEl.className = 'id';
            idEl.textContent = item.asset_id;
            const metaEl = doc.createElement('div');
            metaEl.className = 'meta';
            metaEl.textContent = [item.hull_number, displayData(item.make_model), item.license_plate].filter(v => v && v !== NO_DATA).join(' · ') || NO_DATA;
            card.append(qrWrap, idEl, metaEl);
            if (item.project_name) {
                const projEl = doc.createElement('div');
                projEl.className = 'proj';
                projEl.textContent = item.project_name;
                card.append(projEl);
            }
            grid.append(card);
            try {
                new window.QRCode(qrWrap, { text: url.href, width: 132, height: 132, correctLevel: window.QRCode.CorrectLevel.M });
            } catch (_) {
                qrWrap.textContent = 'QR gagal dibuat';
            }
        });
    }

    window.batchPrintQrLabels = batchPrintQrLabels;
    window.openBatchQrPrint = function () {
        const list = (Array.isArray(window.filteredMasterAssetData) && window.filteredMasterAssetData.length)
            ? window.filteredMasterAssetData
            : (typeof window.getProjectScopedAssets === 'function' ? window.getProjectScopedAssets() : []);
        batchPrintQrLabels(list);
    };

    const assetDocumentTypes = {
        manual: 'Manual / PDF JO Servis',
        stnk: 'STNK',
        kir: 'KIR',
        silo: 'SILO K3',
        bpkb: 'BPKB',
        invoice: 'Faktur Pembelian',
        insurance: 'Polis Asuransi',
        certificate: 'Sertifikat / Perizinan',
        permit: 'Izin Operasional',
        feasibility: 'Uji Kelayakan'
    };

    function ensureAssetDocumentUploadDialog() {
        let modal = document.getElementById('modalAssetDocumentUpload');
        if (modal) return modal;
        modal = document.createElement('div');
        modal.className = 'modal-overlay';
        modal.id = 'modalAssetDocumentUpload';
        modal.innerHTML = `
            <div class="modal-content" style="max-width:620px;">
                <div class="modal-header">
                    <div><h2><i class="fa-solid fa-file-arrow-up"></i> Tambah Dokumen Aset</h2><p id="assetDocumentUploadSubtitle" style="margin:4px 0 0;color:#64748b;"></p></div>
                    <button type="button" aria-label="Tutup" onclick="window.closeModal('modalAssetDocumentUpload')" style="border:0;background:none;font-size:1.5rem;cursor:pointer;">&times;</button>
                </div>
                <form id="assetDocumentUploadForm" class="modal-body" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px;" enctype="multipart/form-data">
                    <input type="hidden" id="assetDocumentAssetId">
                    <label class="form-group" style="margin:0;"><span>Jenis dokumen <b>*</b></span><select id="assetDocumentType" class="form-control" required></select></label>
                    <label class="form-group" style="margin:0;"><span>Nama dokumen</span><input id="assetDocumentTitle" class="form-control" maxlength="150" placeholder="Mengikuti jenis dokumen"></label>
                    <label class="form-group" style="margin:0;"><span>Nomor dokumen</span><input id="assetDocumentNumber" class="form-control" maxlength="100"></label>
                    <label class="form-group" style="margin:0;"><span>Tanggal terbit</span><input id="assetDocumentIssued" type="date" class="form-control"></label>
                    <label class="form-group" style="margin:0;"><span>Berlaku sampai</span><input id="assetDocumentExpiry" type="date" class="form-control"></label>
                    <label class="form-group" style="margin:0;"><span>File PDF <b>*</b></span><input id="assetDocumentFile" type="file" accept="application/pdf" class="form-control" required></label>
                    <label class="form-group" style="grid-column:1/-1;margin:0;"><span>Catatan</span><textarea id="assetDocumentNotes" class="form-control" rows="2" maxlength="500"></textarea></label>
                    <div id="assetDocumentUploadError" role="alert" style="display:none;grid-column:1/-1;padding:9px 11px;border-radius:6px;background:#fef2f2;color:#b91c1c;"></div>
                    <div style="grid-column:1/-1;display:flex;justify-content:flex-end;gap:8px;">
                        <button type="button" class="btn btn-secondary" onclick="window.closeModal('modalAssetDocumentUpload')">Batal</button>
                        <button type="submit" class="btn btn-primary" id="assetDocumentUploadSubmit"><i class="fa-solid fa-cloud-arrow-up"></i> Simpan Dokumen</button>
                    </div>
                </form>
            </div>`;
        document.body.appendChild(modal);
        const typeSelect = modal.querySelector('#assetDocumentType');
        Object.entries(assetDocumentTypes).forEach(([value, label]) => typeSelect.add(new Option(label, value)));
        modal.querySelector('#assetDocumentUploadForm').addEventListener('submit', async event => {
            event.preventDefault();
            const error = modal.querySelector('#assetDocumentUploadError');
            const submit = modal.querySelector('#assetDocumentUploadSubmit');
            error.style.display = 'none';
            const form = new FormData();
            form.append('asset_id', modal.querySelector('#assetDocumentAssetId').value);
            form.append('kind', typeSelect.value);
            form.append('title', modal.querySelector('#assetDocumentTitle').value);
            form.append('document_number', modal.querySelector('#assetDocumentNumber').value);
            form.append('issued_date', modal.querySelector('#assetDocumentIssued').value);
            form.append('expiry_date', modal.querySelector('#assetDocumentExpiry').value);
            form.append('notes', modal.querySelector('#assetDocumentNotes').value);
            const file = modal.querySelector('#assetDocumentFile').files?.[0];
            if (!file) return;
            form.append('file', file);
            submit.disabled = true;
            try {
                const response = await fetch('api/asset_files.php', { method: 'POST', body: form, credentials: 'same-origin' });
                const payload = await response.json();
                if (!response.ok || payload.status !== 'success') throw new Error(payload.message || 'Dokumen gagal disimpan.');
                window.closeModal('modalAssetDocumentUpload');
                event.currentTarget.reset();
                if (currentPropUnitId) await loadHullHistory(currentPropUnitId);
            } catch (uploadError) {
                error.textContent = uploadError?.message || 'Dokumen gagal disimpan.';
                error.style.display = 'block';
            } finally {
                submit.disabled = false;
            }
        });
        return modal;
    }

    window.openAssetDocumentUpload = function (assetId = currentPropUnitId) {
        if (!assetId) return;
        const modal = ensureAssetDocumentUploadDialog();
        modal.querySelector('#assetDocumentAssetId').value = assetId;
        modal.querySelector('#assetDocumentUploadSubtitle').textContent = `Unit ${assetId} · PDF maks. 25 MB`;
        if (typeof window.openModal === 'function') window.openModal('modalAssetDocumentUpload');
        else modal.classList.add('active');
    };

    document.addEventListener('click', event => {
        const link = event.target.closest?.('[data-prop-target]');
        if (!link) return;
        event.preventDefault();
        document.getElementById(link.dataset.propTarget)?.scrollIntoView({ block: 'start' });
    });

    function displayData(value) {
        if (value === null || value === undefined || String(value).trim() === '') return NO_DATA;
        const normalized = String(value).trim().toLowerCase();
        if (['belum tersedia', 'belum ada pic', 'belum tercatat', 'unknown', '-'].includes(normalized)) {
            return NO_DATA;
        }
        return String(value);
    }

    /**
     * Escape HTML string helper
     */
    function escapeHtml(str) {
        if (str === null || str === undefined) return '';
        return String(str)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    /** Open one database-backed safety incident in the compact detail modal. */
    window.openPropIncidentDetail = function (rowIndex) {
        const incidents = Array.isArray(currentPropPayload?.accidents) ? currentPropPayload.accidents : [];
        const incident = incidents[Number(rowIndex)];
        if (!incident) return;

        incidentDetailTrigger = document.activeElement;
        const values = {
            mpiReportNumber: displayData(incident.accident_id),
            mpiIncidentDate: formatDisplayDateTime(incident.incident_datetime || incident.report_date),
            mpiLocation: displayData(incident.location_name),
            mpiSeverity: displayData(incident.severity),
            mpiChronology: displayData(incident.chronology)
        };

        Object.entries(values).forEach(([id, value]) => {
            const element = document.getElementById(id);
            if (element) element.textContent = value;
        });

        if (typeof window.openModal === 'function') {
            window.openModal('modalPropIncidentDetail');
            window.setTimeout(() => document.getElementById('mpiCloseButton')?.focus(), 0);
        }
    };

    document.addEventListener('click', event => {
        const closeButton = event.target.closest('#modalPropIncidentDetail [onclick*="closeModal"]');
        if (!closeButton || !incidentDetailTrigger) return;
        window.setTimeout(() => incidentDetailTrigger?.focus(), 0);
    });

    /** Find an existing asset only; never manufacture a fallback asset. */
    function getAssetData(assetId) {
        if (!window.globalData || !Array.isArray(window.globalData.assets)) return null;
        const cleanId = String(assetId || '').trim().toUpperCase();
        return window.globalData.assets.find(a => {
            if (!a) return false;
            return [a.id, a.asset_id, a.asset_code]
                .some(value => String(value || '').trim().toUpperCase() === cleanId);
        }) || null;
    }

    /**
     * Open Unit Properties View in Main Content (Unified Single-View)
     */
    window.openUnitProperties = async function (assetId) {
        if (!assetId) return;
        const exactAsset = getAssetData(assetId);
        const requestedId = String(exactAsset?.asset_id || exactAsset?.id || assetId).trim();
        currentPropUnitId = requestedId;
        currentPropPayload = null;
        configureFieldActions();
        const pa = document.getElementById('propUnitPa');
        if (pa) { pa.textContent = NO_DATA; pa.removeAttribute('title'); }

        // Close any active overlay modal (e.g. Tabulasi Unit Detail, WO modal)
        if (typeof window.closeModal === 'function') {
            window.closeModal('modalStatusDetail');
            window.closeModal('modalWoDetail');
            window.closeModal('modalAssetDetail');
        }

        // Remember active view before switching
        const currentActiveSection = document.querySelector('.view-section.active');
        if (currentActiveSection && currentActiveSection.id !== 'view-unit-properties') {
            previousViewName = currentActiveSection.id.replace('view-', '');
        }

        // Hide other view-sections and show unit properties
        document.querySelectorAll('.view-section').forEach(el => el.classList.remove('active'));
        const propView = document.getElementById('view-unit-properties');
        if (propView) {
            propView.classList.add('active');
        }

        // Clear sidebar active states
        if (typeof window.clearActiveMenus === 'function') {
            window.clearActiveMenus();
        }

        // Scroll to top
        const content = document.querySelector('.content');
        if (content) content.scrollTop = 0;

        // Update URL hash for persistence
        if (window.history && window.history.replaceState) {
            window.history.replaceState(null, '', `#unit-properties?id=${encodeURIComponent(requestedId)}`);
        }

        // Populate unit selector dropdown
        populateUnitSelector(requestedId);
        renderPropertiesLoading(requestedId);

        try {
            const response = await fetch(`api/unit_properties.php?asset_id=${encodeURIComponent(requestedId)}`, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'Cache-Control': 'no-cache' }
            });
            const result = await response.json();
            if (!response.ok || result.status !== 'success' || !result.data?.asset) {
                throw new Error(result.message || 'Data properties unit tidak dapat dimuat.');
            }
            if (currentPropUnitId !== requestedId) return;
            currentPropPayload = result.data;
            configureFieldActions(result.data.asset);
            renderUnitPropertiesData(result.data);
            loadUnitAvailability(requestedId);
            loadHullHistory(requestedId);
        } catch (error) {
            if (currentPropUnitId !== requestedId) return;
            console.warn('Gagal memuat properties unit:', error);
            renderPropertiesError(requestedId, error.message || 'Data tidak dapat dimuat.');
        }
    };

    let currentAssetOnboardingCache = null;

    /**
     * Format date string to user-friendly Indonesian format (DD MMM YYYY)
     */
    function formatDisplayDate(dateStr) {
        if (!dateStr || String(dateStr).toLowerCase() === 'belum tersedia') return NO_DATA;
        try {
            const d = new Date(dateStr.replace(' ', 'T'));
            if (isNaN(d.getTime())) return dateStr;
            const months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
            const day = String(d.getDate()).padStart(2, '0');
            const month = months[d.getMonth()];
            const year = d.getFullYear();
            return `${day} ${month} ${year}`;
        } catch (e) {
            return dateStr;
        }
    }

    function formatDisplayDateTime(dateStr) {
        if (!dateStr) return NO_DATA;
        const parsed = new Date(String(dateStr).replace(' ', 'T'));
        if (Number.isNaN(parsed.getTime())) return String(dateStr);
        return parsed.toLocaleString('id-ID', {
            day: '2-digit', month: 'short', year: 'numeric',
            hour: '2-digit', minute: '2-digit'
        });
    }

    async function loadHullHistory(assetId) {
        try {
            const response = await fetch(`api/assets.php?id=${encodeURIComponent(assetId)}`, { credentials: 'same-origin' });
            const payload = await response.json();
            if (!response.ok || payload.status !== 'success') throw new Error(payload.message || 'Gagal memuat');
            if (currentPropUnitId !== assetId) return;
            const asset = payload.data || {};
            currentAssetOnboardingCache = asset;
            renderAssetOnboarding(asset);
            const hull = asset.hull_number || '';
            const hullEl = document.getElementById('propUnitHull');
            if (hullEl) hullEl.textContent = displayData(hull);
        } catch (error) {
            console.warn('Gagal memuat data onboarding unit:', error);
        }
    }

    function renderAssetOnboarding(asset) {
        if (!asset) return;
        const show = value => escapeHtml(displayData(value));
        const operatorRows = Array.isArray(asset.operator_history) ? asset.operator_history : [];
        const serviceRows = Array.isArray(asset.service_history) ? asset.service_history : [];
        const photoRows = Array.isArray(asset.gallery_photos) ? asset.gallery_photos : [];
        const documentRows = Array.isArray(asset.documents) ? asset.documents : [];

        // 1. Dokumen Legalitas & Berkas JO Strip (STNK, KIR, SILO, PDF JO)
        const docsContainer = document.getElementById('propDocsLinksContainer');
        if (docsContainer) {
            let docsHtml = '';

            // STNK
            if (asset.legal_stnk_expiry || asset.stnk_pdf_url) {
                const stnkUrl = asset.stnk_pdf_url ? `api/asset_files.php?kind=stnk&asset_id=${encodeURIComponent(asset.asset_id)}` : null;
                const expiry = asset.legal_stnk_expiry || '';
                docsHtml += `
                    <a href="javascript:void(0)" class="prop-doc-link active" onclick="window.openPropDocumentModal('STNK', 'Surat Tanda Nomor Kendaraan (STNK)', '${escapeHtml(expiry)}', ${stnkUrl ? `'${stnkUrl}'` : 'null'})">
                        <i class="fa-solid fa-file-shield"></i> Lihat STNK
                        <span class="prop-doc-pill-meta">${escapeHtml(expiry || 'Masa berlaku belum tercatat')}</span>
                    </a>
                `;
            } else if (asset.stnk_location) {
                docsHtml += `
                    <span class="prop-doc-link active" title="Fisik STNK Tercatat di: ${escapeHtml(asset.stnk_location)}">
                        <i class="fa-solid fa-file-shield"></i> STNK: <span class="prop-doc-pill-meta">${escapeHtml(asset.stnk_location)}</span>
                    </span>
                `;
            } else {
                docsHtml += `
                    <span class="prop-doc-link disabled" title="Dokumen STNK belum diunggah / dicatat">
                        <i class="fa-solid fa-file-shield"></i> STNK: <span class="prop-doc-muted-text">${NO_DATA}</span>
                    </span>
                `;
            }

            // BPKB
            if (asset.bpkb_location) {
                docsHtml += `
                    <span class="prop-doc-link active" title="Fisik BPKB / Treasury: ${escapeHtml(asset.bpkb_location)}">
                        <i class="fa-solid fa-building-columns"></i> BPKB: <span class="prop-doc-pill-meta">${escapeHtml(asset.bpkb_location)}</span>
                    </span>
                `;
            } else {
                docsHtml += `<span class="prop-doc-link disabled">BPKB: ${NO_DATA}</span>`;
            }

            // KIR
            if (asset.legal_kir_expiry || asset.kir_pdf_url) {
                const kirUrl = asset.kir_pdf_url ? `api/asset_files.php?kind=kir&asset_id=${encodeURIComponent(asset.asset_id)}` : null;
                docsHtml += `
                    <a href="javascript:void(0)" class="prop-doc-link active" onclick="window.openPropDocumentModal('KIR', 'Uji Kelayakan Kendaraan Bermotor (KIR)', '${escapeHtml(asset.legal_kir_expiry)}', ${kirUrl ? `'${kirUrl}'` : 'null'})">
                        <i class="fa-solid fa-certificate"></i> Lihat KIR
                        <span class="prop-doc-pill-meta">${escapeHtml(asset.legal_kir_expiry || 'Masa berlaku belum tercatat')}</span>
                    </a>
                `;
            } else {
                docsHtml += `
                    <span class="prop-doc-link disabled" title="Dokumen KIR belum diunggah">
                        <i class="fa-solid fa-certificate"></i> KIR: <span class="prop-doc-muted-text">${NO_DATA}</span>
                    </span>
                `;
            }

            // SILO
            if (asset.legal_silo_expiry || asset.silo_pdf_url) {
                const siloUrl = asset.silo_pdf_url ? `api/asset_files.php?kind=silo&asset_id=${encodeURIComponent(asset.asset_id)}` : null;
                docsHtml += `
                    <a href="javascript:void(0)" class="prop-doc-link active" onclick="window.openPropDocumentModal('SILO', 'Surat Izin Layak Operasi (SILO K3)', '${escapeHtml(asset.legal_silo_expiry)}', ${siloUrl ? `'${siloUrl}'` : 'null'})">
                        <i class="fa-solid fa-file-circle-check"></i> Lihat SILO
                        <span class="prop-doc-pill-meta">${escapeHtml(asset.legal_silo_expiry || 'Masa berlaku belum tercatat')}</span>
                    </a>
                `;
            } else {
                docsHtml += `
                    <span class="prop-doc-link disabled" title="Dokumen SILO belum diunggah">
                        <i class="fa-solid fa-file-circle-check"></i> SILO: <span class="prop-doc-muted-text">${NO_DATA}</span>
                    </span>
                `;
            }

            // Kontrak Sewa Aktif (dari contract_assignments)
            if (asset.active_contract) {
                const ktrTitle = `Kontrak: ${escapeHtml(asset.active_contract.contract_number)} | Proyek: ${escapeHtml(asset.active_contract.project)} | Target: ${escapeHtml(asset.active_contract.target_hours || '200')} Jam`;
                docsHtml += `
                    <span class="prop-doc-link active" title="${ktrTitle}">
                        <i class="fa-solid fa-file-contract"></i> Kontrak: <span class="prop-doc-pill-meta">${escapeHtml(asset.active_contract.project)} (${escapeHtml(asset.active_contract.contract_number)})</span>
                    </span>
                `;
            }

            // PDF JO
            if (asset.service_manual_pdf_url) {
                const pdfUrl = `api/asset_files.php?kind=pdf&asset_id=${encodeURIComponent(asset.asset_id)}`;
                docsHtml += `
                    <a href="javascript:void(0)" class="prop-doc-link active" onclick="window.openPropDocumentModal('PDF JO', 'Job Order & Dokumen Servis Berkala', null, '${pdfUrl}')" title="Buka Dokumen PDF Job Order Servis">
                        <i class="fa-solid fa-file-pdf"></i> Lihat PDF JO
                        <span class="prop-doc-pill-meta"><i class="fa-solid fa-arrow-up-right-from-square" style="font-size:0.65rem;"></i></span>
                    </a>
                `;
            } else {
                docsHtml += `
                    <span class="prop-doc-link disabled" title="Dokumen PDF JO belum diunggah">
                        <i class="fa-solid fa-file-pdf"></i> PDF JO: <span class="prop-doc-muted-text">${NO_DATA}</span>
                    </span>
                `;
            }

            const normalizedOnly = documentRows.filter(doc => !['manual', 'stnk', 'kir', 'silo'].includes(String(doc.document_type || '').toLowerCase()));
            normalizedOnly.forEach(doc => {
                const documentId = Number(doc.document_id) || 0;
                if (!documentId) return;
                const typeLabel = doc.type_label || assetDocumentTypes[doc.document_type] || String(doc.document_type || 'Dokumen').toUpperCase();
                const expiryLabel = doc.expiry_date ? `Berlaku: ${doc.expiry_date}` : 'Tanpa masa berlaku';
                const statusClass = doc.expiry_status === 'EXPIRED' ? 'color:#b91c1c;' : (doc.expiry_status === 'EXPIRING_SOON' ? 'color:#b45309;' : '');
                docsHtml += `
                    <a href="api/asset_files.php?kind=document&amp;document_id=${documentId}" target="_blank" rel="noopener" class="prop-doc-link active" title="${escapeHtml(doc.document_title || typeLabel)}">
                        <i class="fa-solid fa-file-lines"></i> ${escapeHtml(typeLabel)}
                        <span class="prop-doc-pill-meta" style="${statusClass}">${escapeHtml(expiryLabel)}</span>
                    </a>`;
            });

            const permissions = window.FleetAuth?.user?.permissions || [];
            if (permissions.some(key => key === '*' || key === 'assets.write')) {
                docsHtml += '<button type="button" class="prop-doc-add-circle" onclick="window.openAssetDocumentUpload()" title="Tambah atau ganti dokumen aset" aria-label="Tambah Dokumen"><i class="fa-solid fa-plus"></i></button>';
            }

            docsContainer.innerHTML = docsHtml;
        }

        // 2. Vitals Cards Onboarding (Operator, Servis Terakhir, Interval, Target, Estimasi)
        const opVal = document.getElementById('propVitalOperator');
        const opSub = document.getElementById('propVitalOperatorSub');
        if (opVal) opVal.textContent = displayData(asset.current_operator_name);
        if (opSub) {
            opSub.textContent = asset.operator_shift
                ? `Shift ${asset.operator_shift}`
                : (asset.current_operator_name ? 'Penugasan Aktif' : NO_DATA);
        }

        const srvVal = document.getElementById('propVitalLastService');
        const srvSub = document.getElementById('propVitalLastServiceSub');
        if (srvVal) srvVal.textContent = asset.last_service_date ? formatDisplayDate(asset.last_service_date) : NO_DATA;
        if (srvSub) {
            srvSub.textContent = asset.last_service_hm_km != null
                ? `${Number(asset.last_service_hm_km).toLocaleString('id-ID')} ${asset.service_interval_unit || 'HM'}`
                : NO_DATA;
        }

        const intVal = document.getElementById('propVitalInterval');
        const intSub = document.getElementById('propVitalIntervalSub');
        if (intVal) {
            intVal.textContent = asset.service_interval_val != null
                ? `${Number(asset.service_interval_val).toLocaleString('id-ID')} ${asset.service_interval_unit || 'HM'}`
                : NO_DATA;
        }
        if (intSub) intSub.textContent = 'Siklus Rutin PM';

        const tgtVal = document.getElementById('propVitalNextTarget');
        const tgtSub = document.getElementById('propVitalNextTargetSub');
        if (tgtVal) {
            tgtVal.textContent = asset.next_service_due_hm_km != null
                ? `${Number(asset.next_service_due_hm_km).toLocaleString('id-ID')} ${asset.service_interval_unit || 'HM'}`
                : NO_DATA;
        }
        if (tgtSub) tgtSub.textContent = 'Ambang Batas Jadwal PM';

        const estVal = document.getElementById('propVitalEstimate');
        const estSub = document.getElementById('propVitalEstimateSub');
        if (estVal) estVal.textContent = asset.next_service_estimated_date ? formatDisplayDate(asset.next_service_estimated_date) : NO_DATA;
        if (estSub) {
            estSub.textContent = asset.daily_usage_coefficient != null
                ? `Laju: ${asset.daily_usage_coefficient} ${asset.service_interval_unit || 'HM'}/hari`
                : NO_DATA;
        }

        // 3. Card Galeri Foto Unit (3x3 Layout di Sisi Kanan)
        renderGallerySection(photoRows);
    }

    /**
     * Modal Controller: Riwayat Perubahan Nomor Lambung
     */
    window.openPropHullHistoryModal = function () {
        const modal = document.getElementById('modalPropHullHistory');
        const titleEl = document.getElementById('mrlAssetTitle');
        const listContainer = document.getElementById('mrlHistoryList');
        if (titleEl) titleEl.textContent = currentPropUnitId || 'Unit';

        const history = Array.isArray(currentAssetOnboardingCache?.hull_history)
            ? currentAssetOnboardingCache.hull_history
            : [];

        if (listContainer) {
            if (history.length === 0) {
                listContainer.innerHTML = `
                    <div style="text-align:center; padding:32px 16px; color:#64748b;">
                        <i class="fa-solid fa-clock-rotate-left fa-2x" style="color:#cbd5e1; margin-bottom:8px;"></i>
                        <div style="font-weight:600; color:#475569;">Belum Ada Riwayat Perubahan</div>
                        <div style="font-size:0.75rem;">Nomor lambung unit ini belum pernah diubah semenjak didaftarkan.</div>
                    </div>
                `;
            } else {
                listContainer.innerHTML = history.map((row, idx) => `
                    <div style="padding:12px 14px; background:#f8fafc; border:1px solid #e2e8f0; border-radius:8px; margin-bottom:10px; position:relative;">
                        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:4px;">
                            <span style="font-size:0.95rem; font-weight:800; color:#0f172a; font-family:monospace;">
                                <span style="color:#64748b; font-weight:600;">${escapeHtml(row.old_hull_number || 'Awal')}</span> 
                                <i class="fa-solid fa-arrow-right" style="font-size:0.75rem; color:#0284c7; margin:0 4px;"></i> 
                                <span style="color:#0284c7;">${escapeHtml(row.new_hull_number)}</span>
                            </span>
                            <span style="font-size:0.75rem; font-weight:600; background:#e0f2fe; color:#0369a1; padding:2px 8px; border-radius:12px;">
                                Berlaku: ${escapeHtml(row.effective_date || '-')}
                            </span>
                        </div>
                        <div style="font-size:0.82rem; color:#334155; margin-bottom:4px;">
                            <strong>Alasan:</strong> ${escapeHtml(row.change_reason || '-')}
                        </div>
                        <div style="font-size:0.73rem; color:#94a3b8; display:flex; align-items:center; gap:8px;">
                            <span><i class="fa-solid fa-user-check"></i> ${escapeHtml(row.changed_by_name || 'Admin')}</span>
                            <span>&bull;</span>
                            <span><i class="fa-solid fa-clock"></i> Dicatat: ${escapeHtml(row.changed_at || '-')}</span>
                        </div>
                    </div>
                `).join('');
            }
        }

        if (typeof window.openModal === 'function') {
            window.openModal('modalPropHullHistory');
        }
    };

    /**
     * Trigger Rename Hull modal from Unit Properties
     */
    window.openPropRenameModal = function () {
        const currentHull = currentAssetOnboardingCache?.hull_number || '';
        if (typeof window.openRenameHullModal === 'function') {
            window.openRenameHullModal(currentPropUnitId, currentHull);
        }
    };

    /**
     * Modal Controller: Riwayat Penugasan Operator
     */
    window.openPropOperatorHistoryModal = function () {
        const titleEl = document.getElementById('mroAssetTitle');
        const listContainer = document.getElementById('mroHistoryList');
        if (titleEl) titleEl.textContent = currentPropUnitId || 'Unit';

        const history = Array.isArray(currentAssetOnboardingCache?.operator_history)
            ? currentAssetOnboardingCache.operator_history
            : [];

        if (listContainer) {
            if (history.length === 0) {
                listContainer.innerHTML = `
                    <div style="text-align:center; padding:32px 16px; color:#64748b;">
                        <i class="fa-solid fa-user-clock fa-2x" style="color:#cbd5e1; margin-bottom:8px;"></i>
                        <div style="font-weight:600; color:#475569;">Belum Ada Riwayat Operator</div>
                        <div style="font-size:0.75rem;">Riwayat penugasan operator belum tercatat untuk unit ini.</div>
                    </div>
                `;
            } else {
                listContainer.innerHTML = `
                    <table style="width:100%; border-collapse:collapse; font-size:0.83rem; text-align:left;">
                        <thead>
                            <tr style="background:#f1f5f9; color:#475569; font-size:0.75rem; text-transform:uppercase;">
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">Nama Operator</th>
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">Periode Penugasan</th>
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">Shift</th>
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">Catatan Handover</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${history.map(row => `
                                <tr style="border-bottom:1px solid #e2e8f0;">
                                    <td style="padding:10px 12px; font-weight:700; color:#0f172a;">${escapeHtml(row.operator_name)}</td>
                                    <td style="padding:10px 12px; color:#475569;">${escapeHtml(row.start_date || '-')} s/d ${escapeHtml(row.end_date || 'Aktif')}</td>
                                    <td style="padding:10px 12px; color:#0284c7; font-weight:600;">${escapeHtml(row.shift_type || 'Normal')}</td>
                                    <td style="padding:10px 12px; color:#64748b;">${escapeHtml(row.handover_notes || '-')}</td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                `;
            }
        }

        if (typeof window.openModal === 'function') {
            window.openModal('modalPropOperatorHistory');
        }
    };

    /**
     * Modal Controller: Riwayat Perawatan & Servis PM
     */
    window.openPropServiceHistoryModal = function () {
        const titleEl = document.getElementById('mrsAssetTitle');
        const listContainer = document.getElementById('mrsHistoryList');
        if (titleEl) titleEl.textContent = currentPropUnitId || 'Unit';

        const history = Array.isArray(currentAssetOnboardingCache?.service_history)
            ? currentAssetOnboardingCache.service_history
            : [];

        if (listContainer) {
            if (history.length === 0) {
                listContainer.innerHTML = `
                    <div style="text-align:center; padding:32px 16px; color:#64748b;">
                        <i class="fa-solid fa-wrench fa-2x" style="color:#cbd5e1; margin-bottom:8px;"></i>
                        <div style="font-weight:600; color:#475569;">Belum Ada Riwayat Perawatan</div>
                        <div style="font-size:0.75rem;">Riwayat perawatan terverifikasi belum tercatat untuk unit ini.</div>
                    </div>
                `;
            } else {
                listContainer.innerHTML = `
                    <table style="width:100%; border-collapse:collapse; font-size:0.83rem; text-align:left;">
                        <thead>
                            <tr style="background:#f1f5f9; color:#475569; font-size:0.75rem; text-transform:uppercase;">
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">Tanggal Servis</th>
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">Meter HM/KM</th>
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">Jenis Servis</th>
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">Mekanik PIC</th>
                                <th style="padding:8px 12px; border-bottom:1px solid #cbd5e1;">No. JO / Catatan</th>
                            </tr>
                        </thead>
                        <tbody>
                            ${history.map(row => `
                                <tr style="border-bottom:1px solid #e2e8f0;">
                                    <td style="padding:10px 12px; font-weight:700; color:#0f172a;">${formatDisplayDate(row.service_date)}</td>
                                    <td style="padding:10px 12px; color:#0284c7; font-weight:600;">${Number(row.service_hm_km).toLocaleString('id-ID')} ${currentAssetOnboardingCache?.service_interval_unit || 'HM'}</td>
                                    <td style="padding:10px 12px; color:#334155; font-weight:600;">${escapeHtml(row.service_type || '-')}</td>
                                    <td style="padding:10px 12px; color:#475569;">${escapeHtml(row.mechanic_pic || '-')}</td>
                                    <td style="padding:10px 12px; color:#64748b;">
                                        ${row.jo_report_number ? `<span style="font-weight:600; color:#0f172a;">JO: ${escapeHtml(row.jo_report_number)}</span><br>` : ''}
                                        ${escapeHtml(row.notes || '-')}
                                    </td>
                                </tr>
                            `).join('')}
                        </tbody>
                    </table>
                `;
            }
        }

        if (typeof window.openModal === 'function') {
            window.openModal('modalPropServiceHistory');
        }
    };

    /**
     * Modal Controller: Document Viewer (STNK, KIR, SILO, PDF JO)
     */
    window.openPropDocumentModal = function (docType, docName, expiryDate, fileUrl) {
        const titleEl = document.getElementById('mpdDocTitle');
        const assetCodeEl = document.getElementById('mpdAssetCode');
        const descEl = document.getElementById('mpdDocDesc');
        const expiryBadgeEl = document.getElementById('mpdExpiryBadge');
        const actionBtnEl = document.getElementById('mpdActionBtn');

        if (titleEl) titleEl.textContent = `Dokumen: ${docType}`;
        if (assetCodeEl) assetCodeEl.textContent = `${currentPropUnitId} (${currentAssetOnboardingCache?.hull_number || NO_DATA})`;
        if (descEl) descEl.textContent = docName || `Dokumen legalitas ${docType}`;

        if (expiryBadgeEl) {
            if (expiryDate) {
                expiryBadgeEl.style.display = 'inline-flex';
                expiryBadgeEl.innerHTML = `<i class="fa-solid fa-calendar-check" style="margin-right:5px;"></i> Masa Berlaku: <strong>${escapeHtml(expiryDate)}</strong>`;
            } else {
                expiryBadgeEl.style.display = 'none';
            }
        }

        if (actionBtnEl) {
            if (fileUrl) {
                actionBtnEl.style.display = 'inline-flex';
                actionBtnEl.href = fileUrl;
                actionBtnEl.target = '_blank';
                actionBtnEl.rel = 'noopener';
                actionBtnEl.innerHTML = '<i class="fa-solid fa-file-pdf"></i> Buka / Unduh Berkas PDF';
            } else {
                actionBtnEl.style.display = 'none';
            }
        }

        if (typeof window.openModal === 'function') {
            window.openModal('modalPropDocumentViewer');
        }
    };

    /**
     * Notification Toast Helper for Unit Properties
     */
    function showPropToast(message, isError = false) {
        let toast = document.getElementById('propToast');
        if (!toast) {
            toast = document.createElement('div');
            toast.id = 'propToast';
            toast.className = 'prop-toast';
            document.body.appendChild(toast);
        }
        toast.className = `prop-toast ${isError ? 'prop-toast-error' : 'prop-toast-success'}`;
        toast.innerHTML = `<i class="fa-solid ${isError ? 'fa-circle-exclamation' : 'fa-circle-check'}"></i> <span>${escapeHtml(message)}</span>`;
        requestAnimationFrame(() => toast.classList.add('active'));
        clearTimeout(showPropToast.timer);
        showPropToast.timer = setTimeout(() => {
            toast.classList.remove('active');
        }, 3500);
    }

    /**
     * Render Gallery Section: 3x3 Grid or Empty State with Upload Trigger
     */
    function renderGallerySection(photoRows) {
        const galleryCountEl = document.getElementById('propGalleryCount');
        if (galleryCountEl) galleryCountEl.textContent = `${photoRows.length} Foto`;

        const galleryContainer = document.getElementById('propGalleryContainer');
        if (!galleryContainer) return;

        if (photoRows.length === 0) {
            galleryContainer.innerHTML = `
                <div class="prop-gallery-empty-state clickable" onclick="window.triggerPropPhotoUpload()" role="button" tabindex="0" title="Klik untuk upload foto unit (PNG, JPG, JPEG)">
                    <div class="prop-gallery-empty-icon"><i class="fa-solid fa-cloud-arrow-up"></i></div>
                    <div class="prop-gallery-empty-title">Belum ada foto unit</div>
                    <div class="prop-gallery-empty-desc">Klik di sini atau tombol <strong>+ Upload</strong> untuk menambah foto</div>
                    <div style="margin-top:6px; font-size:0.68rem; color:#94a3b8; font-weight:500;">Format: PNG, JPG, JPEG (Maks. 5 MB)</div>
                </div>
            `;
        } else {
            const photosGridHtml = photoRows.map(photo => {
                const photoUrl = `api/asset_files.php?kind=photo&photo_id=${encodeURIComponent(photo.photo_id)}`;
                return `
                    <div class="prop-gallery-thumb-item" onclick="window.openPropPhotoLightbox('${photoUrl}', '${escapeHtml(photo.photo_title)}', '${escapeHtml(photo.photo_angle || 'Foto')}', '${escapeHtml(photo.uploaded_at || '')}', ${Number(photo.photo_id)})" title="${escapeHtml(photo.photo_title)} (${escapeHtml(photo.photo_angle || 'Foto')})">
                        <img src="${photoUrl}" alt="${escapeHtml(photo.photo_title)}" loading="lazy">
                        <span class="prop-gallery-thumb-angle">${escapeHtml(photo.photo_angle || 'Foto')}</span>
                    </div>
                `;
            }).join('');

            galleryContainer.innerHTML = `<div class="prop-gallery-grid-3x3">${photosGridHtml}</div>`;
        }
    }

    const PROP_PHOTO_ANGLE_PRESETS = [
        { angle: 'Front', badge: 'FRONT', label: 'Tampak Depan', icon: 'fa-truck-front' },
        { angle: 'Right', badge: 'RIGHT', label: 'Tampak Samping Kanan', icon: 'fa-arrow-right' },
        { angle: 'Left', badge: 'LEFT', label: 'Tampak Samping Kiri', icon: 'fa-arrow-left' },
        { angle: 'Cabin', badge: 'CABIN', label: 'Interior & Kabin', icon: 'fa-gauge-high' },
        { angle: 'Engine', badge: 'ENGINE', label: 'Kompartemen Mesin', icon: 'fa-gears' },
        { angle: 'SerialPlate', badge: 'SERIALPLATE', label: 'Plat Nomor Rangka / Serial', icon: 'fa-barcode' },
        { angle: 'Other', badge: 'OTHER', label: 'Dokumentasi Lainnya', icon: 'fa-camera' }
    ];

    let pendingPropUploadFile = null;
    let pendingPropUploadAngle = 'Front';
    let currentLightboxPhoto = null;
    let editLightboxAngle = 'Other';

    function renderAngleHighlightCards(containerEl, selectedAngle, onSelect) {
        if (!containerEl) return;
        containerEl.innerHTML = PROP_PHOTO_ANGLE_PRESETS.map(preset => {
            const isActive = String(selectedAngle || '').toLowerCase() === preset.angle.toLowerCase();
            return `
                <button type="button" class="prop-angle-card${isActive ? ' active' : ''}" data-angle="${preset.angle}">
                    <span class="prop-angle-card-badge"><i class="fa-solid ${preset.icon}"></i> ${preset.badge}</span>
                    <span class="prop-angle-card-title">${escapeHtml(preset.label)}</span>
                </button>
            `;
        }).join('');

        containerEl.querySelectorAll('.prop-angle-card').forEach(btn => {
            btn.addEventListener('click', () => {
                const chosenAngle = btn.getAttribute('data-angle') || 'Other';
                const preset = PROP_PHOTO_ANGLE_PRESETS.find(p => p.angle === chosenAngle) || PROP_PHOTO_ANGLE_PRESETS[0];
                containerEl.querySelectorAll('.prop-angle-card').forEach(b => b.classList.remove('active'));
                btn.classList.add('active');
                if (typeof onSelect === 'function') {
                    onSelect(preset);
                }
            });
        });
    }

    function updateStandardFilenamePreview(angle, file) {
        const previewEl = document.getElementById('mpuStandardNamePreview');
        if (!previewEl) return;
        const unitCode = (currentPropUnitId || 'UNIT').replace(/[^A-Za-z0-9_-]/g, '');
        const angleSlug = String(angle || 'other').toLowerCase().replace(/[^a-z0-9]/g, '');
        const ext = file ? ((file.name.split('.').pop() || 'jpg').toLowerCase().replace('jpeg', 'jpg')) : 'jpg';
        const existingPhotos = Array.isArray(currentPropPayload?.asset?.gallery_photos)
            ? currentPropPayload.asset.gallery_photos.filter(p => String(p.photo_angle || '').toLowerCase() === String(angle || '').toLowerCase()).length
            : 0;
        const seq = String(existingPhotos + 1).padStart(2, '0');
        previewEl.textContent = `${unitCode}-photo-${angleSlug}-${seq}.${ext}`;
    }

    /**
     * Trigger File Picker for Unit Photo Upload
     */
    window.triggerPropPhotoUpload = function () {
        if (!currentPropUnitId) {
            showPropToast('Pilih unit terlebih dahulu sebelum mengunggah foto.', true);
            return;
        }
        const fileInput = document.getElementById('propPhotoFileInput');
        if (fileInput) {
            fileInput.value = '';
            fileInput.click();
        }
    };

    /**
     * Handle File Selection and Open Highlight Card Directive Modal
     */
    window.handlePropPhotoSelected = function (input) {
        if (!input || !input.files || input.files.length === 0) return;
        const file = input.files[0];
        if (!currentPropUnitId) {
            showPropToast('Pilih unit terlebih dahulu.', true);
            input.value = '';
            return;
        }

        // Validasi ekstensi & format: Hanya PNG, JPG, JPEG
        const allowedExts = ['png', 'jpg', 'jpeg'];
        const ext = (file.name.split('.').pop() || '').toLowerCase();
        const allowedMime = ['image/png', 'image/jpeg'];

        if (!allowedExts.includes(ext) || (file.type && !allowedMime.includes(file.type))) {
            showPropToast('Format file tidak didukung! Hanya file PNG, JPG, atau JPEG yang diperbolehkan.', true);
            input.value = '';
            return;
        }

        // Validasi ukuran: Maksimal 5 MB
        const maxSizeBytes = 5 * 1024 * 1024;
        if (file.size > maxSizeBytes) {
            showPropToast('Ukuran foto terlalu besar! Maksimal ukuran file adalah 5 MB.', true);
            input.value = '';
            return;
        }

        pendingPropUploadFile = file;
        pendingPropUploadAngle = 'Front';

        const previewImg = document.getElementById('mpuPreviewImg');
        const metaEl = document.getElementById('mpuFileMeta');
        const titleInput = document.getElementById('mpuPhotoTitle');
        const cardsContainer = document.getElementById('mpuAngleCards');

        if (previewImg) {
            const reader = new FileReader();
            reader.onload = e => {
                previewImg.src = e.target?.result || '';
            };
            reader.readAsDataURL(file);
        }

        if (metaEl) {
            const sizeKb = (file.size / 1024).toFixed(1);
            metaEl.textContent = `${file.name} (${sizeKb} KB)`;
        }

        const defaultPreset = PROP_PHOTO_ANGLE_PRESETS[0];
        if (titleInput) {
            titleInput.value = defaultPreset.label;
        }
        updateStandardFilenamePreview(pendingPropUploadAngle, file);

        renderAngleHighlightCards(cardsContainer, pendingPropUploadAngle, (preset) => {
            pendingPropUploadAngle = preset.angle;
            if (titleInput) {
                titleInput.value = preset.label;
            }
            updateStandardFilenamePreview(preset.angle, pendingPropUploadFile);
        });

        if (typeof window.openModal === 'function') {
            window.openModal('modalPropPhotoUpload');
        }
    };

    window.cancelPropPhotoUpload = function () {
        pendingPropUploadFile = null;
        const fileInput = document.getElementById('propPhotoFileInput');
        if (fileInput) fileInput.value = '';
        if (typeof window.closeModal === 'function') {
            window.closeModal('modalPropPhotoUpload');
        }
    };

    window.submitPropPhotoUpload = async function () {
        if (!pendingPropUploadFile || !currentPropUnitId) {
            showPropToast('Berkas foto tidak ditemukan.', true);
            return;
        }

        const titleInput = document.getElementById('mpuPhotoTitle');
        const submitBtn = document.getElementById('mpuSubmitBtn');
        const title = (titleInput?.value || '').trim();
        if (!title) {
            showPropToast('Nama / judul foto tidak boleh kosong.', true);
            if (titleInput) titleInput.focus();
            return;
        }

        const galleryContainer = document.getElementById('propGalleryContainer');
        const prevHtml = galleryContainer ? galleryContainer.innerHTML : '';
        if (galleryContainer) {
            galleryContainer.innerHTML = `
                <div class="prop-gallery-uploading-state">
                    <i class="fa-solid fa-spinner fa-spin fa-2x" style="color:#0284c7; margin-bottom:8px;"></i>
                    <div style="font-size:0.82rem; font-weight:700; color:#0f172a;">Menyimpan foto ke database...</div>
                    <div style="font-size:0.72rem; color:#64748b; margin-top:2px;">${escapeHtml(title)}</div>
                </div>
            `;
        }

        const uploadBtn = document.getElementById('btnPropUploadPhoto');
        if (uploadBtn) uploadBtn.disabled = true;
        if (submitBtn) submitBtn.disabled = true;

        try {
            const formData = new FormData();
            formData.append('asset_id', currentPropUnitId);
            formData.append('kind', 'photo');
            formData.append('file', pendingPropUploadFile);
            formData.append('title', title);
            formData.append('angle', pendingPropUploadAngle || 'Other');

            const response = await fetch('api/asset_files.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            });

            const result = await response.json().catch(() => null);

            if (!response.ok || !result || result.status !== 'success') {
                throw new Error(result?.message || 'Gagal menyimpan foto ke database.');
            }

            if (typeof window.closeModal === 'function') {
                window.closeModal('modalPropPhotoUpload');
            }
            pendingPropUploadFile = null;
            showPropToast('Foto berhasil diunggah dengan format standar dan disimpan ke database!');
            await window.reloadPropGallery(currentPropUnitId);
        } catch (error) {
            console.error('Upload foto unit gagal:', error);
            showPropToast(error.message || 'Terjadi kesalahan saat mengunggah foto.', true);
            if (galleryContainer && prevHtml) {
                galleryContainer.innerHTML = prevHtml;
            }
        } finally {
            if (uploadBtn) uploadBtn.disabled = false;
            if (submitBtn) submitBtn.disabled = false;
            const fileInput = document.getElementById('propPhotoFileInput');
            if (fileInput) fileInput.value = '';
        }
    };

    /**
     * Reload Gallery Photos for an Asset
     */
    window.reloadPropGallery = async function (assetId) {
        if (!assetId) return;
        try {
            const response = await fetch(`api/unit_properties.php?asset_id=${encodeURIComponent(assetId)}`, {
                credentials: 'same-origin',
                cache: 'no-store'
            });
            const result = await response.json();
            if (response.ok && result.status === 'success' && result.data?.asset) {
                currentPropPayload = result.data;
                const photoRows = Array.isArray(result.data.asset.gallery_photos) ? result.data.asset.gallery_photos : [];
                renderGallerySection(photoRows);
            }
        } catch (e) {
            console.warn('Gagal memuat ulang galeri:', e);
        }
    };

    /**
     * Delete Photo from Database and Server
     */
    window.deletePropPhoto = async function (photoId) {
        if (!photoId) return;
        if (!confirm('Apakah Anda yakin ingin menghapus foto ini dari galeri dan database?')) {
            return;
        }
        try {
            const response = await fetch(`api/asset_files.php?kind=photo&photo_id=${encodeURIComponent(photoId)}`, {
                method: 'DELETE',
                credentials: 'same-origin'
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result || result.status !== 'success') {
                throw new Error(result?.message || 'Gagal menghapus foto.');
            }
            if (typeof window.closeModal === 'function') {
                window.closeModal('modalPropPhotoPreview');
            }
            showPropToast('Foto berhasil dihapus dari database.');
            if (currentPropUnitId) {
                await window.reloadPropGallery(currentPropUnitId);
            }
        } catch (err) {
            showPropToast(err.message || 'Gagal menghapus foto.', true);
        }
    };

    window.togglePropPhotoEdit = function (show) {
        const panel = document.getElementById('mplEditPanel');
        const titleInput = document.getElementById('mplEditTitleInput');
        const cardsContainer = document.getElementById('mplEditAngleCards');
        if (!panel) return;
        const shouldShow = typeof show === 'boolean' ? show : panel.hidden;
        panel.hidden = !shouldShow;
        if (shouldShow && currentLightboxPhoto) {
            editLightboxAngle = currentLightboxPhoto.angle || 'Other';
            if (titleInput) {
                titleInput.value = currentLightboxPhoto.title || '';
            }
            renderAngleHighlightCards(cardsContainer, editLightboxAngle, (preset) => {
                editLightboxAngle = preset.angle;
                if (titleInput) {
                    titleInput.value = preset.label;
                }
            });
            if (titleInput) titleInput.focus();
        }
    };

    window.savePropPhotoEdit = async function () {
        if (!currentLightboxPhoto || !currentLightboxPhoto.photoId) return;
        const titleInput = document.getElementById('mplEditTitleInput');
        const saveBtn = document.getElementById('mplEditSaveBtn');
        const newTitle = (titleInput?.value || '').trim();
        if (!newTitle) {
            showPropToast('Nama / judul foto tidak boleh kosong.', true);
            if (titleInput) titleInput.focus();
            return;
        }
        if (saveBtn) saveBtn.disabled = true;
        try {
            const formData = new FormData();
            formData.append('action', 'update_photo');
            formData.append('photo_id', String(currentLightboxPhoto.photoId));
            formData.append('angle', editLightboxAngle || 'Other');
            formData.append('title', newTitle);

            const response = await fetch('api/asset_files.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin'
            });
            const result = await response.json().catch(() => null);
            if (!response.ok || !result || result.status !== 'success') {
                throw new Error(result?.message || 'Gagal memperbarui detail foto.');
            }

            currentLightboxPhoto.title = result.photo_title || newTitle;
            currentLightboxPhoto.angle = result.photo_angle || editLightboxAngle;

            const titleEl = document.getElementById('mplPhotoTitle');
            const angleEl = document.getElementById('mplPhotoAngle');
            if (titleEl) titleEl.textContent = currentLightboxPhoto.title;
            if (angleEl) angleEl.textContent = currentLightboxPhoto.angle;

            window.togglePropPhotoEdit(false);
            showPropToast('Detail foto berhasil diperbarui!');
            if (currentPropUnitId) {
                await window.reloadPropGallery(currentPropUnitId);
            }
        } catch (err) {
            showPropToast(err.message || 'Gagal memperbarui detail foto.', true);
        } finally {
            if (saveBtn) saveBtn.disabled = false;
        }
    };

    /**
     * Modal Controller: Photo Lightbox Preview
     */
    window.openPropPhotoLightbox = function (photoUrl, title, angle, uploadedAt, photoId) {
        const imgEl = document.getElementById('mplPreviewImg');
        const titleEl = document.getElementById('mplPhotoTitle');
        const angleEl = document.getElementById('mplPhotoAngle');
        const dateEl = document.getElementById('mplPhotoDate');
        const downloadBtn = document.getElementById('mplDownloadBtn');
        const editBtn = document.getElementById('mplEditBtn');
        const deleteBtn = document.getElementById('mplDeleteBtn');
        const editPanel = document.getElementById('mplEditPanel');

        currentLightboxPhoto = {
            photoId: photoId || null,
            photoUrl,
            title: title || 'Foto Unit',
            angle: angle || 'Other',
            uploadedAt: uploadedAt || ''
        };

        if (editPanel) editPanel.hidden = true;
        if (imgEl) imgEl.src = photoUrl;
        if (titleEl) titleEl.textContent = currentLightboxPhoto.title;
        if (angleEl) angleEl.textContent = currentLightboxPhoto.angle;
        if (dateEl) dateEl.textContent = uploadedAt ? `Diunggah: ${uploadedAt}` : '';
        if (downloadBtn) {
            downloadBtn.href = photoUrl;
            downloadBtn.target = '_blank';
        }

        if (editBtn) {
            if (photoId) {
                editBtn.style.display = 'inline-flex';
                editBtn.onclick = function () {
                    window.togglePropPhotoEdit();
                };
            } else {
                editBtn.style.display = 'none';
            }
        }

        if (deleteBtn) {
            if (photoId) {
                deleteBtn.style.display = 'inline-flex';
                deleteBtn.onclick = function () {
                    window.deletePropPhoto(photoId);
                };
            } else {
                deleteBtn.style.display = 'none';
            }
        }

        if (typeof window.openModal === 'function') {
            window.openModal('modalPropPhotoPreview');
        }
    };

    /**
     * Return back to previous view
     */
    window.backFromUnitProperties = function () {
        const target = previousViewName || 'dashboard';
        if (typeof window.showView === 'function') {
            window.showView(target, target.toUpperCase(), `menu-${target}`);
        } else {
            document.querySelectorAll('.view-section').forEach(el => el.classList.remove('active'));
            const prevEl = document.getElementById('view-' + target) || document.getElementById('view-dashboard');
            if (prevEl) prevEl.classList.add('active');
        }
        if (window.history && window.history.replaceState) {
            window.history.replaceState(null, '', `#${target}`);
        }
    };

    /**
     * Print Equipment Spec Sheet
     */
    window.printUnitProperties = function () {
        window.print();
    };

    /**
     * Populate Unit Selector Dropdown
     */
    function populateUnitSelector(selectedId) {
        const selectEl = document.getElementById('propUnitSelector');
        if (!selectEl) return;

        let options = '';
        if (window.globalData && window.globalData.assets && window.globalData.assets.length > 0) {
            window.globalData.assets.forEach(a => {
                const id = String(a.asset_id || a.id || '').trim();
                if (!id) return;
                const isSel = id === selectedId ? 'selected' : '';
                const category = a.category ? ` - ${escapeHtml(a.category)}` : '';
                const location = a.location ? ` (${escapeHtml(a.location)})` : '';
                options += `<option value="${escapeHtml(id)}" ${isSel}>${escapeHtml(id)}${category}${location}</option>`;
            });
        } else {
            options = '<option value="">Data aset belum tersedia</option>';
        }
        selectEl.innerHTML = options;
    }

    function emptyTableRow(colspan, message) {
        return `<tr><td colspan="${colspan}" style="text-align:center; padding:18px; color:#64748b;">${escapeHtml(message)}</td></tr>`;
    }

    function renderPropertiesLoading(assetId) {
        document.querySelectorAll('.prop-render-unit-id').forEach(el => { el.textContent = assetId; });
        const listEl = document.getElementById('propSpecListGrid');
        if (listEl) listEl.innerHTML = '<div style="grid-column:1/-1; padding:22px; text-align:center; color:#64748b;">Memuat data asli unit...</div>';
        [
            ['propGpsLogsTableBody', 4], ['propPmPlansTableBody', 7],
            ['propWoTableBody', 7], ['propPartsTableBody', 7],
            ['propOilPapTableBody', 9], ['propP2hTableBody', 7],
            ['propAccidentTableBody', 4]
        ].forEach(([id, colspan]) => {
            const el = document.getElementById(id);
            if (el) el.innerHTML = emptyTableRow(colspan, 'Memuat data unit...');
        });
        const tire = document.getElementById('propTireBlueprint');
        if (tire) tire.innerHTML = '<div style="padding:22px; text-align:center; color:#64748b;">Memuat pemeriksaan ban...</div>';
        ['propGaugeRpm', 'propGaugeCoolant', 'propGaugeOilPress', 'propGaugeVolt'].forEach(id => {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = NO_DATA;
            el.classList.add('prop-gauge-no-data');
            const unit = el.nextElementSibling;
            if (unit?.classList.contains('prop-gauge-unit')) unit.hidden = true;
        });
    }

    function renderPropertiesError(assetId, message) {
        renderPropertiesLoading(assetId);
        const listEl = document.getElementById('propSpecListGrid');
        if (listEl) listEl.innerHTML = `<div style="grid-column:1/-1; padding:22px; text-align:center; color:#b91c1c;">${escapeHtml(message)}</div>`;
        [
            ['propGpsLogsTableBody', 4], ['propPmPlansTableBody', 7],
            ['propWoTableBody', 7], ['propPartsTableBody', 7],
            ['propOilPapTableBody', 9], ['propP2hTableBody', 7],
            ['propAccidentTableBody', 4]
        ].forEach(([id, colspan]) => {
            const el = document.getElementById(id);
            if (el) el.innerHTML = emptyTableRow(colspan, message);
        });
    }

    /**
     * Render Complete Unit Properties View (Unified Single Page)
     */
    function renderUnitPropertiesData(payload) {
        const asset = payload.asset;
        const assetId = String(asset.asset_id || asset.id || currentPropUnitId || '');

        // 1. Identity & Spec Header
        const unitIdEls = document.querySelectorAll('.prop-render-unit-id');
        unitIdEls.forEach(el => el.textContent = asset.id || assetId);

        const displayModel = asset.make_model || asset.display_model || asset.category || asset.type;
        const modelEl = document.getElementById('propUnitModel');
        if (modelEl) modelEl.textContent = displayData(displayModel);
        const projectEl = document.getElementById('propUnitProject');
        if (projectEl) projectEl.textContent = displayData(asset.project_name);

        const plateEl = document.getElementById('propUnitPlate');
        if (plateEl) plateEl.textContent = displayData(asset.license_plate);

        const snOrChassis = asset.serial_number || asset.chassis_number;
        const serialEl = document.getElementById('propUnitSerial');
        if (serialEl) {
            serialEl.textContent = displayData(snOrChassis);
            if (!asset.serial_number && asset.chassis_number) {
                serialEl.title = `Nomor Rangka (Chassis): ${asset.chassis_number}`;
            }
        }
        const hullOrAlias = asset.hull_number || asset.alias_name;
        const hullEl = document.getElementById('propUnitHull');
        if (hullEl) hullEl.textContent = displayData(hullOrAlias);

        const iconBox = document.getElementById('propCategoryIcon');
        if (iconBox) {
            const cat = (asset.category || '').toLowerCase();
            if (cat.includes('excavator')) iconBox.innerHTML = '<i class="fa-solid fa-person-digging"></i>';
            else if (cat.includes('grader')) iconBox.innerHTML = '<i class="fa-solid fa-road"></i>';
            else if (cat.includes('compactor') || cat.includes('vibro')) iconBox.innerHTML = '<i class="fa-solid fa-compact-disc"></i>';
            else if (cat.includes('dozer')) iconBox.innerHTML = '<i class="fa-solid fa-tractor"></i>';
            else iconBox.innerHTML = '<i class="fa-solid fa-truck-front"></i>';
        }

        // Status Pill with Pulse
        const statusPill = document.getElementById('propUnitStatusPill');
        if (statusPill) {
            const st = asset.status ? String(asset.status).toUpperCase() : NO_DATA;
            let statusCls = 'operating';
            if (st === 'READY') statusCls = 'ready';
            else if (st === 'STANDBY') statusCls = 'standby';
            else if (st === 'BREAKDOWN') statusCls = 'breakdown';
            else if (st === 'ACCIDENT HOLD' || st.includes('ACCIDENT')) statusCls = 'accident';

            statusPill.className = `prop-status-pill ${statusCls}`;
            statusPill.innerHTML = `<span class="prop-pulse-dot"></span> ${escapeHtml(st)}`;
        }

        // Vitals
        const rawMeter = Number(asset.last_hm_km);
        const hasMeter = Number.isFinite(rawMeter) && rawMeter > 0;
        const hmVal = hasMeter ? rawMeter.toLocaleString('id-ID') : NO_DATA;
        const elVitalHm = document.getElementById('propVitalHm');
        if (elVitalHm) elVitalHm.textContent = hasMeter ? `${hmVal} HM/KM` : hmVal;

        const elVitalLoc = document.getElementById('propVitalLoc');
        if (elVitalLoc) elVitalLoc.textContent = displayData(asset.location || asset.location_name);
        const elVitalLocSub = document.getElementById('propVitalLocSub');
        if (elVitalLocSub) {
            elVitalLocSub.textContent = displayData(asset.location_region || asset.region || asset.location_type || 'Area Proyek');
        }

        const elVitalHealth = document.getElementById('propVitalHealth');
        if (elVitalHealth) elVitalHealth.textContent = 'Memuat...';

        const elVitalNextService = document.getElementById('propVitalNextService');
        if (elVitalNextService) elVitalNextService.textContent = asset.next_service_due_hm_km != null
            ? `${Number(asset.next_service_due_hm_km).toLocaleString('id-ID')} ${asset.service_interval_unit || 'HM'} · Est. ${asset.next_service_estimated_date || NO_DATA}`
            : NO_DATA;

        // SECTION 1: Top Live Map & Telemetry CANbus
        renderTopLocationAndTelemetry(asset, payload);

        // SECTION 2: Technical Specifications Listing (Non-Card)
        renderTechnicalSpecsListing(asset, payload.calculated || {});

        // SECTION 3: Maintenance Plans, WOs & Spare Parts
        renderMaintenanceAndWorkOrders(payload);

        // SECTION 4: Diagnostics, 10-Tire Diagram, Oil PAP & P2H
        renderDiagnosticsAndTires(payload);
    }

    /**
     * Render SECTION 1: Top Live Map & Telemetry CANbus
     */
    /**
     * Resolve Unit Position: Exact GPS ping or Fallback to Site Location / Area Estimate
     */
    function resolveUnitPropertiesLocation(asset, payload) {
        // 1. Check exact individual GPS logs (telemetry ping)
        const gpsLogs = Array.isArray(payload?.gps_logs) ? payload.gps_logs : [];
        const latestGps = gpsLogs[0] || null;
        const rawLiveLat = latestGps?.latitude ?? asset?.last_latitude;
        const rawLiveLng = latestGps?.longitude ?? asset?.last_longitude;
        const liveLat = (rawLiveLat === null || rawLiveLat === undefined || rawLiveLat === '') ? NaN : Number(rawLiveLat);
        const liveLng = (rawLiveLng === null || rawLiveLng === undefined || rawLiveLng === '') ? NaN : Number(rawLiveLng);

        if (Number.isFinite(liveLat) && Number.isFinite(liveLng) && liveLat >= -90 && liveLat <= 90 && liveLng >= -180 && liveLng <= 180) {
            return {
                lat: liveLat,
                lng: liveLng,
                isEstimated: false,
                source: 'GPS Live Individual',
                siteName: asset?.location_name || asset?.location || 'Site Lapangan',
                radius: null
            };
        }

        // 2. Fallback to Site Center Coordinates from API (site_latitude, site_longitude)
        const siteLat = (asset?.site_latitude === null || asset?.site_latitude === undefined || asset?.site_latitude === '') ? NaN : Number(asset.site_latitude);
        const siteLng = (asset?.site_longitude === null || asset?.site_longitude === undefined || asset?.site_longitude === '') ? NaN : Number(asset.site_longitude);
        const locName = String(asset?.location_name || asset?.location || asset?.raw_location_notes || '').trim() || 'Yard KM 12 Duri';

        if (Number.isFinite(siteLat) && Number.isFinite(siteLng) && siteLat >= -90 && siteLat <= 90 && siteLng >= -180 && siteLng <= 180) {
            return {
                lat: siteLat,
                lng: siteLng,
                isEstimated: true,
                source: `Estimasi Lokasi Site (${locName})`,
                siteName: locName,
                radius: 450
            };
        }

        // 3. Fallback to Master Site Location Reference
        const masterCoords = {
            'Yard KM 12 Duri': { lat: 1.2854600, lng: 101.2185700, radius: 450, type: 'Main Operations Yard' },
            'Yard Duri': { lat: 1.2854300, lng: 101.2185400, radius: 500, type: 'Operations Yard' },
            'Workshop Bay KM 12': { lat: 1.2789000, lng: 101.2112000, radius: 400, type: 'Maintenance Workshop' },
            'Borrow Pit Harapan Baru': { lat: 1.3124500, lng: 101.2451200, radius: 600, type: 'Borrow Pit' },
            'Site Alpha Duri': { lat: 1.2991000, lng: 101.2311000, radius: 700, type: 'Pit Area' },
            'Minas Field Project': { lat: 0.7321400, lng: 101.4421100, radius: 800, type: 'Project Site' },
            'Site Celcin': { lat: 1.3012000, lng: 101.1984000, radius: 500, type: 'Borrow Pit' },
            'Site Bangko': { lat: 1.7321000, lng: 100.8214000, radius: 700, type: 'Project Site' },
            'Site NDD': { lat: 1.3054000, lng: 101.2215000, radius: 600, type: 'Project Site' },
            'Yard Prabumulih': { lat: -3.4354200, lng: 104.2384500, radius: 650, type: 'Operations Yard' },
            'Lahat Project': { lat: -3.7850000, lng: 103.5416000, radius: 700, type: 'Project Site' },
            'PKB PEKANBARU Branch': { lat: 0.5070680, lng: 101.4477790, radius: 350, type: 'Branch Office' },
            'Head Office Pekanbaru': { lat: 0.5070680, lng: 101.4477790, radius: 350, type: 'Branch Office' },
            'PLB PALEMBANG Branch': { lat: -2.9760740, lng: 104.7754310, radius: 400, type: 'Branch Office' },
            'Site Sunter Area Stadium': { lat: -6.1451200, lng: 106.8741500, radius: 500, type: 'Project Site' },
            'MDN MEDAN Branch': { lat: 3.5951960, lng: 98.6722230, radius: 400, type: 'Branch Office' },
            'SMG SEMARANG Rep Office': { lat: -6.9666670, lng: 110.4166640, radius: 300, type: 'Rep Office' }
        };

        if (masterCoords[locName]) {
            const m = masterCoords[locName];
            return {
                lat: m.lat,
                lng: m.lng,
                isEstimated: true,
                source: `Estimasi Lokasi Site (${locName})`,
                siteName: locName,
                radius: m.radius || 450
            };
        }

        // 4. Known site pattern matching only (never fabricate random hash coordinates)
        const lower = locName.toLowerCase();
        let anchor = null;
        let matchedName = null;

        if (lower.includes('km 12') || lower.includes('km12') || lower.includes('workshop')) {
            anchor = masterCoords['Workshop Bay KM 12'];
            matchedName = 'Workshop Bay KM 12';
        } else if (lower.includes('harapan baru') || lower.includes('bropit') || lower.includes('b.pit')) {
            anchor = masterCoords['Borrow Pit Harapan Baru'];
            matchedName = 'Borrow Pit Harapan Baru';
        } else if (lower.includes('prabumulih')) {
            anchor = masterCoords['Yard Prabumulih'];
            matchedName = 'Yard Prabumulih';
        } else if (lower.includes('lahat')) {
            anchor = masterCoords['Lahat Project'];
            matchedName = 'Lahat Project';
        } else if (lower.includes('minas')) {
            anchor = masterCoords['Minas Field Project'];
            matchedName = 'Minas Field Project';
        } else if (lower.includes('sunter')) {
            anchor = masterCoords['Site Sunter Area Stadium'];
            matchedName = 'Site Sunter Area Stadium';
        } else if (lower.includes('pekanbaru')) {
            anchor = masterCoords['PKB PEKANBARU Branch'];
            matchedName = 'PKB PEKANBARU Branch';
        } else if (lower.includes('palembang')) {
            anchor = masterCoords['PLB PALEMBANG Branch'];
            matchedName = 'PLB PALEMBANG Branch';
        } else if (lower.includes('bangko')) {
            anchor = masterCoords['Site Bangko'];
            matchedName = 'Site Bangko';
        } else if (lower.includes('ndd')) {
            anchor = masterCoords['Site NDD'];
            matchedName = 'Site NDD';
        } else if (lower.includes('celcin')) {
            anchor = masterCoords['Site Celcin'];
            matchedName = 'Site Celcin';
        }

        if (!anchor) {
            return {
                lat: null,
                lng: null,
                isEstimated: false,
                source: 'Koordinat lokasi belum tersedia',
                siteName: locName || 'Lokasi belum ditetapkan',
                radius: null
            };
        }

        return {
            lat: anchor.lat,
            lng: anchor.lng,
            isEstimated: true,
            source: `Estimasi Area Site (${locName || matchedName})`,
            siteName: locName || matchedName,
            radius: anchor.radius || 450
        };
    }

    /**
     * Render SECTION 1: Top Live Map & Telemetry CANbus
     */
    function renderTopLocationAndTelemetry(asset, payload) {
        const gpsLogs = Array.isArray(payload.gps_logs) ? payload.gps_logs : [];
        const posInfo = resolveUnitPropertiesLocation(asset, payload);

        const gpsStatus = payload.gps_status || null;
        setTimeout(() => initPropertiesMap(
            posInfo,
            asset,
            gpsLogs,
            gpsStatus
        ), 100);

        const canbus = payload.canbus || {};
        const gaugeValues = {
            propGaugeRpm: canbus.engine_rpm,
            propGaugeCoolant: canbus.coolant_temperature_c,
            propGaugeOilPress: canbus.oil_pressure_bar,
            propGaugeVolt: canbus.alternator_voltage
        };
        Object.entries(gaugeValues).forEach(([id, value]) => {
            const el = document.getElementById(id);
            if (!el) return;
            const missing = value == null || value === '';
            el.textContent = missing ? NO_DATA : value;
            el.classList.toggle('prop-gauge-no-data', missing);
            const unit = el.nextElementSibling;
            if (unit?.classList.contains('prop-gauge-unit')) unit.hidden = missing;
        });

        const tbGps = document.getElementById('propGpsLogsTableBody');
        if (tbGps) {
            tbGps.innerHTML = gpsLogs.length
                ? gpsLogs.map(log => {
                    const ignition = displayData(log.ignition_status);
                    const badgeClass = ignition === 'ON' ? 'pass' : (ignition === 'IDLING' ? 'warning' : 'fail');
                    const speed = log.speed_kmh == null ? NO_DATA : `${Number(log.speed_kmh).toLocaleString('id-ID')} km/h`;
                    return `<tr>
                        <td><strong>${escapeHtml(formatDisplayDateTime(log.recorded_at))}</strong></td>
                        <td>${escapeHtml(log.latitude)}, ${escapeHtml(log.longitude)}</td>
                        <td>${escapeHtml(speed)}</td>
                        <td><span class="p2h-badge ${badgeClass}">${escapeHtml(ignition)}</span></td>
                    </tr>`;
                }).join('')
                : emptyTableRow(4, posInfo?.isEstimated
                    ? `Telemetri GPS individual belum aktif - posisi peta menggunakan estimasi radius area site (${escapeHtml(posInfo.siteName)})`
                    : NO_DATA);
        }

        // BAST Movements History Table
        const tbMov = document.getElementById('propMovementTableBody');
        if (tbMov) {
            const movements = Array.isArray(payload.movements) ? payload.movements : [];
            if (movements.length > 0) {
                tbMov.innerHTML = movements.map(m => {
                    const dest = m.to_location || asset.location || 'Yard Duri';
                    const orig = m.from_location || 'Lokasi Awal';
                    const noteText = m.notes ? escapeHtml(m.notes) : 'Mobilisasi unit untuk operasional site.';
                    const printBtn = m.movement_id
                        ? `<a href="api/asset_movement_document.php?movement_id=${encodeURIComponent(m.movement_id)}" target="_blank" class="btn btn-sm btn-outline-secondary" style="font-size:0.7rem; padding:2px 7px; margin-left:6px; border-radius:4px; text-decoration:none; display:inline-flex; align-items:center; gap:4px;" title="Cetak Surat Jalan / BAST Mutasi"><i class="fa-solid fa-print"></i> BAST</a>`
                        : '';
                    return `
                        <tr>
                            <td><strong>${escapeHtml(m.bast_number || '-')}</strong>${printBtn}</td>
                            <td>${escapeHtml(formatDisplayDate(m.movement_date))}</td>
                            <td>${escapeHtml(orig)} &rarr; <a href="javascript:void(0)" class="site-prop-hover-link" onclick="window.openSiteProperties('${escapeHtml(dest)}', 'unit-properties'); return false;" title="Buka Detail Lembar Site ${escapeHtml(dest)}"><span class="site-name-text">${escapeHtml(dest)}</span> <i class="fa-solid fa-arrow-up-right-from-square site-prop-hover-icon"></i></a></td>
                            <td>${noteText}</td>
                            <td><span class="p2h-badge pass">Tercatat</span></td>
                        </tr>
                    `;
                }).join('');
            } else {
                const locName = asset.location || asset.location_name || 'Lokasi belum ditetapkan';
                tbMov.innerHTML = emptyTableRow(5, `Belum ada riwayat mutasi resmi tercatat. Lokasi aktif saat ini: ${locName}`);
            }
        }
    }

    /**
     * Render SECTION 2: Technical Specifications Listing (Non-Card Format)
     */
    function renderTechnicalSpecsListing(asset, calculated) {
        const value = raw => displayData(raw);
        const metric = raw => raw == null
            ? NO_DATA
            : `${Number(raw).toLocaleString('id-ID', { maximumFractionDigits: 2 })} Jam`;
        const row = (leftIcon, leftLabel, leftValue, rightIcon, rightLabel, rightValue) => `
            <div class="prop-spec-row">
                <div class="prop-spec-cell"><div class="prop-spec-label"><i class="fa-solid ${leftIcon}"></i> ${escapeHtml(leftLabel)}</div><div class="prop-spec-val">${escapeHtml(value(leftValue))}</div></div>
                <div class="prop-spec-cell"><div class="prop-spec-label"><i class="fa-solid ${rightIcon}"></i> ${escapeHtml(rightLabel)}</div><div class="prop-spec-val">${escapeHtml(value(rightValue))}</div></div>
            </div>`;
        const listEl = document.getElementById('propSpecListGrid');
        if (!listEl) return;
        const activeKtr = asset.active_contract;
        const ktrDisplay = activeKtr ? `${activeKtr.project} (${activeKtr.contract_number})` : null;
        const targetHoursDisplay = activeKtr && activeKtr.target_hours ? `${Number(activeKtr.target_hours).toLocaleString('id-ID')} Jam / Bulan` : null;
        const modelDisplay = asset.make_model || asset.display_model || asset.category || asset.type;
        const serialDisplay = asset.serial_number || (asset.chassis_number ? `Rangka: ${asset.chassis_number}` : null);
        const locDisplay = asset.operational_position || asset.location_name || asset.raw_location_notes;
        const legalLocations = [
            asset.stnk_location ? `STNK: ${asset.stnk_location}` : null,
            asset.bpkb_location ? `BPKB: ${asset.bpkb_location}` : null
        ].filter(Boolean).join(' | ');

        listEl.innerHTML = [
            row('fa-truck', 'Tipe & Kategori Alat', asset.category || asset.type, 'fa-tag', 'Merek / Model Unit', modelDisplay),
            row('fa-barcode', 'Nomor Seri (SN) / Rangka', serialDisplay, 'fa-id-card', 'Nomor Polisi (No. Pol)', asset.license_plate),
            row('fa-shield-halved', 'Garansi (Warranty)', (asset.warranty === 'Warranty (Tidak Ada HM)' || (typeof asset.warranty === 'string' && asset.warranty.toLowerCase() === 'warranty (tidak ada hm)')) ? 'Warranty' : asset.warranty, 'fa-fingerprint', 'Nomor Rangka (Chassis)', asset.chassis_number),
            row('fa-building-shield', 'Status Kepemilikan', asset.ownership, 'fa-handshake', 'Kontrak Sewa Aktif', ktrDisplay),
            row('fa-calendar-check', 'Tahun Pembuatan Unit', asset.year_manufacture, 'fa-stopwatch-20', 'Target Jam Operasi Kontrak', targetHoursDisplay),
            row('fa-location-dot', 'Wilayah / Posisi Operasional', locDisplay, 'fa-building-flag', 'Cabang Administrasi', asset.sub_group_branch),
            row('fa-file-shield', 'Penyimpanan Dokumen Fisik', legalLocations || null, 'fa-shop', 'Vendor / Agen Dealer', asset.dealer),
            row('fa-gears', 'Model Mesin (Powertrain)', asset.engine_model, 'fa-weight-hanging', 'Kapasitas Muatan / GVW', asset.capacity || asset.payload_gvw),
            row('fa-heart-pulse', 'Mean Time Between Failures (MTBF)', metric(calculated.mtbf_hours), 'fa-stopwatch', 'Mean Time to Repair (MTTR)', metric(calculated.mttr_hours))
        ].join('');
    }

    /**
     * Leaflet Map Initializer for Properties
     */
    function initPropertiesMap(posInfo, asset, gpsLogs, gpsStatus = null) {
        const mapContainer = document.getElementById('propUnitMap');
        if (!mapContainer || typeof window.L === 'undefined') return;

        if (propMapInstance) {
            try {
                propMapInstance.remove();
            } catch (e) {
                console.warn('Map cleanup warning:', e);
            }
            propMapInstance = null;
        }

        if (!posInfo || !Number.isFinite(posInfo.lat) || !Number.isFinite(posInfo.lng)) {
            mapContainer.innerHTML = `<div style="height:100%; display:flex; align-items:center; justify-content:center; color:#64748b; text-align:center; padding:24px;">${NO_DATA}</div>`;
            return;
        }

        const { lat, lng, isEstimated, siteName, radius } = posInfo;
        const badgeContainer = document.getElementById('propMapStatusBadge');
        const sigStatus = gpsStatus?.signal_status || (isEstimated ? 'NO_GPS' : 'GPS_LIVE');
        const sigLabel = gpsStatus?.signal_label || (isEstimated ? `Estimasi Area: ${siteName}` : 'GPS Live Individual');
        const sigSource = gpsStatus?.source_label || (isEstimated ? 'Estimasi Radius Site' : 'Telemetri GPS');
        const sigRecorded = gpsStatus?.recorded_at || asset.gps_updated_at || null;
        const sigReceived = gpsStatus?.received_at || asset.gps_received_at || null;
        const sigMovement = gpsStatus?.last_movement_at || asset.gps_last_movement_at || null;
        const badgeStyles = {
            GPS_LIVE: 'background:#dcfce7; color:#15803d; border:1px solid #bbf7d0;',
            GPS_STALE: 'background:#fef3c7; color:#b45309; border:1px solid #fde68a;',
            GPS_LOST: 'background:#fee2e2; color:#b91c1c; border:1px solid #fecaca;',
            MANUAL_POSITION: 'background:#ede9fe; color:#6d28d9; border:1px solid #ddd6fe;',
            NO_GPS: 'background:#fef3c7; color:#b45309; border:1px solid #fde68a;'
        };
        const badgeStyle = badgeStyles[sigStatus] || badgeStyles.NO_GPS;
        const badgeIcon = sigStatus === 'MANUAL_POSITION' ? 'fa-map-pin' : (isEstimated ? 'fa-location-crosshairs' : 'fa-satellite-dish');
        if (badgeContainer) {
            badgeContainer.innerHTML = `<span style="display:inline-flex; align-items:center; gap:5px; font-size:0.75rem; font-weight:700; padding:2px 8px; border-radius:12px; ${badgeStyle}" title="${escapeHtml(sigSource)}"><i class="fa-solid ${badgeIcon}"></i> ${escapeHtml(isEstimated ? `Estimasi Area: ${siteName}` : sigLabel)}</span>`;
        }

        try {
            mapContainer.innerHTML = '';
            propMapInstance = L.map('propUnitMap', {
                zoomControl: true,
                attributionControl: false
            }).setView([lat, lng], isEstimated ? 14 : 15);

            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                maxZoom: 19
            }).addTo(propMapInstance);

            if (isEstimated && radius) {
                L.circle([lat, lng], {
                    radius: radius,
                    color: '#d97706',
                    fillColor: '#f59e0b',
                    fillOpacity: 0.12,
                    weight: 2,
                    dashArray: '5, 5'
                }).addTo(propMapInstance).bindTooltip(`Estimasi Radius Area Site: ${escapeHtml(siteName)} (&plusmn;${radius}m)`, { sticky: true });
            }

            if (!isEstimated) {
                const trailPoints = (gpsLogs || [])
                    .map(log => [Number(log.latitude), Number(log.longitude)])
                    .filter(point => Number.isFinite(point[0]) && Number.isFinite(point[1]))
                    .reverse();
                if (trailPoints.length > 1) {
                    L.polyline(trailPoints, { color: '#0284c7', weight: 4, opacity: 0.8 }).addTo(propMapInstance);
                }
            }

            const markerBg = isEstimated ? '#d97706' : '#0284c7';
            const markerIcon = isEstimated ? 'fa-location-crosshairs' : 'fa-truck-front';

            const customIcon = L.divIcon({
                className: 'prop-map-unit-marker',
                html: `
                    <div style="background:${markerBg}; color:#fff; padding:4px 8px; border-radius:6px; font-weight:800; font-size:11px; font-family:'JetBrains Mono',monospace; box-shadow:0 3px 8px rgba(0,0,0,0.3); border:2px solid #fff; white-space:nowrap; display:flex; align-items:center; gap:4px;">
                        <i class="fa-solid ${markerIcon}"></i> ${escapeHtml(asset.asset_id || asset.id)}
                    </div>
                `,
                iconSize: [80, 30],
                iconAnchor: [40, 15]
            });

            const popupHtml = `
                <div style="font-family:sans-serif; min-width:230px; font-size:12px; line-height:1.45; padding-top:2px;">
                    <div style="font-weight:800; font-size:13px; color:#0f172a; margin-bottom:6px; display:flex; align-items:center; justify-content:space-between; gap:8px; padding-right:12px;">
                        <span>${escapeHtml(asset.asset_id || asset.id)}</span>
                        <div style="display:flex; align-items:center; gap:6px;">
                            ${isEstimated ? `
                                <div class="prop-map-info-wrapper">
                                    <span class="prop-map-info-btn" role="button" tabindex="0" title="Telemetri GPS eksak unit belum aktif. Titik koordinat diproyeksikan dari estimasi radius operasional site ${escapeHtml(siteName)}." aria-label="Informasi Estimasi Site">
                                        <i class="fa-solid fa-circle-info"></i>
                                    </span>
                                    <div class="prop-map-info-popover">
                                        <div style="font-weight:700; color:#fbbf24; margin-bottom:3px; display:flex; align-items:center; gap:4px;">
                                            <i class="fa-solid fa-compass"></i> Estimasi Radius Site
                                        </div>
                                        Telemetri GPS eksak unit belum aktif. Titik koordinat diproyeksikan dari estimasi radius operasional site <b>${escapeHtml(siteName)}</b>.
                                    </div>
                                </div>
                            ` : ''}
                            <span style="font-size:10px; font-weight:700; padding:2px 6px; border-radius:4px; ${isEstimated ? 'background:#fef3c7; color:#92400e; border:1px solid #fde68a;' : 'background:#dcfce7; color:#166534;'}">
                                ${isEstimated ? '<i class="fa-solid fa-compass"></i> Estimasi Site' : '<i class="fa-solid fa-satellite-dish"></i> GPS Aktif'}
                            </span>
                        </div>
                    </div>
                    <div style="color:#475569; margin-bottom:3px;"><strong>Model:</strong> ${escapeHtml(displayData(asset.make_model))}</div>
                    <div style="color:#475569; margin-bottom:3px;"><strong>Site / Lokasi:</strong> ${escapeHtml(siteName)}</div>
                    <div style="color:#475569; margin-bottom:3px;"><strong>Status:</strong> <span style="font-weight:700;">${escapeHtml(asset.status || 'READY')}</span></div>
                    <div style="color:#475569; margin-bottom:3px;"><strong>Sumber Posisi:</strong> ${escapeHtml(sigSource)}</div>
                    ${sigRecorded ? `<div style="color:#475569; margin-bottom:2px;"><strong>Waktu Kejadian:</strong> ${escapeHtml(sigRecorded)}</div>` : ''}
                    ${sigReceived ? `<div style="color:#475569; margin-bottom:2px;"><strong>Waktu Diterima:</strong> ${escapeHtml(sigReceived)}</div>` : ''}
                    ${sigMovement ? `<div style="color:#475569; margin-bottom:6px;"><strong>Pergerakan Terakhir:</strong> ${escapeHtml(sigMovement)}</div>` : ''}
                    ${!isEstimated ? `
                        <div style="font-size:10.5px; color:#15803d; margin-bottom:6px;"><i class="fa-solid fa-circle-check"></i> Posisi diperoleh dari ${escapeHtml(sigLabel)}.</div>
                    ` : ''}
                    <div style="display:flex; justify-content:flex-end;">
                        <a href="https://www.google.com/maps?q=${lat.toFixed(6)},${lng.toFixed(6)}" target="_blank" rel="noopener" style="display:inline-flex; align-items:center; gap:4px; font-size:11px; color:#0284c7; text-decoration:none; font-weight:600;">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Google Maps
                        </a>
                    </div>
                </div>
            `;

            L.marker([lat, lng], { icon: customIcon })
                .bindPopup(popupHtml)
                .addTo(propMapInstance)
                .openPopup();

            setTimeout(() => {
                if (propMapInstance) propMapInstance.invalidateSize();
            }, 200);
        } catch (err) {
            console.warn('Leaflet initialization exception:', err);
        }
    }

    /**
     * Render SECTION 3: Maintenance Plans, WOs & Spare Parts
     */
    function renderMaintenanceAndWorkOrders(payload) {
        const pmPlans = Array.isArray(payload.pm_plans) ? payload.pm_plans : [];
        const workOrders = Array.isArray(payload.work_orders) ? payload.work_orders : [];
        const partUsage = Array.isArray(payload.part_usage) ? payload.part_usage : [];
        const formatMeter = value => value == null ? NO_DATA : Number(value).toLocaleString('id-ID');
        const formatMoney = value => value == null
            ? NO_DATA
            : new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(Number(value));
        const statusBadge = status => {
            const normalized = displayData(status);
            const upper = normalized.toUpperCase();
            const cls = ['CLOSED', 'COMPLETED'].includes(upper) ? 'pass'
                : (['DUE_SOON', 'IN PROGRESS', 'WAITING PART', 'TESTING'].includes(upper) ? 'warning'
                    : (['OVERDUE', 'CANCELLED'].includes(upper) ? 'fail' : ''));
            return `<span class="p2h-badge ${cls}">${escapeHtml(normalized)}</span>`;
        };

        const tbPmLive = document.getElementById('propPmPlansTableBody');
        if (tbPmLive) {
            tbPmLive.innerHTML = pmPlans.length
                ? pmPlans.map(plan => {
                    const hasTarget = Number(plan.target_due_hm) > 0;
                    const hasCurrent = Number(plan.current_smr) > 0;
                    const delta = hasTarget && hasCurrent
                        ? Number(plan.target_due_hm) - Number(plan.current_smr)
                        : null;
                    const deltaLabel = delta == null ? NO_DATA : `${delta > 0 ? '+' : ''}${delta.toLocaleString('id-ID')} HM`;
                    return `<tr>
                        <td><strong>PM ${escapeHtml(plan.interval_hm)} HM</strong></td>
                        <td>${escapeHtml(plan.interval_hm)} Jam</td>
                        <td>${Number(plan.last_service_hm) > 0 ? `${formatMeter(plan.last_service_hm)} HM` : NO_DATA}</td>
                        <td><strong>${hasTarget ? `${formatMeter(plan.target_due_hm)} HM` : NO_DATA}</strong></td>
                        <td>${escapeHtml(deltaLabel)}</td>
                        <td>${statusBadge(plan.status)}</td>
                        <td>${NO_DATA}</td>
                    </tr>`;
                }).join('')
                : emptyTableRow(7, NO_DATA);
        }

        const canReadCost = payload.permissions ? Boolean(payload.permissions.cost_read) : true;
        const tbWoLive = document.getElementById('propWoTableBody');
        if (tbWoLive) {
            tbWoLive.innerHTML = workOrders.length
                ? workOrders.map(wo => {
                    const issue = wo.repair_action
                        ? `${wo.issue_description || ''} / Tindakan: ${wo.repair_action}`
                        : displayData(wo.issue_description);
                    const downtime = wo.downtime_formatted || (wo.downtime_minutes == null ? NO_DATA : `${wo.downtime_minutes} menit`);
                    const costDisplay = canReadCost ? formatMoney(wo.total_cost) : 'Izin Finance diperlukan';
                    return `<tr>
                        <td><strong>${escapeHtml(wo.wo_id)}</strong></td>
                        <td>${escapeHtml(displayData(wo.maintenance_type))}</td>
                        <td>${escapeHtml(issue)}</td>
                        <td>${escapeHtml(displayData(wo.assigned_mechanic))}</td>
                        <td>${escapeHtml(downtime)}</td>
                        <td>${escapeHtml(costDisplay)}</td>
                        <td>${statusBadge(wo.status)}</td>
                    </tr>`;
                }).join('')
                : emptyTableRow(7, NO_DATA);
        }

        const tbPartsLive = document.getElementById('propPartsTableBody');
        if (tbPartsLive) {
            tbPartsLive.innerHTML = partUsage.length
                ? partUsage.map(item => `<tr>
                    <td><code>${escapeHtml(displayData(item.part_number))}</code></td>
                    <td>${escapeHtml(displayData(item.part_name))}</td>
                    <td>${escapeHtml(displayData(item.category))}</td>
                    <td>${escapeHtml(item.quantity)} ${escapeHtml(item.unit_measure || '')}</td>
                    <td>${NO_DATA}</td>
                    <td>${escapeHtml(displayData(item.reference_number))}</td>
                    <td>${escapeHtml(formatDisplayDate(item.transaction_date))}</td>
                </tr>`).join('')
                : emptyTableRow(7, NO_DATA);
        }
    }

    /**
     * Render SECTION 4: Diagnostics, 10-Tire Diagram, Oil PAP & P2H
     */
    function renderDiagnosticsAndTires(payload) {
        const tires = Array.isArray(payload.tire_inspections) ? payload.tire_inspections : [];
        const oilRows = Array.isArray(payload.oil_analysis) ? payload.oil_analysis : [];
        const inspections = Array.isArray(payload.inspections) ? payload.inspections : [];
        const accidents = Array.isArray(payload.accidents) ? payload.accidents : [];

        const tireBlueprintLive = document.getElementById('propTireBlueprint');
        if (tireBlueprintLive) {
            const assetCategory = String(payload.asset?.category || '').trim();
            const isTracked = ['Excavator', 'Bulldozer', 'Reclaimer Spreader'].includes(assetCategory);

            if (tires.length > 0) {
                const tireMap = {};
                tires.forEach(t => {
                    const pos = String(t.tire_position || '').trim().toUpperCase();
                    tireMap[pos] = t;
                });

                const renderBadge = (posCode, label) => {
                    const tire = tireMap[posCode];
                    if (!tire) return '';
                    const color = String(tire.condition_color || '').toUpperCase();
                    const cls = color === 'RED' ? 'danger' : (color === 'YELLOW' ? 'warning' : 'good');
                    const pressure = Number(tire.air_pressure_psi) > 0 ? `${tire.air_pressure_psi} PSI` : NO_DATA;
                    const tread = Number(tire.tread_depth_mm) > 0 ? `${tire.tread_depth_mm} mm` : NO_DATA;
                    const serial = tire.tire_serial_no ? `SN: ${tire.tire_serial_no}` : '';
                    const inspectDate = tire.inspected_at ? ` | Insp: ${formatDisplayDate(tire.inspected_at)}` : '';
                    const tooltip = `${label || posCode} | ${serial}${inspectDate} | ${pressure} | ${tread}`;
                    return `<div class="prop-tire-badge ${cls}" title="${escapeHtml(tooltip)}">
                        <span class="tire-pos">${escapeHtml(posCode)}</span>
                        <span class="tire-psi">${escapeHtml(pressure)}</span>
                        <span class="tire-rtd">${escapeHtml(tread)}</span>
                    </div>`;
                };

                const hasSteer = Boolean(tireMap['FL'] || tireMap['FR']);
                const hasR1Dual = Boolean(tireMap['R1LO'] || tireMap['R1LI'] || tireMap['R1RI'] || tireMap['R1RO']);
                const hasR1Single = Boolean(tireMap['R1L'] || tireMap['R1R']);
                const hasR2Dual = Boolean(tireMap['R2LO'] || tireMap['R2LI'] || tireMap['R2RI'] || tireMap['R2RO']);
                const hasR2Single = Boolean(tireMap['R2L'] || tireMap['R2R'] || tireMap['RL'] || tireMap['RR']);
                const hasTrailer = Boolean(tireMap['T1LO'] || tireMap['T1LI'] || tireMap['T1RI'] || tireMap['T1RO']);
                const hasSpare = Boolean(tireMap['SPARE']);

                const handledPositions = new Set();
                let axlesHtml = '';

                if (hasSteer) {
                    handledPositions.add('FL');
                    handledPositions.add('FR');
                    axlesHtml += `
                    <div class="prop-tire-axle-row">
                        <div class="prop-axle-line"></div>
                        <div class="prop-axle-label">AXLE 1 (STEER FRONT)</div>
                        <div class="prop-wheel-group">
                            ${renderBadge('FL', 'Depan Kiri (FL)')}
                        </div>
                        <div class="prop-wheel-group">
                            ${renderBadge('FR', 'Depan Kanan (FR)')}
                        </div>
                    </div>`;
                }

                if (hasR1Dual) {
                    ['R1LO', 'R1LI', 'R1RI', 'R1RO'].forEach(p => handledPositions.add(p));
                    axlesHtml += `
                    <div class="prop-tire-axle-row">
                        <div class="prop-axle-line"></div>
                        <div class="prop-axle-label">AXLE 2 (DRIVE MID)</div>
                        <div class="prop-wheel-group">
                            ${renderBadge('R1LO', 'Tengah Luar Kiri (R1LO)')}
                            ${renderBadge('R1LI', 'Tengah Dalam Kiri (R1LI)')}
                        </div>
                        <div class="prop-wheel-group">
                            ${renderBadge('R1RI', 'Tengah Dalam Kanan (R1RI)')}
                            ${renderBadge('R1RO', 'Tengah Luar Kanan (R1RO)')}
                        </div>
                    </div>`;
                } else if (hasR1Single) {
                    ['R1L', 'R1R'].forEach(p => handledPositions.add(p));
                    axlesHtml += `
                    <div class="prop-tire-axle-row">
                        <div class="prop-axle-line"></div>
                        <div class="prop-axle-label">AXLE 2 (MID)</div>
                        <div class="prop-wheel-group">
                            ${renderBadge('R1L', 'Tengah Kiri (R1L)')}
                        </div>
                        <div class="prop-wheel-group">
                            ${renderBadge('R1R', 'Tengah Kanan (R1R)')}
                        </div>
                    </div>`;
                }

                if (hasR2Dual) {
                    ['R2LO', 'R2LI', 'R2RI', 'R2RO'].forEach(p => handledPositions.add(p));
                    axlesHtml += `
                    <div class="prop-tire-axle-row">
                        <div class="prop-axle-line"></div>
                        <div class="prop-axle-label">AXLE 3 (DRIVE REAR)</div>
                        <div class="prop-wheel-group">
                            ${renderBadge('R2LO', 'Belakang Luar Kiri (R2LO)')}
                            ${renderBadge('R2LI', 'Belakang Dalam Kiri (R2LI)')}
                        </div>
                        <div class="prop-wheel-group">
                            ${renderBadge('R2RI', 'Belakang Dalam Kanan (R2RI)')}
                            ${renderBadge('R2RO', 'Belakang Luar Kanan (R2RO)')}
                        </div>
                    </div>`;
                } else if (hasR2Single) {
                    const lPos = tireMap['R2L'] ? 'R2L' : 'RL';
                    const rPos = tireMap['R2R'] ? 'R2R' : 'RR';
                    handledPositions.add(lPos);
                    handledPositions.add(rPos);
                    axlesHtml += `
                    <div class="prop-tire-axle-row">
                        <div class="prop-axle-line"></div>
                        <div class="prop-axle-label">${hasR1Single ? 'AXLE 3 (REAR)' : 'AXLE 2 (DRIVE REAR)'}</div>
                        <div class="prop-wheel-group">
                            ${renderBadge(lPos, 'Belakang Kiri')}
                        </div>
                        <div class="prop-wheel-group">
                            ${renderBadge(rPos, 'Belakang Kanan')}
                        </div>
                    </div>`;
                }

                if (hasTrailer) {
                    ['T1LO', 'T1LI', 'T1RI', 'T1RO'].forEach(p => handledPositions.add(p));
                    axlesHtml += `
                    <div class="prop-tire-axle-row">
                        <div class="prop-axle-line"></div>
                        <div class="prop-axle-label">AXLE 4 (TRAILER / TAG)</div>
                        <div class="prop-wheel-group">
                            ${renderBadge('T1LO', 'Trailer Luar Kiri (T1LO)')}
                            ${renderBadge('T1LI', 'Trailer Dalam Kiri (T1LI)')}
                        </div>
                        <div class="prop-wheel-group">
                            ${renderBadge('T1RI', 'Trailer Dalam Kanan (T1RI)')}
                            ${renderBadge('T1RO', 'Trailer Luar Kanan (T1RO)')}
                        </div>
                    </div>`;
                }

                if (hasSpare) {
                    handledPositions.add('SPARE');
                    axlesHtml += `
                    <div style="display:flex; justify-content:center; align-items:center; gap:8px; margin-top:4px; padding-top:6px; border-top:1px dashed #334155; width:100%; max-width:440px;">
                        <span style="font-size:0.68rem; color:#94a3b8; font-weight:700;">BAN CADANGAN:</span>
                        ${renderBadge('SPARE', 'Ban Cadangan (Spare Tire)')}
                    </div>`;
                }

                const unhandledTires = tires.filter(t => !handledPositions.has(String(t.tire_position || '').trim().toUpperCase()));
                if (unhandledTires.length > 0) {
                    axlesHtml += `
                    <div style="display:flex; flex-wrap:wrap; justify-content:center; gap:8px; margin-top:8px; padding-top:6px; border-top:1px dashed #334155; width:100%; max-width:440px;">
                        ${unhandledTires.map(t => renderBadge(t.tire_position, t.tire_position)).join('')}
                    </div>`;
                }

                tireBlueprintLive.innerHTML = axlesHtml || `<div style="padding:22px; text-align:center; color:#64748b;">${NO_DATA}</div>`;
            } else if (isTracked) {
                tireBlueprintLive.innerHTML = `
                <div style="padding: 24px; text-align: center; color: #94a3b8; display: flex; flex-direction: column; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-link" style="font-size: 2rem; color: #38bdf8;"></i>
                    <strong style="color: #f1f5f9; font-size: 0.95rem;">Sistem Penggerak: Crawler Undercarriage (Rantai Baja)</strong>
                    <span style="font-size: 0.78rem; max-width: 420px; line-height: 1.4; color:#94a3b8;">
                        Unit tipe perayap (crawler) beroperasi menggunakan sistem track link, track shoe, idler, sprocket, dan roller. Tidak menggunakan konfigurasi ban pneumatik.
                    </span>
                </div>`;
            } else {
                tireBlueprintLive.innerHTML = `<div style="padding:22px; text-align:center; color:#64748b;">${NO_DATA}</div>`;
            }
        }

        const tbPapLive = document.getElementById('propOilPapTableBody');
        if (tbPapLive) {
            tbPapLive.innerHTML = oilRows.length
                ? oilRows.map(row => `<tr>
                    <td>${escapeHtml(displayData(row.compartment))}</td>
                    <td>${escapeHtml(formatDisplayDate(row.sample_date))}</td>
                    <td>${escapeHtml(displayData(row.iron_fe))}</td>
                    <td>${escapeHtml(displayData(row.copper_cu))}</td>
                    <td>${escapeHtml(displayData(row.aluminium_al))}</td>
                    <td>${escapeHtml(displayData(row.silicon_si))}</td>
                    <td>${escapeHtml(displayData(row.viscosity))}</td>
                    <td>${escapeHtml(displayData(row.status))}</td>
                    <td>${escapeHtml(displayData(row.lab_diagnosis))}</td>
                </tr>`).join('')
                : emptyTableRow(9, NO_DATA);
        }

        const tbP2hLive = document.getElementById('propP2hTableBody');
        if (tbP2hLive) {
            tbP2hLive.innerHTML = inspections.length
                ? inspections.map(inspection => {
                    const detail = inspection.payload || {};
                    return `<tr>
                        <td><strong>${escapeHtml(formatDisplayDateTime(inspection.inspection_date))}</strong></td>
                        <td>${escapeHtml(displayData(detail.shift || detail.shiftName))}</td>
                        <td>${escapeHtml(displayData(detail.operatorName || detail.operator))}</td>
                        <td>${escapeHtml(displayData(inspection.overall_result || detail.status))}</td>
                        <td>${escapeHtml(displayData(detail.tireCondition || detail.kondisiBan))}</td>
                        <td>${escapeHtml(displayData(detail.leakage || detail.kebocoran))}</td>
                        <td>${escapeHtml(displayData(inspection.findings_summary || detail.notes))}</td>
                    </tr>`;
                }).join('')
                : emptyTableRow(7, NO_DATA);
        }

        const tbAccidentLive = document.getElementById('propAccidentTableBody');
        if (tbAccidentLive) {
            tbAccidentLive.innerHTML = accidents.length
                ? accidents.map((accident, index) => {
                    const reportNumber = displayData(accident.accident_id);
                    return `<tr>
                        <td><strong>${escapeHtml(reportNumber)}</strong></td>
                        <td>${escapeHtml(formatDisplayDateTime(accident.incident_datetime || accident.report_date))}</td>
                        <td>${escapeHtml(displayData(accident.operator_name))}</td>
                        <td><button type="button" class="prop-incident-detail-button" onclick="window.openPropIncidentDetail(${index})" aria-label="Lihat detail laporan ${escapeHtml(reportNumber)}"><i class="fa-solid fa-eye" aria-hidden="true"></i> Detail</button></td>
                    </tr>`;
                }).join('')
                : emptyTableRow(4, NO_DATA);
        }
    }

    /**
     * Hash Router Initializer (supports QR deep-link #unit-properties?id=<ASSET_ID>)
     */
    let lastOpenedHashUnit = '';
    function handleHashChange() {
        const hash = window.location.hash || '';
        if (hash.startsWith('#unit-properties')) {
            const urlParams = new URLSearchParams(hash.replace(/^#unit-properties\??/, ''));
            const unitId = (urlParams.get('id') || '').trim();
            if (unitId && (unitId !== lastOpenedHashUnit || !document.getElementById('view-unit-properties')?.classList.contains('active'))) {
                lastOpenedHashUnit = unitId;
                window.openUnitProperties(unitId);
            }
        }
    }

    window.addEventListener('hashchange', handleHashChange);
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => {
            setTimeout(handleHashChange, 250);
        });
    } else {
        setTimeout(handleHashChange, 250);
    }

    // Expose loadHullHistory globally for real-time refresh after modal rename
    window.loadHullHistory = loadHullHistory;

})();
