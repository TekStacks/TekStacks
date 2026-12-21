// TekStacks opens this device's own camera only on a phone or tablet, or in a phone sized window. On a computer it
// never does: it offers Upload and "Use your phone" instead. <html> carries .device-camera while this holds, so the
// camera: CSS classes and window.tekScanStart() agree.

const mobileViewport = window.matchMedia('(width < 48rem)');   // below Tailwind's md
const coarseOnly = window.matchMedia('(pointer: coarse)');
const anyFine = window.matchMedia('(any-pointer: fine)');

/** A phone or tablet, not a laptop: a touchscreen Windows laptop has a trackpad or mouse too, so it is a computer. */
export function isPhoneOrTablet() {
    return (coarseOnly.matches && !anyFine.matches)
        || navigator.userAgentData?.mobile === true
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);   // iPadOS reports itself as a Mac
}

export function usesDeviceCamera() {
    return mobileViewport.matches || isPhoneOrTablet();
}

function apply() {
    document.documentElement.classList.toggle('device-camera', usesDeviceCamera());
}

apply();
[mobileViewport, coarseOnly, anyFine].forEach((query) => query.addEventListener('change', apply));

window.tekUsesDeviceCamera = usesDeviceCamera;
