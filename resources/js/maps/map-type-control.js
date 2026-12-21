// Type and theme are separate: picking a type keeps light or dark, and the theme switch keeps the type. The control
// only reports the pick; the map resolves the type and theme to a style. The choice is kept in localStorage as
// `map-type`, so every map remembers it for the person in that browser.

const STORAGE_KEY = 'map-type';

export function initialMapType(config) {
    try {
        const kept = window.localStorage.getItem(STORAGE_KEY);
        if (kept && config.styles?.[kept]) {
            return kept;
        }
    } catch {
        // Storage blocked (private window, site data off): open on the default.
    }

    return config.styles?.[config.defaultStyle] ? config.defaultStyle : Object.keys(config.styles ?? {})[0];
}

export function keepMapType(type) {
    try {
        window.localStorage.setItem(STORAGE_KEY, type);
    } catch {
    }
}

export function styleUrl(config, type, dark) {
    const styles = config.styles ?? {};
    const entry = styles[type] ?? styles[config.defaultStyle] ?? Object.values(styles)[0] ?? {};

    return (dark ? entry.dark : entry.light) ?? entry.light ?? '';
}

export class MapTypeControl {
    /**
     * @param {Record<string, {label: string}>} styles  the map's types, in order
     * @param {string} type  the active type
     * @param {(type: string) => void} onSelect  called when a different type is picked
     */
    constructor(styles, type, onSelect) {
        this.styles = styles;
        this.type = type;
        this.onSelect = onSelect;
        this.buttons = new Map();
    }

    onAdd() {
        const container = document.createElement('div');
        container.className = 'maplibregl-ctrl maplibregl-ctrl-group map-type-control';
        container.setAttribute('role', 'group');
        container.setAttribute('aria-label', 'Map type');

        for (const [key, { label }] of Object.entries(this.styles)) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = label;
            button.addEventListener('click', () => {
                if (this.type === key) {
                    return;
                }
                this.setActive(key);
                this.onSelect(key);
            });
            this.buttons.set(key, button);
            container.appendChild(button);
        }

        this.container = container;
        this.setActive(this.type);

        return container;
    }

    setActive(type) {
        this.type = type;
        for (const [key, button] of this.buttons) {
            button.classList.toggle('is-active', key === type);
            button.setAttribute('aria-pressed', key === type ? 'true' : 'false');
        }
    }

    onRemove() {
        this.container?.remove();
        this.container = null;
        this.buttons.clear();
    }
}
