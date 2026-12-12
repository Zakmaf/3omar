// Contrôle hors ligne avant Docker. Un mélange des versions peut casser le
// rapporteur après la réussite de tous les contrats (#359).
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

const read = (file) => readFileSync(resolve(__dirname, '../..', file), 'utf8');
const manifest = JSON.parse(read('package.json'));
const { packages } = JSON.parse(read('package-lock.json'));
const version = manifest.devDependencies['@playwright/test'];

if (!/^\d+\.\d+\.\d+$/.test(version)) {
    throw new Error('Épingler @playwright/test à une version exacte dans package.json');
}

function check(source, actual, expected = version) {
    if (actual !== expected) {
        console.error(`${source} : attendu ${expected}, obtenu ${actual ?? 'absent'}`);
        process.exitCode = 1;
    }
}

check('package.json overrides.playwright-core', manifest.overrides?.['playwright-core']);
check('package-lock.json @playwright/test déclaré', packages['']?.devDependencies?.['@playwright/test']);
for (const name of ['@playwright/test', 'playwright', 'playwright-core']) {
    check(`package-lock.json ${name}`, packages[`node_modules/${name}`]?.version);
}

const image = `mcr.microsoft.com/playwright:v${version}-noble`;
for (const file of ['tests/browser/run.sh', '.github/workflows/ci.yml', 'docs/DEVELOPPEMENT.md']) {
    const images = read(file).match(/mcr\.microsoft\.com\/playwright:[^\s"'}`]+/g);
    check(file, [...new Set(images)].join(' ') || undefined, image);
}
