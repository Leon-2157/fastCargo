import { readFile, stat } from 'node:fs/promises';
import { isAbsolute, relative, resolve } from 'node:path';
import { resolveConfig } from 'vite';

const config = await resolveConfig({}, 'build', 'production');
const entryConfig = config.build.rolldownOptions?.input ?? config.build.rollupOptions.input;
const inputs = typeof entryConfig === 'string' ? [entryConfig] : Object.values(entryConfig ?? {});
const output = resolve(config.root, process.argv[2] ?? config.build.outDir);
const manifestName = config.build.manifest === true ? '.vite/manifest.json' : config.build.manifest;

if (!manifestName || inputs.length === 0) {
    throw new Error('Configure a Vite manifest and app entry points.');
}

const manifest = JSON.parse(await readFile(resolve(output, manifestName), 'utf8'));
for (const input of inputs) {
    const key = relative(config.root, resolve(config.root, input)).split('\\').join('/');
    if (manifest[key]?.isEntry !== true) {
        throw new Error(`Missing Vite entry: ${key}`);
    }
}

const files = new Set();
for (const [key, chunk] of Object.entries(manifest)) {
    for (const dependency of [...(chunk.imports ?? []), ...(chunk.dynamicImports ?? [])]) {
        if (!Object.hasOwn(manifest, dependency)) {
            throw new Error(`Missing Vite dependency ${dependency} for ${key}`);
        }
    }
    for (const file of [chunk.file, ...(chunk.css ?? []), ...(chunk.assets ?? [])]) {
        if (typeof file !== 'string' || isAbsolute(file) || file.split('/').includes('..')) {
            throw new Error(`Invalid asset path for ${key}`);
        }
        files.add(file);
    }
}

await Promise.all([...files].map(async (file) => {
    const asset = await stat(resolve(output, file));
    if (!asset.isFile() || asset.size === 0) {
        throw new Error(`Empty Vite asset: ${file}`);
    }
}));

console.log(`Verified ${inputs.length} Vite entry points and ${files.size} build files.`);
