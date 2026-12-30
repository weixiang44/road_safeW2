import './bootstrap';
import L from 'leaflet';

import {
    Chart,
    DoughnutController,
    BarController,
    LineController,
    ArcElement,
    BarElement,
    LineElement,
    PointElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend
} from 'chart.js';

Chart.register(
    DoughnutController,
    BarController,
    LineController,
    ArcElement,
    BarElement,
    LineElement,
    PointElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend
);

const MELAKA = [2.25, 102.25];
const BRAND = { navy: '#13294b', amber: '#f2b705' };

function tiles(map) {
    L.tileLayer(
        'https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}.png',
        {
            maxZoom: 19,
            subdomains: 'abcd',
            updateWhenIdle: true,
            keepBuffer: 1,
            attribution: '&copy; OpenStreetMap contributors &copy; CARTO',
        }
    ).addTo(map);
}

function pin(latlng) {
    return L.circleMarker(latlng, {
        radius: 10, color: BRAND.navy, weight: 3, fillColor: BRAND.amber, fillOpacity: 1,
    });
}

/* Report form: click the map, use the phone's location, or type coordinates. All three stay in sync. */
function initReportMap() {
    const el = document.getElementById('report-map');
    if (!el) return;

    const lat = document.getElementById('latitude');
    const lng = document.getElementById('longitude');
    const status = document.getElementById('location-status');
    const map = L.map(el, { scrollWheelZoom: false }).setView(MELAKA, 11);
    tiles(map);
    let marker = null;

    const place = (latlng, pan = true) => {
        if (marker) marker.setLatLng(latlng);
        else marker = pin(latlng).addTo(map);
        if (pan) map.setView(latlng, Math.max(map.getZoom(), 15));
    };
    const write = (latlng) => {
        lat.value = latlng.lat.toFixed(7);
        lng.value = latlng.lng.toFixed(7);
    };

    if (lat.value && lng.value) place([+lat.value, +lng.value]);

    map.on('click', (e) => {
        place(e.latlng, false);
        write(e.latlng);
        status.textContent = 'Location pinned on the map.';
    });

    [lat, lng].forEach((input) => input.addEventListener('change', () => {
        const a = parseFloat(lat.value);
        const b = parseFloat(lng.value);
        if (Number.isFinite(a) && Number.isFinite(b)) place([a, b]);
    }));

    // Suggested places (e.g. accident hotspots on the patrol form) fill the pin and the road name.
    document.querySelectorAll('[data-spot]').forEach((button) => button.addEventListener('click', () => {
        const latlng = L.latLng(parseFloat(button.dataset.lat), parseFloat(button.dataset.lng));
        place(latlng);
        write(latlng);
        const road = document.getElementById('road');
        if (road) road.value = button.dataset.label;
        status.textContent = `Location set to ${button.dataset.label}.`;
    }));

    document.getElementById('use-location')?.addEventListener('click', (e) => {
        const button = e.currentTarget;
        if (!navigator.geolocation) {
            status.textContent = 'This browser cannot share its location. Tap the map instead.';
            return;
        }
        button.disabled = true;
        status.textContent = 'Finding your location...';
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                const latlng = L.latLng(pos.coords.latitude, pos.coords.longitude);
                place(latlng);
                write(latlng);
                status.textContent = 'Location found. Drag the map or tap to adjust.';
                button.disabled = false;
            },
            () => {
                status.textContent = 'Location was not shared. Tap the map or type the coordinates instead.';
                button.disabled = false;
            },
            { enableHighAccuracy: true, timeout: 10000 },
        );
    });
}

/* Read-only map showing one point, e.g. on a report's detail page. */
function initPointMaps() {
    document.querySelectorAll('[data-point-map]').forEach((el) => {
        const latlng = [parseFloat(el.dataset.lat), parseFloat(el.dataset.lng)];
        const map = L.map(el, { scrollWheelZoom: false }).setView(latlng, 15);
        tiles(map);
        pin(latlng).addTo(map);
    });
}

/*
 * Tap-to-pin map writing to two hidden inputs, e.g. a hazard's spot inside a dialog.
 * A map in a closed dialog has no size, so it is built the first time it becomes visible.
 */
function initPickMaps() {
    document.querySelectorAll('[data-pick-map]').forEach((el) => {
        const lat = document.getElementById(el.dataset.latInput);
        const lng = document.getElementById(el.dataset.lngInput);
        const status = document.getElementById(el.dataset.status);
        let map = null;
        let marker = null;

        const place = (latlng, pan = true) => {
            if (marker) marker.setLatLng(latlng);
            else marker = pin(latlng).addTo(map);
            if (pan) map.setView(latlng, Math.max(map.getZoom(), 16));
        };
        const build = () => {
            const start = lat.value && lng.value ? [+lat.value, +lng.value] : null;
            map = L.map(el, { scrollWheelZoom: false }).setView(start || MELAKA, start ? 16 : 11);
            tiles(map);
            if (start) place(start);
            map.on('click', (e) => {
                place(e.latlng, false);
                lat.value = e.latlng.lat.toFixed(7);
                lng.value = e.latlng.lng.toFixed(7);
                if (status) status.textContent = 'Hazard pinned on the map.';
            });
            lat.addEventListener('change', () => {
                if (lat.value && lng.value) place([+lat.value, +lng.value]);
            });
        };

        new ResizeObserver(() => {
            if (!el.offsetWidth) return;
            if (!map) build();
            else map.invalidateSize();
        }).observe(el);
    });
}

/* Hotspot map: AI risk zones as circles; on the staff map, accidents, hazards and planned work as switchable layers. */
const RISK_COLOURS = { Critical: '#b3261e', High: '#c2410c', Medium: '#dca604', Low: '#15803d' };

function popup(item) {
    const box = document.createElement('div');
    const title = document.createElement('strong');
    title.textContent = item.title;
    const detail = document.createElement('div');
    detail.textContent = item.detail;
    box.append(title, detail);
    return box;
}

function initHotspotMap() {
    const el = document.querySelector('[data-hotspot-map]');
    const source = document.getElementById('hotspot-data');
    if (!el || !source) return;

    const data = JSON.parse(source.textContent);
    const map = L.map(el, { scrollWheelZoom: false }).setView(MELAKA, 11);
    tiles(map);

    // Each zone: its real extent as a circle, plus a numbered marker matching its rank in the list,
    // so the zone stays visible at state-wide zoom and the map reads without relying on colour.
    const zones = L.layerGroup(data.zones.flatMap((z, i) => {
        const colour = RISK_COLOURS[z.level];
        const ink = z.level === 'Medium' ? '#0f172a' : '#fff'; // white on amber is too faint to read
        const area = L.circle([z.lat, z.lng], {
            radius: Math.max(z.radius, 200), color: colour, weight: 2, fillColor: colour, fillOpacity: 0.2,
        });
        const badge = L.marker([z.lat, z.lng], {
            title: `#${i + 1} ${z.title}`,
            icon: L.divIcon({
                className: '',
                html: `<span style="display:grid;place-items:center;width:30px;height:30px;border-radius:50%;background:${colour};`
                    + `color:${ink};font:700 14px Lexend,sans-serif;border:3px solid #fff;box-shadow:0 1px 3px rgba(15,23,42,.4)">`
                    + `${i + 1}</span>`,
                iconSize: [30, 30],
            }),
        }).bindPopup(popup(z));
        return [area, badge];
    })).addTo(map);

    if ('layers' in el.dataset) {
        const accidents = L.layerGroup((data.accidents ?? []).map((a) => L.circleMarker([a.lat, a.lng], {
            radius: 5, color: '#ffffff', weight: 1.5, fillColor: BRAND.navy, fillOpacity: 1,
        }).bindPopup(popup(a)))).addTo(map);

        const diamond = L.divIcon({
            className: '',
            html: '<span style="display:block;width:14px;height:14px;transform:rotate(45deg);background:#c2410c;border:2px solid #fff;outline:1px solid #c2410c"></span>',
            iconSize: [14, 14],
        });
        const hazards = L.layerGroup((data.hazards ?? []).map((h) => L.marker([h.lat, h.lng], { icon: diamond, title: h.title })
            .bindPopup(popup(h)))).addTo(map);

        const square = L.divIcon({
            className: '',
            html: '<span style="display:block;width:16px;height:16px;border-radius:3px;background:#f2b705;border:2px solid #13294b"></span>',
            iconSize: [16, 16],
        });
        // The viewer's own planned work: patrols for police, scheduled inspections for road inspectors.
        const planned = L.layerGroup((data.planned ?? []).map((p) => L.marker([p.lat, p.lng], { icon: square, title: p.title })
            .bindPopup(popup(p)))).addTo(map);

        L.control.layers(null, {
            'AI risk zones': zones, 'Accidents, last 12 months': accidents, 'Open hazards': hazards, [data.plannedLabel ?? 'Planned work']: planned,
        }, { collapsed: el.offsetWidth < 640 }).addTo(map); // folded on small maps so it does not cover them
    }

    const points = data.zones.map((z) => [z.lat, z.lng]);
    if (points.length > 1) map.fitBounds(points, { padding: [40, 40], maxZoom: 13 });
}

/* Native <dialog>: Escape closes it, focus returns to the button that opened it. */
function initDialogs() {
    document.querySelectorAll('[data-dialog-open]').forEach((button) => {
        const dialog = document.getElementById(button.dataset.dialogOpen);
        if (!dialog) return;
        button.addEventListener('click', () => dialog.showModal());
        dialog.addEventListener('close', () => button.focus());
    });
    document.querySelectorAll('[data-dialog-close]').forEach((button) => {
        button.addEventListener('click', () => button.closest('dialog')?.close());
    });
    // A dialog whose form failed validation reopens so the errors are visible next to the fields.
    document.querySelector('dialog[data-autoshow]')?.showModal();
}

/* Disable a form's submit button while it posts, so it cannot be sent twice. */
function initSubmitting() {
    document.querySelectorAll('form[data-submitting]').forEach((form) => {
        form.addEventListener('submit', () => {
            const button = form.querySelector('[type="submit"]');
            if (!button) return;
            button.disabled = true;
            button.dataset.label = button.textContent;
            button.querySelector('[data-label]')?.replaceChildren(form.dataset.submitting);
        });
    });
}

/* Patrol crew: the team leader cannot also be ticked as an "other officer". */
function initCrewLeader() {
    const leader = document.getElementById('leader');
    if (!leader) return;
    const sync = () => document.querySelectorAll('input[name="crew[]"]').forEach((box) => {
        const isLeader = box.value === leader.value;
        box.disabled = isLeader;
        if (isLeader) box.checked = false;
        box.closest('label')?.classList.toggle('opacity-50', isLeader);
    });
    leader.addEventListener('change', sync);
    sync();
}

/* "Use my current location" for plain latitude/longitude fields, e.g. a hazard found on site. */
function initGeolocateButtons() {
    document.querySelectorAll('[data-geolocate]').forEach((button) => {
        const lat = document.getElementById(button.dataset.latInput);
        const lng = document.getElementById(button.dataset.lngInput);
        const status = document.getElementById(button.dataset.status);
        button.addEventListener('click', () => {
            if (!navigator.geolocation) {
                status.textContent = 'This browser cannot share its location. Tap the map instead.';
                return;
            }
            button.disabled = true;
            status.textContent = 'Finding your location...';
            navigator.geolocation.getCurrentPosition(
                (pos) => {
                    lat.value = pos.coords.latitude.toFixed(7);
                    lng.value = pos.coords.longitude.toFixed(7);
                    lat.dispatchEvent(new Event('change'));
                    status.textContent = 'Location filled in from this device.';
                    button.disabled = false;
                },
                () => {
                    status.textContent = 'Location was not shared. Tap the map instead.';
                    button.disabled = false;
                },
                { enableHighAccuracy: true, timeout: 10000 },
            );
        });
    });
}

/* A select whose options carry data-location fills a text field, unless the user typed their own. */
function initFillFromSelect() {
    document.querySelectorAll('select[data-fills]').forEach((select) => {
        const target = document.getElementById(select.dataset.fills);
        let lastFilled = '';
        const fill = () => {
            const value = select.selectedOptions[0]?.dataset.location ?? '';
            if (target.value === '' || target.value === lastFilled) {
                target.value = value;
                lastFilled = value;
            }
        };
        select.addEventListener('change', fill);
        fill();
    });
}

/* User form: staff details only apply to police, inspectors and IT officers, not public accounts. */
function initRoleFields() {
    const select = document.querySelector('[data-role-select]');
    const staff = document.querySelector('[data-staff-fields]');
    if (!select || !staff) return;
    const sync = () => { staff.hidden = select.value === 'ROL0001'; };
    select.addEventListener('change', sync);
    sync();
}

/* Show/hide password buttons. */
function initPasswordToggles() {
    document.querySelectorAll('[data-toggle-password]').forEach((button) => {
        const input = document.getElementById(button.dataset.togglePassword);
        button.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            button.textContent = show ? 'Hide' : 'Show';
            button.setAttribute('aria-pressed', String(show));
        });
    });
}

/*
 * Password checklist: each rule turns green as the person types. The same rules are enforced
 * by the server (AuthController), so the list never promises less than what is checked.
 */
function initPasswordRules() {
    const tests = {
        length: (v) => v.length >= 8,
        upper: (v) => /[A-Z]/.test(v),
        lower: (v) => /[a-z]/.test(v),
        number: (v) => /\d/.test(v),
        symbol: (v) => /[^A-Za-z0-9]/.test(v),
    };
    document.querySelectorAll('[data-rules-input]').forEach((input) => {
        const list = document.getElementById(input.dataset.rulesInput);
        const update = () => list.querySelectorAll('[data-rule]').forEach((item) => {
            const met = tests[item.dataset.rule](input.value);
            item.dataset.met = String(met);
            item.querySelector('[data-rule-state]').textContent = met ? 'done' : 'not yet';
        });
        input.addEventListener('input', update);
        update();
    });
}

/* IC number: digits only, dashes added as the person types (900101-04-5123). */
function initIcInputs() {
    document.querySelectorAll('[data-ic-input]').forEach((input) => {
        input.addEventListener('input', () => {
            const d = input.value.replace(/\D/g, '').slice(0, 12);
            input.value = [d.slice(0, 6), d.slice(6, 8), d.slice(8, 12)].filter(Boolean).join('-');
        });
    });
}

/* Mobile number: digits only, up to 15, one dash after the prefix as the person types (012-3456789). */
function initPhoneInputs() {
    document.querySelectorAll('[data-phone-input]').forEach((input) => {
        input.addEventListener('input', () => {
            const d = input.value.replace(/\D/g, '').slice(0, 15);
            input.value = d.length > 3 ? `${d.slice(0, 3)}-${d.slice(3)}` : d;
        });
    });
}

/* Sign in / Create account switch: swaps the forms in place and keeps the address in step. */
function initAuthSwitch() {
    const box = document.querySelector('[data-auth]');
    if (!box) return;
    const show = (key) => {
        box.querySelectorAll('[data-auth-tab]').forEach((tab) => {
            if (tab.dataset.authTab === key) tab.setAttribute('aria-current', 'page');
            else tab.removeAttribute('aria-current');
        });
        box.querySelectorAll('[data-auth-panel]').forEach((p) => { p.hidden = p.dataset.authPanel !== key; });
        box.querySelectorAll('[data-auth-intro]').forEach((p) => { p.hidden = p.dataset.authIntro !== key; });
        document.title = `${key === 'login' ? 'Sign in' : 'Create account'} · RoadSafe Melaka`;
    };
    box.querySelectorAll('[data-auth-tab]').forEach((tab) => tab.addEventListener('click', (e) => {
        e.preventDefault();
        show(tab.dataset.authTab);
        history.replaceState(null, '', tab.href);
        box.querySelector(`[data-auth-panel="${tab.dataset.authTab}"] input:not([type=hidden])`)?.focus();
    }));
}

/*
 * Filter forms update as soon as a choice changes: no Filter button to press.
 * Dropdowns and dates submit on change; search boxes submit on Enter or after a short pause,
 * and the caret goes back into the box when the page reloads.
 */
function initAutoFilter() {
    const KEY = 'rs-refocus';
    document.querySelectorAll('form[data-autofilter]').forEach((form) => {
        form.addEventListener('change', (e) => {
            if (e.target.matches('select, input[type="date"], input[type="checkbox"], input[type="radio"]')) form.requestSubmit();
        });
        form.querySelectorAll('input[type="search"], input[type="text"]').forEach((input) => {
            let timer;
            const send = () => {
                try { sessionStorage.setItem(KEY, input.id); } catch { /* caret not restored */ }
                form.requestSubmit();
            };
            input.addEventListener('input', () => { clearTimeout(timer); timer = setTimeout(send, 700); });
            input.addEventListener('keydown', (e) => {
                if (e.key !== 'Enter') return;
                e.preventDefault();
                clearTimeout(timer);
                send();
            });
        });
    });
    let id = null;
    try { id = sessionStorage.getItem(KEY); sessionStorage.removeItem(KEY); } catch { /* storage blocked */ }
    const input = id && document.getElementById(id);
    if (input) {
        input.focus();
        input.setSelectionRange(input.value.length, input.value.length);
    }
}

/*
 * Every form that changes data asks first, in one shared dialog. The question comes from
 * data-confirm on the form, or from the button that was pressed ("Verify report?").
 * Sign in, sign out and filters (GET) are not asked.
 */
function initConfirm() {
    const dialog = document.getElementById('confirm-dialog');
    if (!dialog) return;
    const title = dialog.querySelector('[data-confirm-title]');
    const detail = dialog.querySelector('[data-confirm-detail]');
    const ok = dialog.querySelector('[data-confirm-ok]');
    const text = (el) => (el?.querySelector('[data-label]') ?? el)?.textContent.replace(/\s+/g, ' ').trim() ?? '';
    let pending = null;

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (form.method !== 'post' || 'noConfirm' in form.dataset) return;
        if (form.dataset.confirmed === '1') {
            delete form.dataset.confirmed;
            return;
        }
        e.preventDefault();
        e.stopImmediatePropagation();
        const submitter = e.submitter;
        const action = text(submitter) || 'Save';
        title.textContent = form.dataset.confirm || `${action}?`;
        detail.textContent = form.dataset.confirmDetail || 'Check the details first. This is saved straight away.';
        ok.textContent = action;
        ok.className = `btn ${submitter?.classList.contains('btn-danger') ? 'btn-danger' : 'btn-primary'}`;
        pending = { form, submitter };
        dialog.showModal();
    }, true);

    ok.addEventListener('click', () => {
        const { form, submitter } = pending;
        dialog.close();
        form.dataset.confirmed = '1';
        form.requestSubmit(submitter?.form === form ? submitter : undefined);
    });
}

/* Mobile navigation toggle. */
function initNavToggle() {
    document.querySelectorAll('[data-nav-toggle]').forEach((button) => {
        const target = document.getElementById(button.getAttribute('aria-controls'));
        button.addEventListener('click', () => {
            const open = button.getAttribute('aria-expanded') === 'true';
            button.setAttribute('aria-expanded', String(!open));
            target.classList.toggle('hidden', open);
        });
    });
}



/* IT Admin Dashboard: interactive user analytics */
function initAdminDashboardCharts() {
    const selector = document.getElementById('report-type');
    const canvas = document.getElementById('report-chart');
    const heading = document.getElementById('chart-heading');
    const emptyMessage = document.getElementById('chart-empty');

    if (!selector || !canvas) return;

    const dataElement = document.getElementById('dashboard-chart-data');
    if (!dataElement) return;

    const data = JSON.parse(dataElement.textContent);
    let chart = null;

    const renderChart = () => {
        const selected = selector.value;
        const config = data[selected];

        if (!config) return;

        const hasData = config.labels.length > 0 && config.values.length > 0;

        heading.textContent = {
            registrations: 'New Account Registration Trends',
            users: 'User Distribution by Role'
        }[selected];

        emptyMessage.classList.toggle('hidden', hasData);
        canvas.parentElement.classList.toggle('hidden', !hasData);

        if (chart) {
            chart.destroy();
            chart = null;
        }

        if (!hasData) return;

        chart = new Chart(canvas, {
            type: config.type,
            data: {
                labels: config.labels,
                datasets: [{
                    label: config.label,
                    data: config.values,
                    backgroundColor: config.type === 'line'
                        ? '#3984c6'
                        : ['#13294b', '#f2b705', '#3984c6', '#26966d', '#c2410c', '#8b5cf6'],
                    borderColor: config.type === 'line' ? '#3984c6' : '#ffffff',
                    borderWidth: 2,
                    tension: 0.3,
                    fill: false
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: config.type === 'doughnut',
                        position: 'bottom'
                    }
                },
                scales: config.type === 'line' ? {
                    y: {
                        beginAtZero: true,
                        ticks: { precision: 0 }
                    }
                } : {}
            }
        });
    };

    selector.addEventListener('change', renderChart);
    renderChart();
}


initAdminDashboardCharts();
initReportMap();
initPointMaps();
initHotspotMap();
initDialogs();
initSubmitting();
initCrewLeader();
initGeolocateButtons();
initFillFromSelect();
initRoleFields();
initPasswordToggles();
initPasswordRules();
initIcInputs();
initPhoneInputs();
initAuthSwitch();
initNavToggle();
initPickMaps();
initAutoFilter();
initConfirm();
