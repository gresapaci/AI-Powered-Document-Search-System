// Fails the build when a Blade template asks @vite for a file that the
// production manifest does not contain, or when a compiled file is missing.
// Run after `npm run build` (the Dockerfile does this).
import { existsSync, readdirSync, readFileSync, statSync } from 'node:fs';
import { join } from 'node:path';

const manifestPath = 'public/build/manifest.json';

if (!existsSync(manifestPath)) {
    console.error(`Missing ${manifestPath}. Run "npm run build" first.`);
    process.exit(1);
}

const manifest = JSON.parse(readFileSync(manifestPath, 'utf8'));
const problems = [];

function* bladeFiles(dir) {
    for (const name of readdirSync(dir)) {
        const path = join(dir, name);
        if (statSync(path).isDirectory()) yield* bladeFiles(path);
        else if (name.endsWith('.blade.php')) yield path;
    }
}

for (const file of bladeFiles('resources/views')) {
    const source = readFileSync(file, 'utf8');

    for (const directive of source.matchAll(/@vite\(\s*(\[[^\]]*\]|'[^']*'|"[^"]*")\s*\)/g)) {
        for (const entry of directive[1].matchAll(/['"]([^'"]+)['"]/g)) {
            if (!manifest[entry[1]]) {
                problems.push(`${file}: "${entry[1]}" is not in the Vite manifest (import CSS from a JS entry, or add it to vite.config.js input).`);
            }
        }
    }
}

for (const [key, chunk] of Object.entries(manifest)) {
    for (const asset of [chunk.file, ...(chunk.css ?? []), ...(chunk.assets ?? [])]) {
        if (!existsSync(join('public/build', asset))) {
            problems.push(`manifest entry "${key}" references missing file ${asset}`);
        }
    }
}

if (problems.length) {
    console.error('Vite asset verification FAILED:\n - ' + problems.join('\n - '));
    process.exit(1);
}

console.log(`Vite asset verification passed (${Object.keys(manifest).length} manifest entries).`);
