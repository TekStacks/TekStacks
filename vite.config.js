import { existsSync, readdirSync } from 'node:fs';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Built assets are the default. `npm run dev` serves on VITE_PORT, 5190 unless
// set, behind a TLS proxy on port 443 that forwards Vite's asset paths and its
// HMR websocket.
const port = Number(process.env.VITE_PORT ?? 5190);

// Entries the packages under packages/ bring, each package's resources/css/*.css and resources/js/*.js, built only
// where the package is installed (the marketing site's Open PRO theme is one).
const packageEntries = (existsSync('packages') ? readdirSync('packages') : []).flatMap((name) => ['css', 'js'].flatMap((kind) => {
    const folder = `packages/${name}/resources/${kind}`;

    return existsSync(folder) ? readdirSync(folder).filter((file) => file.endsWith(`.${kind}`)).sort().map((file) => `${folder}/${file}`) : [];
}));

export default defineConfig({
    plugins: [
        laravel({
            // app: the Mosaic based app on tenant hosts and app.; a package's own theme, such
            // as the Open PRO based site on the apex, is its own entry, so the two never mix.
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/hand-off.js', ...packageEntries],
            refresh: true,
        }),
        tailwindcss(),
        // zxing-wasm falls back to jsDelivr for its WebAssembly when no locateFile is given. resources/js/scanner.js
        // always gives one (the build's own copy), so the CDN address is dead code; it is taken out so the build names
        // no CDN at all.
        {
            name: 'zxing-no-cdn',
            transform(code, id) {
                if (!/[\\/](zxing-wasm|barcode-detector)[\\/]/.test(id) || !code.includes('fastly.jsdelivr.net')) {
                    return null;
                }

                return { code: code.replace(/https:\/\/fastly\.jsdelivr\.net\/npm\/zxing-wasm@[^/]+\/dist\/\$\{[^}]+\}\//g, ''), map: null };
            },
        },
    ],
    worker: {
        // The street map's worker (resources/js/maps/maplibre-worker.js) imports MapLibre's worker for what it does when
        // it runs. MapLibre's package says its dist files have no side effects, which would drop that import, so this
        // one module is marked as having them.
        plugins: () => [{
            name: 'maplibre-worker-side-effects',
            enforce: 'pre',
            async resolveId(source, importer, options) {
                if (source !== 'maplibre-gl/dist/maplibre-gl-worker.mjs') {
                    return null;
                }
                const resolved = await this.resolve(source, importer, { ...options, skipSelf: true });

                return resolved && { ...resolved, moduleSideEffects: true };
            },
        }],
    },
    server: {
        host: '0.0.0.0',
        port,
        strictPort: true,
        origin: 'https://tekstacks.test',
        cors: { origin: /^https:\/\/([a-z0-9-]+\.)*tekstacks\.test$/ },
        hmr: {
            host: 'tekstacks.test',
            protocol: 'wss',
            clientPort: 443,
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
