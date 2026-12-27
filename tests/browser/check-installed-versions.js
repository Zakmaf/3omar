// Vérification dans le conteneur qui monte le volume npm du lanceur.
const { readFileSync } = require('node:fs');
const { resolve } = require('node:path');

const read = (file) => JSON.parse(readFileSync(resolve(__dirname, '../..', file), 'utf8'));
const { packages } = read('package-lock.json');
const volume = process.argv[2];

for (const name of ['@playwright/test', 'playwright', 'playwright-core', 'axe-core', '@axe-core/playwright']) {
    const dir = `node_modules/${name}`;
    const expected = packages?.[dir]?.version;
    let actual;
    try {
        actual = read(`${dir}/package.json`)?.version;
    } catch (error) {
        actual = error.code === 'ENOENT' ? 'absent' : 'manifeste illisible';
    }

    if (typeof expected !== 'string' || !expected || actual !== expected) {
        console.error(`ERREUR: ${name} : attendu ${expected ?? 'absent du verrou'}, obtenu ${actual ?? 'version absente'}.`);
        process.exitCode = 1;
    }
}

if (process.exitCode) {
    console.error(`ERREUR: volume ${volume} : relancer npm ci sur ce volume (docs/DEVELOPPEMENT.md, Tests navigateur, étape 5).`);
}
