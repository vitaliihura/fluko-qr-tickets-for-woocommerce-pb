/**
 * The scanner page: camera, manual entry and keyboard scanners on one page,
 * talking to the check-in REST routes. The server decides every scan; the
 * page only reads codes, shows answers and keeps recent scans on the phone.
 */
import './scanner.scss';
import {
    cameraProblem,
    keyFromHash,
    remember,
    RepeatFilter,
    WedgeReader,
} from './scanner/core.mjs';

const config = window.flukoTicketsScanner || {};
const strings = config.strings || {};

// Chunks such as the code reader load from the plugin folder.
// eslint-disable-next-line no-undef, camelcase
__webpack_public_path__ = config.dist || '';

const STORE = {
    key: 'flukoTicketsKey',
    device: 'flukoTicketsDevice',
    products: 'flukoTicketsProducts',
    recent: 'flukoTicketsRecent',
    sound: 'flukoTicketsSound',
    vibrate: 'flukoTicketsVibrate',
};

const $ = (id) => document.getElementById(id);
const root = $('fts');

const storage = {
    get(name, fallback) {
        try {
            const value = window.localStorage.getItem(name);

            return value === null ? fallback : JSON.parse(value);
        } catch {
            return fallback;
        }
    },
    set(name, value) {
        try {
            window.localStorage.setItem(name, JSON.stringify(value));
        } catch {
            // Private mode or a full storage: the page works without it.
        }
    },
    remove(name) {
        try {
            window.localStorage.removeItem(name);
        } catch {}
    },
};

// The staff key moves from the address into the phone's storage, so the
// link with the key does not stay on the screen or in the history.
const fromLink = keyFromHash(window.location.hash);

if (fromLink) {
    storage.set(STORE.key, fromLink);
}

if (window.location.hash) {
    window.history.replaceState(
        null,
        '',
        window.location.pathname + window.location.search
    );
}

const state = {
    key: config.nonce ? '' : storage.get(STORE.key, ''),
    products: storage.get(STORE.products, []),
    recent: storage.get(STORE.recent, []),
    busy: false,
    stream: null,
    detector: null,
    wanted: false,
    audio: null,
};

function setState(name) {
    root.dataset.state = name;
}

/**
 * A call to a check-in route. Answers with an error status come back as
 * objects too, so the caller shows their message.
 *
 * @param {string} path   Route after the namespace.
 * @param {Object} [body] JSON body; GET without it.
 * @return {Promise<{status: number, data: Object}>} The answer.
 */
async function api(path, body) {
    const headers = { Accept: 'application/json' };

    if (config.nonce) {
        headers['X-WP-Nonce'] = config.nonce;
    } else if (state.key) {
        headers[config.header] = state.key;
    }

    let url = config.rest + path;
    const options = {
        method: body ? 'POST' : 'GET',
        headers,
        credentials: 'same-origin',
        cache: 'no-store',
    };

    if (body) {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    } else if (state.products.length) {
        const query = state.products
            .map((id) => 'products[]=' + encodeURIComponent(id))
            .join('&');
        url += (url.includes('?') ? '&' : '?') + query;
    }

    const response = await fetch(url, options);
    let data = {};

    try {
        data = await response.json();
    } catch {}

    if (response.status === 401 || response.status === 403) {
        noAccess();
    }

    return { status: response.status, data };
}

function noAccess() {
    stopCamera();
    setState(state.key ? 'gone' : 'gate');
}

function device() {
    return storage.get(STORE.device, '') || strings.device || 'Scanner';
}

function showCount(attendance) {
    if (!attendance) {
        return;
    }

    $('fts-arrived').textContent = String(attendance.arrived);
    $('fts-sold').textContent = String(attendance.sold);
}

function renderProducts(list) {
    const box = $('fts-products');
    box.replaceChildren();

    if (!list.length) {
        const empty = document.createElement('p');
        empty.className = 'fts-hint';
        empty.textContent = strings.noProducts;
        box.append(empty);

        return;
    }

    for (const product of list) {
        const label = document.createElement('label');
        const input = document.createElement('input');

        label.className = 'fts-check';
        input.type = 'checkbox';
        input.value = String(product.id);
        input.checked = state.products.includes(product.id);
        input.addEventListener('change', () => {
            state.products = [...box.querySelectorAll('input:checked')].map(
                (el) => Number(el.value)
            );
            storage.set(STORE.products, state.products);
            refresh();
        });
        label.append(input, ' ', product.name);
        box.append(label);
    }
}

async function refresh() {
    try {
        const { status, data } = await api('check-in/session');

        if (status !== 200) {
            return;
        }

        setState('ready');
        $('fts-who').textContent = (strings.who || '%s').replace(
            '%s',
            data.who || ''
        );
        $('fts-forget').hidden = !data.staff_key;
        // Picked products the person may no longer check fall away.
        const allowed = data.products.map((product) => product.id);
        state.products = state.products.filter((id) => allowed.includes(id));
        renderProducts(data.products);
        showCount(data.attendance);
    } catch {
        // Offline for a moment: the next refresh tries again.
    }
}

function beep(admitted) {
    if (!$('fts-sound').checked) {
        return;
    }

    try {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        state.audio = state.audio || new AudioContext();
        const context = state.audio;
        const tones = admitted
            ? [
                  [880, 0, 0.09],
                  [1320, 0.12, 0.09],
              ]
            : [[220, 0, 0.45]];

        for (const [frequency, offset, length] of tones) {
            const oscillator = context.createOscillator();
            const gain = context.createGain();
            const at = context.currentTime + offset;

            oscillator.type = admitted ? 'sine' : 'square';
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.2, at);
            gain.gain.exponentialRampToValueAtTime(0.001, at + length);
            oscillator.connect(gain).connect(context.destination);
            oscillator.start(at);
            oscillator.stop(at + length);
        }
    } catch {}
}

function buzz(admitted) {
    if ($('fts-vibrate').checked && navigator.vibrate) {
        navigator.vibrate(admitted ? 80 : [200, 100, 200]);
    }
}

// Audio on phones starts only from a tap, so the first tap unlocks it.
function unlockAudio() {
    if (!state.audio && $('fts-sound').checked) {
        try {
            const AudioContext =
                window.AudioContext || window.webkitAudioContext;
            state.audio = new AudioContext();
        } catch {}
    }

    state.audio?.resume?.();
}

function fact(list, label, value) {
    if (!value) {
        return;
    }

    const term = document.createElement('dt');
    const detail = document.createElement('dd');
    term.textContent = label;
    detail.textContent = value;
    list.append(term, detail);
}

function showResult(report) {
    const box = $('fts-result');
    const facts = $('fts-result-facts');

    box.hidden = false;
    box.dataset.tone = report.tone;
    $('fts-result-title').textContent = report.title;
    $('fts-result-note').textContent = report.note || '';
    facts.replaceChildren();

    if (report.ticket) {
        fact(facts, box.dataset.labelName, report.ticket.name);
        fact(facts, box.dataset.labelHolder, report.ticket.holder);
        fact(facts, box.dataset.labelCode, report.ticket.code);
    }

    const undo = $('fts-undo');
    undo.hidden = report.result !== 'ok' || !report.ticket;
    undo.dataset.ticket = report.ticket ? String(report.ticket.id) : '';
}

function showMessage(tone, title, note = '') {
    showResult({ tone, title, note, result: '', ticket: null });
}

function addRecent(report) {
    if (!report.title) {
        return;
    }

    state.recent = remember(state.recent, {
        time: Date.now(),
        tone: report.tone,
        title: report.title,
        result: report.result,
        ticket: report.ticket ? report.ticket.id : 0,
        code: report.ticket ? report.ticket.code : '',
        name: report.ticket ? report.ticket.holder || report.ticket.name : '',
    });
    storage.set(STORE.recent, state.recent);
    renderRecent();
}

function renderRecent() {
    const list = $('fts-recent');
    const format = new Intl.DateTimeFormat(
        document.documentElement.lang || undefined,
        {
            hour: '2-digit',
            minute: '2-digit',
        }
    );

    list.replaceChildren();
    $('fts-recent-empty').hidden = state.recent.length > 0;

    for (const entry of state.recent.slice(0, 10)) {
        const item = document.createElement('li');
        const time = document.createElement('time');
        const title = document.createElement('strong');
        const detail = document.createElement('span');

        item.className = 'fts-recent__item';
        item.dataset.tone = entry.tone;
        time.dateTime = new Date(entry.time).toISOString();
        time.textContent = format.format(entry.time);
        title.textContent = entry.title;
        detail.textContent = [entry.code, entry.name]
            .filter(Boolean)
            .join(' · ');
        item.append(time, title, detail);

        if (entry.result === 'ok' && entry.ticket) {
            const undo = document.createElement('button');
            undo.type = 'button';
            undo.className = 'fts-link';
            undo.textContent = strings.undo;
            undo.addEventListener('click', () => takeBack(entry.ticket));
            item.append(undo);
        }

        list.append(item);
    }
}

async function send(path, body) {
    if (state.busy) {
        return;
    }

    state.busy = true;
    unlockAudio();

    try {
        const { status, data } = await api(path, body);

        if (status === 200) {
            showResult(data);
            showCount(data.attendance);
            addRecent(data);
            beep(data.admitted);
            buzz(data.admitted);
        } else if (status !== 401 && status !== 403) {
            showMessage('stop', data.message || strings.failed);
            beep(false);
        }
    } catch {
        showMessage('stop', strings.offline);
        beep(false);
    } finally {
        state.busy = false;
    }
}

function check(code) {
    const value = String(code || '').trim();

    if (value) {
        return send('check-in', {
            code: value,
            products: state.products,
            device: device(),
        });
    }
}

function takeBack(ticket) {
    return send('check-in/undo', { ticket: Number(ticket), device: device() });
}

/**
 * The QR reader: the browser's own where it reads QR codes, otherwise the
 * bundled ZXing build, loaded only then and only from the plugin folder.
 */
async function reader() {
    if (state.detector) {
        return state.detector;
    }

    if ('BarcodeDetector' in window) {
        try {
            const formats = await window.BarcodeDetector.getSupportedFormats();

            if (formats.includes('qr_code')) {
                state.detector = new window.BarcodeDetector({
                    formats: ['qr_code'],
                });

                return state.detector;
            }
        } catch {}
    }

    const { BarcodeDetector, prepareZXingModule } = await import(
        /* webpackChunkName: "scanner-zxing" */ 'barcode-detector/ponyfill'
    );

    prepareZXingModule({
        overrides: {
            locateFile: (path, prefix) =>
                path.endsWith('.wasm') ? config.wasm : prefix + path,
        },
    });
    state.detector = new BarcodeDetector({ formats: ['qr_code'] });

    return state.detector;
}

const repeats = new RepeatFilter(3000);

async function scanLoop() {
    const video = $('fts-video');

    while (state.stream) {
        if (!state.busy && video.readyState >= 2) {
            try {
                const codes = await state.detector.detect(video);
                const value = codes.length ? codes[0].rawValue : '';

                if (value && repeats.accept(value, Date.now())) {
                    await check(value);
                    // A moment to move the next phone in front of the camera.
                    await new Promise((resolve) => setTimeout(resolve, 900));
                }
            } catch {}
        }

        await new Promise((resolve) => setTimeout(resolve, 120));
    }
}

function cameraError(key) {
    const error = $('fts-camera-error');
    error.textContent = strings[key] || strings.cameraFailed;
    error.hidden = false;
}

async function startCamera() {
    unlockAudio();
    state.wanted = true;
    $('fts-camera-error').hidden = true;

    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia) {
        cameraError(cameraProblem('', window.isSecureContext));

        return;
    }

    try {
        await reader();
    } catch {
        cameraError('reader');

        return;
    }

    try {
        state.stream = await navigator.mediaDevices.getUserMedia({
            audio: false,
            video: {
                facingMode: { ideal: 'environment' },
                width: { ideal: 1280 },
                height: { ideal: 720 },
            },
        });
    } catch (error) {
        state.wanted = false;
        cameraError(cameraProblem(error && error.name, window.isSecureContext));

        return;
    }

    const video = $('fts-video');
    video.srcObject = state.stream;

    // Autoplay of a muted inline video needs no tap, but a browser that
    // never settles the promise must not hold the scanner.
    try {
        await Promise.race([
            video.play(),
            new Promise((resolve) => setTimeout(resolve, 3000)),
        ]);
    } catch {}

    $('fts-camera').dataset.camera = 'on';
    scanLoop();
}

function stopCamera() {
    if (state.stream) {
        state.stream.getTracks().forEach((track) => track.stop());
    }

    state.stream = null;
    $('fts-video').srcObject = null;
    $('fts-camera').dataset.camera = 'off';
}

/**
 * Tab from the last control of the open sheet goes to its first one, and
 * Shift+Tab from the first to the last, so focus never leaves the dialog.
 *
 * @param {HTMLElement}   sheet
 * @param {KeyboardEvent} event
 */
function keepFocusIn(sheet, event) {
    const controls = [
        ...sheet.querySelectorAll(
            'button, input, select, textarea, a[href], [tabindex]:not([tabindex="-1"])'
        ),
    ].filter((node) => !node.disabled && node.offsetParent !== null);

    if (controls.length === 0) {
        return;
    }

    const first = controls[0];
    const last = controls[controls.length - 1];
    const active = sheet.ownerDocument.activeElement;
    const inside = sheet.contains(active);

    if (event.shiftKey && (active === first || !inside)) {
        event.preventDefault();
        last.focus();
    } else if (!event.shiftKey && (active === last || !inside)) {
        event.preventDefault();
        first.focus();
    }
}

function openMenu(open) {
    const sheet = $('fts-menu');

    sheet.hidden = !open;
    // While the sheet is open the page behind it takes no focus and is
    // left out of what a screen reader reads, as a modal dialog should.
    for (const node of sheet.parentElement.children) {
        if (node !== sheet) {
            node.inert = open;
        }
    }

    $('fts-menu-open').setAttribute('aria-expanded', open ? 'true' : 'false');
    (open ? $('fts-menu-close') : $('fts-menu-open')).focus();
}

function bind() {
    $('fts-start').addEventListener('click', startCamera);
    $('fts-stop').addEventListener('click', () => {
        state.wanted = false;
        stopCamera();
    });

    $('fts-manual').addEventListener('submit', (event) => {
        event.preventDefault();
        const input = $('fts-code');
        const value = input.value;
        input.value = '';
        check(value);
    });

    $('fts-undo').addEventListener('click', (event) =>
        takeBack(event.currentTarget.dataset.ticket)
    );

    $('fts-menu-open').addEventListener('click', () => openMenu(true));
    $('fts-menu-close').addEventListener('click', () => openMenu(false));
    $('fts-menu').addEventListener('click', (event) => {
        if (event.target === event.currentTarget) {
            openMenu(false);
        }
    });

    const deviceField = $('fts-device');
    deviceField.value = storage.get(STORE.device, '');
    deviceField.addEventListener('change', () =>
        storage.set(STORE.device, deviceField.value.trim().slice(0, 64))
    );

    for (const [id, name] of [
        ['fts-sound', STORE.sound],
        ['fts-vibrate', STORE.vibrate],
    ]) {
        const box = $(id);
        box.checked = storage.get(name, true);
        box.addEventListener('change', () => storage.set(name, box.checked));
    }

    $('fts-forget').addEventListener('click', () => {
        storage.remove(STORE.key);
        storage.remove(STORE.recent);
        state.key = '';
        openMenu(false);
        noAccess();
    });

    // A keyboard scanner types fast and ends with Enter. In a form field
    // the field takes it; anywhere else the burst is read here.
    const wedge = new WedgeReader(60, 10);

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && !$('fts-menu').hidden) {
            openMenu(false);

            return;
        }

        if (event.key === 'Tab' && !$('fts-menu').hidden) {
            keepFocusIn($('fts-menu'), event);

            return;
        }

        const target = event.target;

        if (
            root.dataset.state !== 'ready' ||
            target.closest('input, textarea, select, button, [contenteditable]')
        ) {
            return;
        }

        const code = wedge.feed(event.key, event.timeStamp);

        if (code) {
            event.preventDefault();
            check(code);
        }
    });

    // Phones stop the camera in the background anyway; it comes back when
    // the page does, if it was on.
    document.addEventListener('visibilitychange', () => {
        if (document.hidden) {
            stopCamera();
        } else {
            if (state.wanted && root.dataset.state === 'ready') {
                startCamera();
            }

            refresh();
        }
    });
}

function start() {
    if (!root) {
        return;
    }

    const box = $('fts-result');
    box.dataset.labelName = root.dataset.labelName || '';
    box.dataset.labelHolder = root.dataset.labelHolder || '';
    box.dataset.labelCode = root.dataset.labelCode || '';

    bind();
    renderRecent();

    if (!config.nonce && !state.key) {
        setState('gate');

        return;
    }

    if (!config.nonce) {
        setState('loading');
    }

    refresh();
    window.setInterval(() => {
        if (!document.hidden && root.dataset.state === 'ready') {
            refresh();
        }
    }, 30000);
}

start();
