// Two views of one client's circuits: a schematic (Cytoscape.js with the ELK layout) that people arrange by dragging,
// with the internet and each private network as clouds, and a street map (MapLibre GL JS over Amazon Location). Both
// libraries load only on this page.

import { MapTypeControl, initialMapType, keepMapType, styleUrl } from './maps/map-type-control.js';
import { quietMapConsole } from './maps/maplibre-quiet.js';

export const KINDS = {
    internet: { label: 'Internet', color: '#3b82f6' },
    mpls: { label: 'MPLS', color: '#8b5cf6' },
    vpls: { label: 'VPLS / Metro Ethernet', color: '#65a30d' },
    p2p: { label: 'Point to point', color: '#14b8a6' },
    dark_fiber: { label: 'Dark fiber', color: '#f59e0b' },
    cellular: { label: 'Cellular', color: '#ec4899' },
    other: { label: 'Other', color: '#6b7280' },
};
const RED = '#dc2626';
export const STATUSES = {
    active: { label: 'Active', color: '#6b7280', dash: false },
    planned: { label: 'Planned', color: '#6b7280', dash: true },
    disconnected: { label: 'Disconnected', color: RED, dash: false, cross: true },
};
const FONT = 'Inter, ui-sans-serif, system-ui, sans-serif';

const CLOUD = (fill, stroke) => 'data:image/svg+xml;utf8,' + encodeURIComponent(
    `<svg xmlns="http://www.w3.org/2000/svg" width="160" height="96" viewBox="0 0 160 96"><path d="M40 88a24 24 0 0 1-2-48a34 34 0 0 1 64-14a26 26 0 0 1 36 22a20 20 0 0 1 2 40z" fill="${fill}" stroke="${stroke}" stroke-width="3"/></svg>`,
);

let cytoscapeReady = null;
function loadCytoscape() {
    cytoscapeReady ??= Promise.all([import('cytoscape'), import('cytoscape-elk'), import('cytoscape-svg')]).then(([cy, elk, svg]) => {
        cy.default.use(elk.default);
        cy.default.use(svg.default);

        return cy.default;
    });

    return cytoscapeReady;
}

const isDark = () => document.documentElement.classList.contains('dark');

function palette(dark) {
    return dark
        ? { bg: '#1f2937', text: '#e5e7eb', node: '#111827', border: '#4b5563', cloud: '#1e3a5f', cloudStroke: '#60a5fa', fadedText: '#9ca3af', fadedBorder: '#374151' }
        : { bg: '#ffffff', text: '#1f2937', node: '#f9fafb', border: '#9ca3af', cloud: '#eff6ff', cloudStroke: '#3b82f6', fadedText: '#6b7280', fadedBorder: '#d1d5db' };
}

// About how many pixels wide a letter of a node's name is.
const LETTER = 7.4;

// How much of a cloud's width its name may take.
const CLOUD_TEXT = 0.66;

// How many lines a name takes when it wraps at a width, by its words.
function wrappedLines(name, width) {
    let left = 0;

    return name.split(/\s+/).reduce((lines, word) => {
        const fits = left >= word.length * LETTER;
        left = (fits ? left : width) - (word.length + 1) * LETTER;

        return fits ? lines : lines + 1;
    }, 0);
}

// How wide a node is drawn, and how far below its middle its name sits. A location holds its name on one line. A cloud
// grows until its name fits: on one line, or on several in the lower part, where the cloud is widest.
function nodeSize({ name, type }) {
    if (type === 'location') {
        return { w: Math.max(96, name.length * LETTER + 28), down: 0 };
    }
    const longest = Math.max(...name.split(/\s+/).map((word) => word.length)) * LETTER;
    let w = Math.max(120, longest / CLOUD_TEXT);
    while (wrappedLines(name, w * CLOUD_TEXT) > 1 && wrappedLines(name, w * CLOUD_TEXT) * 14 > w * 0.24) {
        w += 4;
    }

    return { w, down: wrappedLines(name, w * CLOUD_TEXT) > 1 ? w * 0.106 : 6 };
}

function schematicStyle(dark) {
    const p = palette(dark);
    // Cytoscape draws only images it has already loaded, so the dark style also holds the light cloud, unseen: an
    // export switches to the light style and draws at once.
    const light = palette(false);
    const clouds = [CLOUD(p.cloud, p.cloudStroke), ...(dark ? [CLOUD(light.cloud, light.cloudStroke)] : [])];

    return [
        { selector: 'node', style: {
            shape: 'round-rectangle', width: 'data(w)', height: 38, 'background-color': p.node, 'border-width': 1.5, 'border-color': p.border,
            label: 'data(name)', color: p.text, 'font-size': 12, 'font-family': FONT, 'font-weight': 600, 'text-valign': 'center', 'text-halign': 'center',
        } },
        { selector: 'node[type != "location"]', style: {
            shape: 'rectangle', width: 'data(w)', height: (n) => n.data('w') * 0.6, 'background-opacity': 0, 'border-width': 0,
            'text-wrap': 'wrap', 'text-max-width': (n) => `${n.data('w') * CLOUD_TEXT}px`,
            'background-image': clouds, 'background-image-opacity': [1, 0], 'background-fit': 'contain', 'background-clip': 'none', 'text-margin-y': 'data(down)',
        } },
        { selector: 'node.faded', style: { 'background-color': p.bg, 'border-color': p.fadedBorder, color: p.fadedText, 'background-image-opacity': [0.35, 0] } },
        { selector: 'node:grabbed, node:selected', style: { 'border-color': '#3b82f6', 'border-width': 2 } },
        { selector: 'edge', style: {
            width: 3, 'curve-style': 'bezier', 'control-point-step-size': 28, 'line-color': (e) => (KINDS[e.data('kind')] ?? KINDS.other).color,
        } },
        { selector: 'edge[status = "planned"]', style: { 'line-style': 'dashed', 'line-dash-pattern': [9, 6] } },
        { selector: 'edge[status = "disconnected"]', style: {
            'line-color': RED, label: '×', color: RED, 'font-size': 28, 'font-weight': 700, 'font-family': FONT,
            'text-background-color': p.bg, 'text-background-opacity': 1, 'text-background-shape': 'round-rectangle', 'text-background-padding': 1,
        } },
        { selector: 'edge.hover', style: { width: 6 } },
        { selector: '.hidden', style: { display: 'none' } },
    ];
}

// The kinds drawn, then each status with whether its switch is on.
function legendItems(edges, statuses) {
    const kinds = [...new Set(edges.map((e) => e.kind))].sort((a, b) => Object.keys(KINDS).indexOf(a) - Object.keys(KINDS).indexOf(b));

    return [
        ...kinds.map((k) => ({ label: (KINDS[k] ?? KINDS.other).label, color: (KINDS[k] ?? KINDS.other).color, dash: false })),
        ...Object.entries(STATUSES).map(([status, item]) => ({ ...item, status, on: statuses[status] !== false })),
    ];
}

function download(name, blob) {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = name;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

// Pixels between the middles of two circuits' lines that join the same two locations on the street map.
const LINE_SPACING = 10;

// The street map's lines: each circuit whose two ends are placed, with its coordinates and how many pixels it sits to
// the right of the straight line between them. Circuits between the same two places run the same way and spread evenly
// around that line; one alone stays on it.
function streetLines(edges, at) {
    const between = {};
    edges.filter((edge) => at[edge.source] && at[edge.target]).forEach((edge) => {
        const coordinates = [at[edge.source], at[edge.target]].sort(([x1, y1], [x2, y2]) => x1 - x2 || y1 - y2);
        (between[coordinates.join()] ??= []).push({ edge, coordinates });
    });

    return Object.values(between).flatMap((lines) => lines.map((line, i) => ({ ...line, offset: (i - (lines.length - 1) / 2) * LINE_SPACING })));
}

const escapeXml = (s) => String(s).replace(/[<>&"']/g, (c) => ({ '<': '&lt;', '>': '&gt;', '&': '&amp;', '"': '&quot;', "'": '&apos;' }[c]));

// MapLibre owns the outer element's transform to place it, so the hover scale is on the pin inside.
function locationMarker(name) {
    const element = document.createElement('div');
    element.className = 'circuit-map-marker';
    element.setAttribute('role', 'img');
    element.setAttribute('aria-label', name);
    element.innerHTML = '<span class="circuit-map-pin"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor"'
        + ' stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 21V5a1 1 0 0 1 1-1h9a1 1 0 0 1 1 1v16"/>'
        + '<path d="M15 9h4a1 1 0 0 1 1 1v11"/><path d="M3 21h18"/><path d="M8 8h3M8 12h3M8 16h3"/></svg></span>'
        + `<span class="circuit-map-label">${escapeXml(name)}</span>`;

    return element;
}

const STATUS_CLASS = { active: 'is-active', planned: 'is-planned', disconnected: 'is-disconnected' };

// "Private network: Acme WAN": the ones a location's circuits run into, leaving out one reached only by a disconnected
// circuit and marking one reached only by planned ones. Empty when it is on none.
function networksLine(networks, lines) {
    const names = networks.flatMap(({ id, name }) => {
        const statuses = lines.filter((e) => e.target === id && e.status !== 'disconnected').map((e) => e.status);

        return statuses.length ? [name + (statuses.every((status) => status === 'planned') ? ' (planned)' : '')] : [];
    });

    return names.length ? `Private network${names.length > 1 ? 's' : ''}: ${names.join(', ')}` : '';
}

function locationPopup(node, lines, networks) {
    const on = networksLine(networks, lines);

    return '<div class="circuit-map-popup-body">'
        + (node.image ? `<a href="${escapeXml(node.url)}" tabindex="-1"><img src="${escapeXml(node.image)}" alt="" class="circuit-map-popup-image" loading="lazy"></a>` : '')
        + `<a href="${escapeXml(node.url)}" class="circuit-map-popup-title">${escapeXml(node.name)}</a>`
        + (node.address ? `<div class="circuit-map-popup-subtitle">${escapeXml(node.address)}</div>` : '')
        + (on ? `<div class="circuit-map-popup-line">${escapeXml(on)}</div>` : '')
        + lines.map((e) => `<div class="circuit-map-popup-line"><a href="${escapeXml(e.url)}">${escapeXml(e.label)}</a>`
            + (e.speed ? ` <span>${escapeXml(e.speed)}</span>` : '')
            + ` <span class="circuit-map-popup-status ${STATUS_CLASS[e.status] ?? ''}">${escapeXml(e.statusLabel)}</span></div>`).join('')
        + '</div>';
}

export function registerCircuitMap(Alpine) {
    Alpine.data('circuitMap', (config) => ({
        config,
        data: null,
        failed: false,
        filters: { provider: '', kind: '', statuses: Object.fromEntries(Object.keys(STATUSES).map((status) => [status, true])) },
        tip: null,
        cy: null,
        map: null,
        mapType: null,
        markers: [],
        crosses: [],

        async init() {
            this.dark = isDark();
            try {
                const response = await fetch(config.data, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!response.ok) {
                    throw new Error(response.statusText);
                }
                this.data = await response.json();
            } catch {
                this.failed = true;

                return;
            }
            if (this.data.nodes.length === 0) {
                return;
            }
            await this.$nextTick();
            config.view === 'street' ? await this.drawStreet() : await this.drawSchematic();

            this.$watch('filters', () => this.applyFilters(), { deep: true });
            this.themeObserver = new MutationObserver(() => this.retheme());
            this.themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
        },

        destroy() {
            this.themeObserver?.disconnect();
            this.cy?.destroy();
            this.map?.remove();
        },

        get providers() {
            return [...new Set((this.data?.edges ?? []).concat(this.data?.loose ?? []).map((e) => e.provider))].sort();
        },

        get legend() {
            return legendItems(this.data?.edges ?? [], this.filters.statuses);
        },

        // The legend drawn on an export: without the entries of hidden statuses.
        get exportLegend() {
            return this.legend.filter((item) => item.on !== false);
        },

        get unplaced() {
            return (this.data?.nodes ?? []).filter((n) => n.type === 'location' && n.unplaced);
        },

        shows(edge) {
            const f = this.filters;

            return (!f.provider || edge.provider === f.provider) && (!f.kind || edge.kind === f.kind) && f.statuses[edge.status] !== false;
        },

        filtered() {
            return this.filters.provider !== '' || this.filters.kind !== '' || Object.values(this.filters.statuses).includes(false);
        },

        // The ids of the nodes to fade: none, or while anything is filtered those with no matching circuit, drawn or not.
        fadedNodes() {
            if (!this.filtered()) {
                return new Set();
            }
            const circuits = [...(this.data?.edges ?? []), ...(this.data?.loose ?? [])];
            const matched = new Set(circuits.filter((e) => this.shows(e)).flatMap((e) => [e.source, e.target]));

            return new Set((this.data?.nodes ?? []).map((n) => n.id).filter((id) => !matched.has(id)));
        },

        toggleStatus(status) {
            this.filters.statuses[status] = !this.filters.statuses[status];
        },

        async drawSchematic() {
            const cytoscape = await loadCytoscape();
            const saved = this.data.positions ?? {};
            const elements = [
                ...this.data.nodes.map((n) => ({ data: { ...n, ...nodeSize(n) }, position: saved[n.id] ? { ...saved[n.id] } : undefined })),
                ...this.data.edges.map((e) => ({ data: { ...e } })),
            ];
            this.cy = cytoscape({
                container: this.$refs.canvas,
                elements,
                style: schematicStyle(isDark()),
                layout: { name: 'preset' },
                autoungrabify: !config.canPlace,
                boxSelectionEnabled: false,
                minZoom: 0.2,
                maxZoom: 3,
            });

            if (this.data.nodes.every((n) => saved[n.id])) {
                this.cy.fit(undefined, 40);
            } else {
                this.layout(saved);
            }

            this.cy.on('mouseover', 'edge', (event) => {
                event.target.addClass('hover');
                const at = event.target.renderedMidpoint();
                this.tip = { x: at.x, y: at.y, ...event.target.data() };
                this.$refs.canvas.style.cursor = 'pointer';
            });
            this.cy.on('mouseout', 'edge', (event) => {
                event.target.removeClass('hover');
                this.tip = null;
                this.$refs.canvas.style.cursor = '';
            });
            this.cy.on('tap', 'edge', (event) => this.open(event.target.data('url')));
            this.cy.on('viewport', () => (this.tip = null));
            this.cy.on('dragfree', 'node', (event) => {
                if (!config.canPlace) {
                    return;
                }
                const positions = {};
                event.target.forEach((node) => (positions[node.id()] = node.position()));
                this.$wire.place(positions);
            });
        },

        layout(saved = {}) {
            const layout = this.cy.elements().layout({
                name: 'elk',
                fit: false,
                animate: false,
                nodeDimensionsIncludeLabels: true,
                elk: {
                    algorithm: 'layered',
                    'elk.direction': 'UP',
                    'elk.layered.spacing.nodeNodeBetweenLayers': 90,
                    'elk.spacing.nodeNode': 48,
                    'elk.layered.nodePlacement.strategy': 'BRANDES_KOEPF',
                },
            });
            layout.one('layoutstop', () => {
                Object.entries(saved).forEach(([id, position]) => this.cy.getElementById(id).position({ ...position }));
                this.cy.fit(undefined, 40);
            });
            layout.run();
        },

        relayout() {
            this.data.positions = {};
            this.layout({});
        },

        async drawStreet() {
            const map = config.map;
            if (!map) {
                return;
            }
            const [module, worker] = await Promise.all([import('maplibre-gl'), import('./maps/maplibre-worker.js?worker&url'),
                import('maplibre-gl/dist/maplibre-gl.css')]);
            const maplibregl = module.default ?? module;
            quietMapConsole();
            maplibregl.setWorkerUrl(worker.default);
            this.maplibre = maplibregl;
            const placed = this.data.nodes.filter((n) => n.type === 'location' && n.lat !== null && n.lng !== null);

            this.mapType = initialMapType(map);

            this.map = new maplibregl.Map({
                container: this.$refs.street,
                style: styleUrl(map, this.mapType, isDark()),
                center: [-96, 38],
                zoom: 3,
                attributionControl: { compact: true },
                dragRotate: false,
                touchPitch: false,
                maxPitch: 0,
                // The public key, on a company subdomain only: Amazon's sprites, glyphs and tiles need it added, and
                // only on Amazon's map host. Through the proxy no key is ever in the browser.
                transformRequest: (url) => (map.key && url.startsWith(`${map.host}/`) && !url.includes('key=')
                    ? { url: `${url}${url.includes('?') ? '&' : '?'}key=${encodeURIComponent(map.key)}` }
                    : { url }),
            });
            this.map.touchZoomRotate.disableRotation();
            this.map.keyboard.disableRotation();
            this.map.addControl(new maplibregl.NavigationControl({ showCompass: false }), 'top-right');
            this.typeControl = new MapTypeControl(map.styles, this.mapType, (type) => this.setMapType(type));
            this.map.addControl(this.typeControl, 'top-left');

            if (placed.length === 1) {
                this.map.jumpTo({ center: [placed[0].lng, placed[0].lat], zoom: 12 });
            } else if (placed.length > 1) {
                const bounds = new maplibregl.LngLatBounds();
                placed.forEach((n) => bounds.extend([n.lng, n.lat]));
                this.map.fitBounds(bounds, { padding: 70, maxZoom: 13, duration: 0 });
            }

            const networks = this.data.nodes.filter((n) => n.type === 'network');
            placed.forEach((node) => {
                const lines = [...this.data.edges, ...this.data.loose].filter((e) => e.source === node.id || e.target === node.id);
                const popup = new maplibregl.Popup({ offset: 16, maxWidth: '300px', className: 'circuit-map-popup' }).setHTML(locationPopup(node, lines, networks));
                this.markers.push({ node, marker: new maplibregl.Marker({ element: locationMarker(node.name), anchor: 'left', offset: [-13, 0] })
                    .setLngLat([node.lng, node.lat]).setPopup(popup).addTo(this.map) });
            });

            // Amazon's styles ask for a globe; a network map stays flat, after every style load (a type or theme
            // switch).
            this.map.on('style.load', () => {
                try {
                    this.map.setProjection({ type: 'mercator' });
                } catch {
                    // The style is mid swap; the next style.load sets it.
                }
            });
            this.map.on('style.load', () => this.streetLayers());
            // A pin sits on the lines that meet at it, and MapLibre reports a click on a pin to the map too: a pin
            // opens its popup, never the line underneath.
            const onPin = (event) => !!event.originalEvent?.target?.closest?.('.maplibregl-marker');
            // Both layers in one listener, so moving from a line to one beside it on the other layer never clears the tip.
            const layers = ['circuits-solid', 'circuits-planned'];
            this.map.on('mousemove', layers, (event) => {
                const feature = event.features?.[0];
                if (onPin(event)) {
                    this.tip = null;
                } else if (feature) {
                    this.map.getCanvas().style.cursor = 'pointer';
                    this.tip = { x: event.point.x, y: event.point.y, ...this.data.edges.find((e) => e.id === feature.properties.id) };
                }
            });
            this.map.on('mouseleave', layers, () => {
                this.map.getCanvas().style.cursor = '';
                this.tip = null;
            });
            this.map.on('click', layers, (event) => !onPin(event) && event.features?.[0] && this.open(event.features[0].properties.url));
        },

        streetLayers() {
            const at = Object.fromEntries(this.data.nodes.filter((n) => n.lat !== null && n.lng !== null && n.lat !== undefined).map((n) => [n.id, [n.lng, n.lat]]));
            // Placed before filtering, so a line stays where it is when the one beside it is hidden.
            const features = streetLines(this.data.edges, at).filter(({ edge }) => this.shows(edge)).map(({ edge: e, coordinates, offset }) => ({
                type: 'Feature',
                properties: { id: e.id, url: e.url, status: e.status, offset, color: e.status === 'disconnected' ? RED : (KINDS[e.kind] ?? KINDS.other).color },
                geometry: { type: 'LineString', coordinates },
            }));
            const data = { type: 'FeatureCollection', features };

            if (this.map.getSource('circuits')) {
                this.map.getSource('circuits').setData(data);
            } else {
                this.map.addSource('circuits', { type: 'geojson', data });
                this.map.addLayer({ id: 'circuits-solid', type: 'line', source: 'circuits', filter: ['!=', ['get', 'status'], 'planned'],
                    layout: { 'line-cap': 'round' }, paint: { 'line-color': ['get', 'color'], 'line-width': 4, 'line-offset': ['get', 'offset'] } });
                this.map.addLayer({ id: 'circuits-planned', type: 'line', source: 'circuits', filter: ['==', ['get', 'status'], 'planned'],
                    paint: { 'line-color': ['get', 'color'], 'line-width': 4, 'line-offset': ['get', 'offset'], 'line-dasharray': [2, 1.5] } });
            }

            this.crosses.forEach((m) => m.remove());
            this.crosses = features.filter((f) => f.properties.status === 'disconnected').map((f) => {
                // The line is straight on the flat map, so its middle and its offset are worked out there, not in degrees.
                const { MercatorCoordinate, Marker } = this.maplibre;
                const [from, to] = f.geometry.coordinates.map((lngLat) => MercatorCoordinate.fromLngLat(lngLat));
                const [x, y] = [to.x - from.x, to.y - from.y];
                const pixels = f.properties.offset / (Math.hypot(x, y) || 1);
                const element = document.createElement('div');
                element.className = 'circuit-map-cross';
                element.textContent = '×';

                return new Marker({ element, offset: [-y * pixels, x * pixels] })
                    .setLngLat(new MercatorCoordinate(from.x + x / 2, from.y + y / 2).toLngLat()).addTo(this.map);
            });
        },

        applyFilters() {
            this.tip = null;
            const faded = this.fadedNodes();
            if (this.cy) {
                this.cy.batch(() => {
                    this.cy.edges().forEach((edge) => edge.toggleClass('hidden', !this.shows(edge.data())));
                    this.cy.nodes().forEach((node) => node.toggleClass('faded', faded.has(node.id())));
                });
            }
            if (this.map) {
                // The lines have no source until the style is in, and are then drawn with the filters set by that time.
                this.map.getSource('circuits') && this.streetLayers();
                this.markers.forEach(({ node, marker }) => marker.getElement().classList.toggle('is-faded', faded.has(node.id)));
            }
        },

        retheme() {
            const dark = isDark();
            if (dark === this.dark) {
                return;
            }
            this.dark = dark;
            this.cy?.style(schematicStyle(dark));
            this.map && this.restyle();
        },

        setMapType(type) {
            if (!type || type === this.mapType || !config.map?.styles?.[type]) {
                return;
            }
            this.mapType = type;
            this.typeControl?.setActive(type);
            keepMapType(type);
            this.restyle();
        },

        // A full reload rather than a diff, so style.load always fires and puts the circuit lines back.
        restyle() {
            const next = styleUrl(config.map, this.mapType, isDark());
            next && this.map.setStyle(next, { diff: false });
        },

        open(url) {
            window.location.href = url;
        },

        exportName(extension) {
            return `circuit-map-${new Date().toISOString().slice(0, 10)}.${extension}`;
        },

        withLightStyle(callback) {
            const dark = isDark();
            dark && this.cy.style(schematicStyle(false));
            try {
                return callback();
            } finally {
                dark && this.cy.style(schematicStyle(true));
            }
        },

        // Exports are always on a light background, for printing.
        exportSvg() {
            const inner = this.withLightStyle(() => this.cy.svg({ full: false, scale: 1, bg: '#ffffff' }));
            const root = new DOMParser().parseFromString(inner, 'image/svg+xml').documentElement;
            const width = parseFloat(root.getAttribute('width'));
            const height = parseFloat(root.getAttribute('height'));
            const items = this.exportLegend;
            let x = 16;
            const legend = items.map((item) => {
                const line = `<line x1="${x}" y1="20" x2="${x + 28}" y2="20" stroke="${item.color}" stroke-width="3"${item.dash ? ' stroke-dasharray="7 5"' : ''}/>`
                    + (item.cross ? `<text x="${x + 14}" y="27" text-anchor="middle" font-size="20" font-weight="700" fill="${RED}" font-family="${FONT}">×</text>` : '')
                    + `<text x="${x + 36}" y="24" font-size="12" fill="#374151" font-family="${FONT}">${escapeXml(item.label)}</text>`;
                x += 36 + item.label.length * 7 + 22;

                return line;
            }).join('');
            const total = Math.max(width, x);
            const svg = `<svg xmlns="http://www.w3.org/2000/svg" xmlns:xlink="http://www.w3.org/1999/xlink" width="${total}" height="${height + 40}" viewBox="0 0 ${total} ${height + 40}">`
                + `<rect width="100%" height="100%" fill="#ffffff"/>${root.outerHTML}<g transform="translate(0, ${height})">${legend}</g></svg>`;
            download(this.exportName('svg'), new Blob([svg], { type: 'image/svg+xml' }));
        },

        async exportPng() {
            const scale = 2;
            const blob = this.withLightStyle(() => this.cy.png({ output: 'blob', full: false, scale, bg: '#ffffff' }));
            const image = await createImageBitmap(blob);
            const legendHeight = 40 * scale;
            const items = this.exportLegend;
            const canvas = document.createElement('canvas');
            const context = canvas.getContext('2d');
            context.font = `${12 * scale}px ${FONT}`;
            const legendWidth = items.reduce((sum, item) => sum + (36 + 22) * scale + context.measureText(item.label).width, 16 * scale);
            canvas.width = Math.max(image.width, legendWidth);
            canvas.height = image.height + legendHeight;
            context.fillStyle = '#ffffff';
            context.fillRect(0, 0, canvas.width, canvas.height);
            context.drawImage(image, 0, 0);
            let x = 16 * scale;
            const y = image.height + 20 * scale;
            items.forEach((item) => {
                context.strokeStyle = item.color;
                context.lineWidth = 3 * scale;
                context.setLineDash(item.dash ? [7 * scale, 5 * scale] : []);
                context.beginPath();
                context.moveTo(x, y);
                context.lineTo(x + 28 * scale, y);
                context.stroke();
                if (item.cross) {
                    context.fillStyle = RED;
                    context.font = `700 ${20 * scale}px ${FONT}`;
                    context.textAlign = 'center';
                    context.fillText('×', x + 14 * scale, y + 7 * scale);
                    context.textAlign = 'left';
                }
                context.font = `${12 * scale}px ${FONT}`;
                context.fillStyle = '#374151';
                context.fillText(item.label, x + 36 * scale, y + 4 * scale);
                x += (36 + 22) * scale + context.measureText(item.label).width;
            });
            canvas.toBlob((png) => download(this.exportName('png'), png), 'image/png');
        },
    }));
}
