/**
 * CFP-ProvaReal · scripts.js v2
 * Millores: delegació d'events, eliminació de setTimeout, loading states coherents,
 * navegació robusta, gestió d'errors millorada
 */

'use strict';

/* ══════════════════════════════════════════════════════════════════
   UTILITATS
══════════════════════════════════════════════════════════════════ */

/** Petició AJAX. Sempre retorna una Promise<Object>. */
async function ajax(method, url, data = null) {
    const opts = {
        method,
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    };

    if (data) {
        const fd = data instanceof FormData ? data : (() => {
            const f = new FormData();
            Object.entries(data).forEach(([k, v]) => f.append(k, v ?? ''));
            return f;
        })();
        opts.body = fd;
    }

    const res = await fetch(url, opts);
    if (!res.ok) throw new Error(`HTTP ${res.status}`);
    return res.json();
}

/** Escapa HTML per evitar XSS */
function esc(str) {
    if (str == null || str === '') return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

/** Toast de notificació */
function toast(msg, isError = false) {
    const el = document.getElementById('toast');
    el.textContent = msg;
    el.className = 'toast' + (isError ? ' toast-error' : '');
    el.classList.remove('hidden');
    clearTimeout(el._timer);
    el._timer = setTimeout(() => el.classList.add('hidden'), 3400);
}

/** Posa un botó en estat de càrrega i retorna una funció per restaurar-lo */
function btnLoading(btn, label = '…') {
    const prev = btn.textContent;
    btn.disabled = true;
    btn.textContent = label;
    return () => { btn.disabled = false; btn.textContent = prev; };
}

/* ══════════════════════════════════════════════════════════════════
   NAVEGACIÓ
══════════════════════════════════════════════════════════════════ */

const VIEWS = {
    list:   document.getElementById('view-list'),
    detail: document.getElementById('view-detail'),
    form:   document.getElementById('view-form'),
};

function showView(name) {
    Object.values(VIEWS).forEach(v => v.classList.remove('active'));
    VIEWS[name]?.classList.add('active');

    // Nav actiu — només marcar "list" i "new"
    document.querySelectorAll('.nav-item[data-view]').forEach(btn => {
        const match = btn.dataset.view === name || (name === 'form' && btn.dataset.view === 'new');
        btn.classList.toggle('active', match);
        if (btn.dataset.view === 'list') btn.classList.toggle('active', name === 'list');
    });

    // Visibilitat del buscador
    document.querySelector('.search-wrap').style.visibility =
        name === 'list' ? 'visible' : 'hidden';
}

// Delegació única per als nav buttons
document.querySelector('.sidebar').addEventListener('click', e => {
    const btn = e.target.closest('.nav-item[data-view]');
    if (!btn) return;
    const view = btn.dataset.view;
    if (view === 'new') openForm(null);
    else showView(view);
});

/* ══════════════════════════════════════════════════════════════════
   LOGIN / LOGOUT
══════════════════════════════════════════════════════════════════ */

const $loginScreen = document.getElementById('screen-login');
const $app         = document.getElementById('app');

// Enter per avançar camps
document.getElementById('login-user').addEventListener('keydown', e => {
    if (e.key === 'Enter') document.getElementById('login-pass').focus();
});
document.getElementById('login-pass').addEventListener('keydown', e => {
    if (e.key === 'Enter') doLogin();
});
document.getElementById('btn-login').addEventListener('click', doLogin);

async function doLogin() {
    const errEl = document.getElementById('login-error');
    const user  = document.getElementById('login-user').value.trim();
    const pass  = document.getElementById('login-pass').value;

    errEl.classList.add('hidden');
    errEl.textContent = '';

    if (!user || !pass) {
        showLoginError('Omple tots els camps');
        return;
    }

    const restore = btnLoading(document.getElementById('btn-login'), 'Entrant…');

    try {
        const res = await ajax('POST', 'index.php?action=login', {
            action: 'login', nom_usuari: user, mot_clau: pass,
        });

        if (res.success) {
            $loginScreen.classList.add('hidden');
            $app.classList.remove('hidden');
            loadEmpreses();
            showView('list');
        } else {
            showLoginError(res.message || 'Credencials incorrectes');
        }
    } catch {
        showLoginError('No s\'ha pogut connectar amb el servidor');
    } finally {
        restore();
    }
}

function showLoginError(msg) {
    const el = document.getElementById('login-error');
    el.textContent = msg;
    el.classList.remove('hidden');
    // Re-trigger animation per shake
    el.style.animation = 'none';
    el.offsetHeight; // reflow
    el.style.animation = '';
}

document.getElementById('btn-logout').addEventListener('click', async () => {
    try { await ajax('POST', 'index.php?action=logout', { action: 'logout' }); } catch { /* */ }
    location.reload();
});

/* ══════════════════════════════════════════════════════════════════
   LLISTAT D'EMPRESES
══════════════════════════════════════════════════════════════════ */

let _searchTimer = null;

document.getElementById('search-input').addEventListener('input', function () {
    clearTimeout(_searchTimer);
    _searchTimer = setTimeout(() => loadEmpreses(this.value.trim()), 300);
});

async function loadEmpreses(search = '') {
    renderSkeletons();
    try {
        const res = await ajax('GET', `index.php?action=get_empreses&search=${encodeURIComponent(search)}`);
        renderEmpreses(res.data ?? []);
    } catch {
        document.getElementById('empresa-tbody').innerHTML =
            `<tr><td colspan="5" class="table-empty" style="color:var(--err)">Error en carregar les empreses. Comprova la connexió.</td></tr>`;
    }
}

function renderSkeletons(n = 5) {
    document.getElementById('empresa-tbody').innerHTML =
        Array.from({ length: n }, () =>
            `<tr class="skeleton-row"><td colspan="5"><div class="skeleton"></div></td></tr>`
        ).join('');
}

function renderEmpreses(empreses) {
    const tbody = document.getElementById('empresa-tbody');

    if (!empreses.length) {
        tbody.innerHTML = `<tr><td colspan="5" class="table-empty">Cap empresa trobada</td></tr>`;
        return;
    }

    tbody.innerHTML = empreses.map(e => `
        <tr data-id="${e.id_empresa}">
            <td><strong>${esc(e.nom_empresa)}</strong></td>
            <td>${esc(e.adreça) || '<span style="opacity:.35">—</span>'}</td>
            <td>${e.idoneitat
                ? `<span class="badge badge-num">${esc(e.idoneitat)}</span>`
                : '<span style="opacity:.35">—</span>'}</td>
            <td><span class="badge ${e.actiu ? 'badge-active' : 'badge-inactive'}">${e.actiu ? 'Actiu' : 'Inactiu'}</span></td>
            <td>
                <div class="tbl-actions">
                    <button class="btn-tbl btn-tbl-view" data-action="view" data-id="${e.id_empresa}">Veure</button>
                    <button class="btn-tbl btn-tbl-edit" data-action="edit" data-id="${e.id_empresa}">Editar</button>
                </div>
            </td>
        </tr>
    `).join('');
}

// Delegació d'events a la taula — UN sol listener
document.getElementById('empresa-tbody').addEventListener('click', e => {
    const btn = e.target.closest('[data-action]');
    if (btn) {
        e.stopPropagation();
        const id = +btn.dataset.id;
        btn.dataset.action === 'view' ? openDetail(id) : openForm(id);
        return;
    }
    const row = e.target.closest('tr[data-id]');
    if (row) openDetail(+row.dataset.id);
});

/* ══════════════════════════════════════════════════════════════════
   DETALL D'EMPRESA
══════════════════════════════════════════════════════════════════ */

let _currentId = null;

async function openDetail(id) {
    _currentId = id;
    showView('detail');

    // Mostra esquelet mentre carrega
    document.getElementById('detail-nom').textContent = '…';
    ['detail-adreça','detail-contacte','detail-sens','detail-idoneitat','detail-actiu',
     'detail-comentaris','detail-incidents'].forEach(sid => {
        const el = document.getElementById(sid);
        if (el) el.textContent = '…';
    });
    document.getElementById('detail-tags').innerHTML         = '';
    document.getElementById('detail-contactes-list').innerHTML = '';

    try {
        const res = await ajax('GET', `index.php?action=get_empresa&id=${id}`);
        if (!res.success) throw new Error(res.error || 'No trobat');
        renderDetail(res.data);
    } catch {
        toast('Error en carregar el detall de l\'empresa', true);
        showView('list');
    }
}

function renderDetail(e) {
    document.getElementById('detail-nom').textContent       = e.nom_empresa;
    document.getElementById('detail-adreça').textContent   = e.adreça || '—';
    document.getElementById('detail-sens').textContent      = e.sens_div_func ? 'Sí' : 'No';
    document.getElementById('detail-idoneitat').textContent = e.idoneitat ?? '—';
    document.getElementById('detail-actiu').textContent     = e.actiu ? 'Actiu' : 'Inactiu';
    document.getElementById('detail-comentaris').textContent = e.comentaris_generals || '—';
    document.getElementById('detail-incidents').textContent  = e.historial_incidents  || '—';

    // Tags conveni
    document.getElementById('detail-tags').innerHTML =
        (e.convenis || []).map(c =>
            `<span class="badge badge-conv">Conveni ${c.conveni_signat ? '✓' : 'pendent'}</span>`
        ).join('');

    // Resum de contactes (primer telèfon/email)
    const viaPrincipal = (e.contactes || [])
        .flatMap(c => [c.telefon1, c.email].filter(Boolean))
        .slice(0, 2).join(' · ');
    document.getElementById('detail-contacte').textContent = viaPrincipal || '—';

    // Llistat detallat de contactes
    document.getElementById('detail-contactes-list').innerHTML =
        (e.contactes || []).length
            ? e.contactes.map(c => `
                <div class="contacte-card">
                    <strong>${esc(c.nom_contacte || '—')}</strong>
                    ${c.departament ? `<span style="opacity:.6"> · ${esc(c.departament)}</span>` : ''}
                    ${c.telefon1 ? `<br>📞 ${esc(c.telefon1)}${c.telefon2 ? ` / ${esc(c.telefon2)}` : ''}` : ''}
                    ${c.email    ? `<br>✉ ${esc(c.email)}` : ''}
                </div>
            `).join('')
            : '<p style="opacity:.45;font-size:13px">Sense contactes registrats</p>';
}

document.getElementById('btn-back-detail').addEventListener('click', () => showView('list'));
document.getElementById('btn-edit-detail').addEventListener('click', () => {
    if (_currentId) openForm(_currentId);
});

/* ══════════════════════════════════════════════════════════════════
   FORMULARI CREAR / EDITAR
══════════════════════════════════════════════════════════════════ */

function resetForm() {
    document.getElementById('form-id').value           = '';
    document.getElementById('form-nom').value          = '';
    document.getElementById('form-adreça').value       = '';
    document.getElementById('form-contacte-via').value = '';
    document.getElementById('form-sens').value         = '0';
    document.getElementById('form-idoneitat').value    = '';
    document.getElementById('form-actiu').value        = '1';
    document.getElementById('form-comentaris').value   = '';
    document.getElementById('form-incidents').value    = '';
    renderConveniBadges([]);
}

async function openForm(id = null) {
    _currentId = id;
    resetForm();
    showView('form');

    if (!id) return;

    try {
        const res = await ajax('GET', `index.php?action=get_empresa&id=${id}`);
        if (!res.success) throw new Error();
        const e = res.data;

        document.getElementById('form-id').value        = e.id_empresa;
        document.getElementById('form-nom').value       = e.nom_empresa || '';
        document.getElementById('form-adreça').value    = e.adreça || '';
        document.getElementById('form-sens').value      = e.sens_div_func ? '1' : '0';
        document.getElementById('form-idoneitat').value = e.idoneitat ?? '';
        document.getElementById('form-actiu').value     = e.actiu ? '1' : '0';
        document.getElementById('form-comentaris').value = e.comentaris_generals || '';
        document.getElementById('form-incidents').value  = e.historial_incidents  || '';

        if (e.contactes?.length) {
            const c = e.contactes[0];
            document.getElementById('form-contacte-via').value =
                [c.telefon1, c.email].filter(Boolean).join(' / ');
        }

        renderConveniBadges(e.convenis || []);

    } catch {
        toast('Error en carregar les dades de l\'empresa', true);
    }
}

/** Renderitza els badges de conveni i el botó "+" al panell esquerre */
function renderConveniBadges(convenis) {
    const container = document.getElementById('form-conveni-badges');
    container.innerHTML =
        convenis.map(c =>
            `<span class="badge badge-conv" style="cursor:pointer"
                   data-conv-id="${c.id_conveni}" title="Editar conveni">
                CONVENI ${c.conveni_signat ? '✓' : ''}
             </span>`
        ).join('') +
        `<button type="button" class="badge-btn" id="btn-toggle-conveni" title="Gestionar conveni">+</button>`;
    // El listener és via delegació (veure baix)
}

// Delegació al contenidor de badges — evita re-registrar listeners
document.getElementById('form-conveni-badges').addEventListener('click', e => {
    if (e.target.closest('#btn-toggle-conveni') || e.target.closest('.badge-conv')) {
        openConveniModal();
    }
});

document.getElementById('btn-back-form').addEventListener('click', () => {
    if (_currentId) openDetail(_currentId);
    else showView('list');
});

document.getElementById('btn-save-empresa').addEventListener('click', saveEmpresa);

async function saveEmpresa() {
    const nom = document.getElementById('form-nom').value.trim();

    if (!nom) {
        toast('El nom de l\'empresa és obligatori', true);
        document.getElementById('form-nom').focus();
        return;
    }

    const btn     = document.getElementById('btn-save-empresa');
    const restore = btnLoading(btn, 'Guardant…');

    const payload = {
        action:              'save_empresa',
        id_empresa:          document.getElementById('form-id').value || '',
        nom_empresa:         nom,
        adreça:              document.getElementById('form-adreça').value.trim(),
        sens_div_func:       document.getElementById('form-sens').value === '1' ? '1' : '',
        idoneitat:           document.getElementById('form-idoneitat').value,
        comentaris_generals: document.getElementById('form-comentaris').value.trim(),
        historial_incidents: document.getElementById('form-incidents').value.trim(),
        actiu:               document.getElementById('form-actiu').value === '1' ? '1' : '',
    };

    try {
        const res = await ajax('POST', 'index.php?action=save_empresa', payload);
        if (res.success) {
            _currentId = res.id;
            document.getElementById('form-id').value = res.id;
            toast('Empresa guardada correctament ✓');
            loadEmpreses(); // Actualitza el llistat en segon pla
        } else {
            toast(res.message || 'Error en guardar', true);
        }
    } catch {
        toast('Error de connexió', true);
    } finally {
        restore();
    }
}

/* ══════════════════════════════════════════════════════════════════
   MODAL DE CONVENI
══════════════════════════════════════════════════════════════════ */

const $modal = document.getElementById('modal-conveni');

function closeConveniModal() { $modal.classList.add('hidden'); }

$modal.addEventListener('click', e => { if (e.target === $modal) closeConveniModal(); });
document.getElementById('btn-close-modal').addEventListener('click', closeConveniModal);

// Tanca amb Escape
document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && !$modal.classList.contains('hidden')) closeConveniModal();
});

async function openConveniModal() {
    const empresaId = document.getElementById('form-id').value;
    if (!empresaId) {
        toast('Primer guarda l\'empresa abans de gestionar el conveni', true);
        return;
    }

    // Reset camps
    ['conv-id','conv-empresa-id','conv-data-sign','conv-data-rev','conv-any','conv-solapament','conv-comentaris']
        .forEach(id => document.getElementById(id).value = '');
    document.getElementById('conv-signat').checked = false;
    document.getElementById('conv-correu').checked = false;
    document.getElementById('conv-empresa-id').value = empresaId;

    $modal.classList.remove('hidden');

    // Carrega dades existents (si n'hi ha)
    try {
        const res = await ajax('GET', `index.php?action=get_conveni&id_empresa=${empresaId}`);
        if (res.data) {
            const c = res.data;
            document.getElementById('conv-id').value         = c.id_conveni;
            document.getElementById('conv-signat').checked   = !!+c.conveni_signat;
            document.getElementById('conv-data-sign').value  = c.data_signatura || '';
            document.getElementById('conv-data-rev').value   = c.data_revisio   || '';
            document.getElementById('conv-correu').checked   = !!+c.correu_enviat;
            document.getElementById('conv-any').value        = c.darrer_any_colaboracio || '';
            document.getElementById('conv-solapament').value = c.solapament_altres_branques || '';
            document.getElementById('conv-comentaris').value = c.comentaris || '';
        }
    } catch {
        // Sense conveni previ — formulari en blanc és correcte
    }
}

document.getElementById('btn-save-conveni').addEventListener('click', async () => {
    const btn     = document.getElementById('btn-save-conveni');
    const restore = btnLoading(btn, 'Guardant…');

    const payload = {
        action:                     'save_conveni',
        id_conveni:                 document.getElementById('conv-id').value || '',
        id_empresa:                 document.getElementById('conv-empresa-id').value,
        conveni_signat:             document.getElementById('conv-signat').checked  ? '1' : '',
        data_signatura:             document.getElementById('conv-data-sign').value,
        data_revisio:               document.getElementById('conv-data-rev').value,
        correu_enviat:              document.getElementById('conv-correu').checked   ? '1' : '',
        darrer_any_colaboracio:     document.getElementById('conv-any').value,
        solapament_altres_branques: document.getElementById('conv-solapament').value.trim(),
        comentaris:                 document.getElementById('conv-comentaris').value.trim(),
    };

    try {
        const res = await ajax('POST', 'index.php?action=save_conveni', payload);
        if (res.success) {
            document.getElementById('conv-id').value = res.id;
            // Actualitzar el badge al formulari
            const isSignat = document.getElementById('conv-signat').checked;
            const container = document.getElementById('form-conveni-badges');
            const existing  = container.querySelector('.badge-conv[data-conv-id]');
            if (existing) {
                existing.textContent = `CONVENI ${isSignat ? '✓' : ''}`;
                existing.dataset.convId = res.id;
            } else {
                const span = document.createElement('span');
                span.className   = 'badge badge-conv';
                span.style.cursor = 'pointer';
                span.dataset.convId = res.id;
                span.textContent = `CONVENI ${isSignat ? '✓' : ''}`;
                span.title       = 'Editar conveni';
                container.insertBefore(span, container.querySelector('#btn-toggle-conveni'));
            }
            closeConveniModal();
            toast('Conveni guardat correctament ✓');
        } else {
            toast(res.message || 'Error en guardar el conveni', true);
        }
    } catch {
        toast('Error de connexió', true);
    } finally {
        restore();
    }
});

/* ══════════════════════════════════════════════════════════════════
   INICIALITZACIÓ
══════════════════════════════════════════════════════════════════ */

document.addEventListener('DOMContentLoaded', () => {
    const isLogged = document.body.dataset.logged === 'true';

    if (isLogged) {
        loadEmpreses();
        showView('list');
    } else {
        document.getElementById('login-user')?.focus();
    }
});

// Exposar per als eventuals usos externs (compatibilitat)
window.openDetail = openDetail;
window.openForm   = openForm;