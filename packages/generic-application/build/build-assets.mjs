// Build only this generic module; never scan a private checkout or environment.
import {copyFileSync, mkdirSync, readFileSync, realpathSync, readdirSync} from 'node:fs';
import {createRequire} from 'node:module';
import {join, resolve} from 'node:path';
import {fileURLToPath, pathToFileURL} from 'node:url';

const root = realpathSync(fileURLToPath(new URL('../', import.meta.url)));
const output = realpathSync(process.argv[2]);
if (readdirSync(output).length) throw Error('Use an empty generated-asset directory');
const scope = JSON.parse(readFileSync(join(root, 'BUILD_SCOPE.json')));
if (scope.publication_scope !== 'generic_synthetic_slice_only' || scope.full_application !== false) throw Error('Wrong source scope');
process.chdir(root);
const dependencies = realpathSync(process.argv[3] || root);
const dependencyRequire = createRequire(join(dependencies, 'package.json'));
const {build} = await import(pathToFileURL(join(dependencies, 'node_modules/vite/dist/node/index.js')));
const {default: laravel} = await import(pathToFileURL(dependencyRequire.resolve('laravel-vite-plugin')));
const {default: tailwindcss} = await import(pathToFileURL(dependencyRequire.resolve('@tailwindcss/vite')));
const boundedScan = {
    name: 'generic-module-only', enforce: 'pre',
    transform(source, filename) {
        if (filename !== resolve(root, 'resources/css/app.css')) return null;
        if (!source.includes("@import 'tailwindcss';")) throw Error('Unknown CSS entry');
        return source.replace("@import 'tailwindcss';", "@import 'tailwindcss' source(none);")
            .replace(/^@source[^\n]+\n/gm, '')
            .concat("\n@source '../views/**/*.blade.php';\n@source '../js/*.js';\n");
    },
};
await build({root, plugins: [boundedScan, laravel({input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/property-gallery.js'], refresh: false}), tailwindcss()],
    configFile: false, publicDir: false, envDir: output, logLevel: 'warn',
    resolve: {alias: [
        {find: /^axios$/, replacement: join(dependencies, 'node_modules/axios/index.js')},
        {find: /^glightbox$/, replacement: dependencyRequire.resolve('glightbox')},
        {find: /^glightbox\/dist\/css\/glightbox\.css$/, replacement: dependencyRequire.resolve('glightbox/dist/css/glightbox.css')},
        {find: /^tailwindcss$/, replacement: dependencyRequire.resolve('tailwindcss/index.css')},
    ]}, build: {outDir: join(output, 'build'), emptyOutDir: false}});
const manifest = JSON.parse(readFileSync(join(output, 'build/manifest.json')));
for (const entry of ['resources/css/app.css', 'resources/js/app.js', 'resources/js/property-gallery.js']) {
    if (!manifest[entry]?.isEntry || !manifest[entry].file.startsWith('assets/')) throw Error('Missing Vite entry');
}
mkdirSync(join(output, 'catalogue'));
copyFileSync(join(root, 'public/catalogue/illustration.svg'), join(output, 'catalogue/illustration.svg'));
process.stdout.write(JSON.stringify({generic_assets_built: true, private_sources_read: false, deployed: false}) + '\n');
