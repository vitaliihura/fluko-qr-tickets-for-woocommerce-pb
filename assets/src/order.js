/**
 * Order screen: asks before a ticket action that cannot be taken back in
 * one click. Without the script the links work without the question.
 */
import './order.scss';

const ask = (text) =>
    // eslint-disable-next-line no-alert -- a plain confirmation before a ticket stops working.
    window.confirm(text);

document.addEventListener('click', (event) => {
    const link =
        event.target instanceof window.Element
            ? event.target.closest('[data-fluko-tickets-confirm]')
            : null;

    if (link && !ask(link.getAttribute('data-fluko-tickets-confirm'))) {
        event.preventDefault();
    }
});
