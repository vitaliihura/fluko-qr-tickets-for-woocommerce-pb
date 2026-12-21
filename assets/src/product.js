/**
 * Product screen: shows the Ticket tab while the QR ticket flag is on, and
 * only the fields of the chosen ticket type and validity, on the product and
 * on each variation. Without the script every field stays visible and the
 * form still saves correctly.
 */
import './product.scss';

const FLAG = '#_fluko_tickets_enabled';

const wrapperOf = (element) =>
    element.closest('.form-field, .form-row') || element;

function syncSettings(root) {
    const mode = root.querySelector('[data-fluko-tickets-mode]');

    if (!mode) {
        return;
    }

    const validity = root.querySelector('[data-fluko-tickets-validity]');

    root.querySelectorAll('[data-fluko-tickets-show]').forEach((element) => {
        const modes = element
            .getAttribute('data-fluko-tickets-show')
            .split(' ');
        const target = element.matches('input, select, textarea')
            ? wrapperOf(element)
            : element;

        target.hidden = !modes.includes(mode.value);
    });

    root.querySelectorAll('[data-fluko-tickets-validity-show]').forEach(
        (element) => {
            const wanted = element.getAttribute(
                'data-fluko-tickets-validity-show'
            );

            wrapperOf(element).hidden = !validity || validity.value !== wanted;
        }
    );
}

function syncVariation(block) {
    const choice = block.querySelector('[data-fluko-tickets-choice]');
    const own = block.querySelector('[data-fluko-tickets-own]');

    if (choice && own) {
        own.hidden = choice.value !== 'own';
    }
}

function syncFlag() {
    const flag = document.querySelector(FLAG);
    const on = !!flag && flag.checked;
    const tab = document.querySelector(
        '#woocommerce-product-data .fluko-tickets-tab'
    );

    document
        .querySelectorAll('[data-fluko-tickets-variation]')
        .forEach((block) => {
            block.hidden = !on;
        });

    if (!tab) {
        return;
    }

    // WooCommerce shows the tab for simple and variable products; the flag
    // decides on top of that.
    if (!on) {
        tab.style.display = 'none';

        if (tab.classList.contains('active')) {
            const general = document.querySelector(
                '#woocommerce-product-data .general_options a, #woocommerce-product-data .inventory_options a'
            );

            if (general) {
                general.click();
            }
        }
    } else {
        tab.style.removeProperty('display');
    }
}

function syncAll() {
    document
        .querySelectorAll('[data-fluko-tickets-settings]')
        .forEach(syncSettings);
    document
        .querySelectorAll('[data-fluko-tickets-variation]')
        .forEach(syncVariation);
    syncFlag();
}

document.addEventListener('change', (event) => {
    const target = event.target;

    if (!(target instanceof window.Element)) {
        return;
    }

    if (target.matches(FLAG)) {
        syncFlag();
    }

    if (
        target.matches(
            '[data-fluko-tickets-mode], [data-fluko-tickets-validity]'
        )
    ) {
        const root = target.closest('[data-fluko-tickets-settings]');

        if (root) {
            syncSettings(root);
        }
    }

    if (target.matches('[data-fluko-tickets-choice]')) {
        syncVariation(target.closest('[data-fluko-tickets-variation]'));
    }
});

if (window.jQuery) {
    // Product type changes re-run the core show and hide rules; variations
    // arrive later through AJAX.
    window
        .jQuery(document.body)
        .on('woocommerce-product-type-change', () =>
            window.setTimeout(syncFlag, 0)
        );
    window
        .jQuery('#woocommerce-product-data')
        .on(
            'woocommerce_variations_loaded woocommerce_variations_added',
            syncAll
        );
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', syncAll);
} else {
    syncAll();
}
