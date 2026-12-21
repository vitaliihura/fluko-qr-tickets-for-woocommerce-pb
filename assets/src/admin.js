/**
 * QR Tickets screen: questions before actions that stop tickets, copying a
 * staff link, ticking every ticket on the page and the logo picker. Without
 * the script every form still works, only without the questions.
 */
import './admin.scss';

const i18n = window.flukoTicketsAdmin || {};

const ask = (text) =>
    // eslint-disable-next-line no-alert -- a plain confirmation before a ticket or a link stops working.
    window.confirm(text);

document.addEventListener('click', (event) => {
    if (!(event.target instanceof window.Element)) {
        return;
    }

    const confirm = event.target.closest('[data-fluko-tickets-confirm]');

    if (confirm && !ask(confirm.getAttribute('data-fluko-tickets-confirm'))) {
        event.preventDefault();

        return;
    }

    const bulk = event.target.closest('[data-fluko-tickets-bulk-confirm]');
    const action = bulk?.form?.elements.namedItem('do');

    if (
        bulk &&
        action instanceof window.HTMLSelectElement &&
        action.value === 'void' &&
        !ask(bulk.getAttribute('data-fluko-tickets-bulk-confirm'))
    ) {
        event.preventDefault();

        return;
    }

    const copy = event.target.closest('[data-fluko-copy]');

    if (copy && navigator.clipboard) {
        navigator.clipboard.writeText(copy.dataset.flukoCopy).then(() => {
            const text = copy.textContent;

            copy.textContent = i18n.copied || text;
            window.setTimeout(() => {
                copy.textContent = text;
            }, 1600);
        });
    }
});

// The box in the table head ticks or clears every ticket on the page.
document.addEventListener('change', (event) => {
    const all = event.target;

    if (
        !(all instanceof window.HTMLInputElement) ||
        !all.matches('[data-fluko-tickets-all]')
    ) {
        return;
    }

    all.closest('form')
        ?.querySelectorAll('[data-fluko-tickets-pick]')
        .forEach((box) => {
            box.checked = all.checked;
        });
});

// Logo picker on the settings tab, with the media library of WordPress.
document.querySelectorAll('[data-fluko-tickets-logo]').forEach((field) => {
    const value = field.querySelector('[data-fluko-tickets-logo-value]');
    const preview = field.querySelector('[data-fluko-tickets-logo-preview]');
    const pick = field.querySelector('[data-fluko-tickets-logo-pick]');
    const clear = field.querySelector('[data-fluko-tickets-logo-clear]');
    let frame = null;

    if (!value || !preview || !pick || !clear || !window.wp?.media) {
        return;
    }

    pick.addEventListener('click', () => {
        frame ??= window.wp.media({
            title: i18n.logo,
            button: { text: i18n.pick },
            library: { type: ['image/png', 'image/jpeg'] },
            multiple: false,
        });

        frame.off('select').on('select', () => {
            const image = frame.state().get('selection').first().toJSON();
            const size = image.sizes?.medium || image.sizes?.full || image;
            const img = document.createElement('img');

            img.src = size.url;
            img.alt = '';
            img.className = 'fluko-tickets-logo__image';
            value.value = String(image.id);
            preview.replaceChildren(img);
            preview.hidden = false;
            clear.hidden = false;
        });

        frame.open();
    });

    clear.addEventListener('click', () => {
        value.value = '0';
        preview.replaceChildren();
        preview.hidden = true;
        clear.hidden = true;
        pick.focus();
    });
});
