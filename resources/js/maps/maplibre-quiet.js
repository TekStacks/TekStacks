// Amazon's styles filter, sort and size labels with arithmetic on tile properties (population, sort rank) that are null
// on many features. MapLibre reports "Expected value to be of type number, but found null instead" for each while
// parsing tiles, and carries on with the expression's default, so the map draws correctly. It is Amazon's style, not
// TekStacks, so only that exact message is dropped; everything else logs as usual.
// MapLibre 6 parses tiles in its worker and logs it there as console.warn, so this runs inside the worker and on the
// page.

const BENIGN = /Expected value to be of type .*, but found null instead/;

let installed = false;

export function quietMapConsole() {
    if (installed || typeof console === 'undefined') {
        return;
    }
    installed = true;

    for (const level of ['warn', 'error']) {
        if (typeof console[level] !== 'function') {
            continue;
        }
        const original = console[level].bind(console);
        console[level] = (...args) => {
            if (BENIGN.test(args.map((arg) => arg?.message ?? String(arg)).join(' '))) {
                return;
            }
            original(...args);
        };
    }
}
