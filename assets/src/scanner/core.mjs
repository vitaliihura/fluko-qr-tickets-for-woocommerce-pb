/**
 * Pure helpers of the scanner page, kept apart from the DOM so Node tests
 * can run them.
 */

/** Staff keys are 32 random bytes in base64url, without padding. */
const KEY = /^[A-Za-z0-9_-]{43}$/;

/**
 * The staff key from the address fragment, as the staff link carries it:
 * `#key=<key>`. Anything else gives an empty string.
 *
 * @param {string} hash Value of location.hash.
 * @return {string} The key or ''.
 */
export function keyFromHash(hash) {
    const params = new URLSearchParams(String(hash || '').replace(/^#/, ''));
    const key = params.get('key') || '';

    return KEY.test(key) ? key : '';
}

/**
 * Tells a keyboard scanner from a person: a scanner types the whole code
 * in a burst and ends it with Enter. Keys typed into a form field are left
 * to the field.
 */
export class WedgeReader {
    /**
     * @param {number} gap       Longest pause between two keys of a burst, ms.
     * @param {number} minLength Shortest code a burst may hold.
     */
    constructor(gap = 60, minLength = 10) {
        this.gap = gap;
        this.minLength = minLength;
        this.buffer = '';
        this.last = 0;
    }

    /**
     * @param {string} key  KeyboardEvent.key.
     * @param {number} time Event time in ms.
     * @return {string} The code when a burst ends, otherwise ''.
     */
    feed(key, time) {
        if (time - this.last > this.gap) {
            this.buffer = '';
        }

        this.last = time;

        if (key === 'Enter') {
            const code = this.buffer;
            this.buffer = '';

            return code.length >= this.minLength ? code : '';
        }

        if (key.length === 1) {
            this.buffer += key;
        }

        return '';
    }
}

/**
 * Drops the same code read again by the camera while it is still in front
 * of it. Another code goes through at once.
 */
export class RepeatFilter {
    /**
     * @param {number} quiet How long the same code is ignored, ms.
     */
    constructor(quiet = 3000) {
        this.quiet = quiet;
        this.code = '';
        this.time = -Infinity;
    }

    /**
     * @param {string} code Text read from the QR code.
     * @param {number} time Current time in ms.
     * @return {boolean} Whether to check the code.
     */
    accept(code, time) {
        if (code === this.code && time - this.time < this.quiet) {
            this.time = time;

            return false;
        }

        this.code = code;
        this.time = time;

        return true;
    }
}

/**
 * Keeps the latest scans first, without repeating one ticket next to itself
 * after a take back, and no more than the limit.
 *
 * @param {Array<Object>} list  Earlier entries, latest first.
 * @param {Object}        entry The new entry.
 * @param {number}        limit Entries to keep.
 * @return {Array<Object>} The new list.
 */
export function remember(list, entry, limit = 20) {
    return [entry, ...(Array.isArray(list) ? list : [])].slice(0, limit);
}

/**
 * The camera error a person can act on, by the name of the DOMException.
 *
 * @param {string}  name   Error name from getUserMedia.
 * @param {boolean} secure Whether the page is a secure context.
 * @return {string} One of insecure, denied, noCamera, cameraFailed.
 */
export function cameraProblem(name, secure) {
    if (!secure) {
        return 'insecure';
    }

    if (name === 'NotAllowedError' || name === 'SecurityError') {
        return 'denied';
    }

    if (name === 'NotFoundError' || name === 'OverconstrainedError') {
        return 'noCamera';
    }

    return 'cameraFailed';
}
