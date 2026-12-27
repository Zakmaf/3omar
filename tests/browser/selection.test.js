const assert = require('node:assert/strict');
const { execFileSync } = require('node:child_process');
const { readdirSync } = require('node:fs');
const { resolve } = require('node:path');
const { test } = require('node:test');
const { scripts } = require('../../package.json');

const root = resolve(__dirname, '../..');
const contracts = readdirSync(resolve(__dirname, 'contracts'), { recursive: true })
    .filter(file => file.endsWith('.spec.js'))
    .sort();

// Rejouer les arguments des scripts npm avec le binaire local, sans navigateur.
function list(script, args = [], captureDir) {
    const [command, action, ...options] = scripts[script].split(' ');
    assert.deepEqual([command, action], ['playwright', 'test']);
    const output = execFileSync(process.execPath, [
        'node_modules/.bin/playwright', 'test', ...options, ...args, '--list', '--reporter=json',
    ], {
        cwd: root, encoding: 'utf8', env: { ...process.env, CAPTURE_DIR: captureDir },
    });
    const { config, suites } = JSON.parse(output);
    const directory = script === 'test:browser:captures' ? 'captures' : 'contracts';
    assert.equal(config.rootDir, resolve(__dirname, directory));
    if (script === 'test:browser:update') {
        assert.equal(config.updateSnapshots, 'changed');
    }
    return suites;
}

function files(suites) {
    return suites.map(suite => suite.file).sort();
}

for (const script of ['test:browser', 'test:browser:update']) {
    test(`${script} ne découvre que les contrats`, () => {
        assert.deepEqual(files(list(script)), contracts);
    });

    test(`${script} reste limité aux contrats avec des options seules`, () => {
        assert.deepEqual(files(list(script, ['--workers=2', '--grep', '.*'])), contracts);
    });

    test(`${script} reste limité aux contrats avec un filtre large et CAPTURE_DIR`, () => {
        assert.deepEqual(files(list(script, ['tests/browser'], 'ailleurs')), contracts);
    });

    test(`${script} accepte un fichier seul`, () => {
        const file = 'result-structure.spec.js';
        assert.deepEqual(files(list(script, [`tests/browser/contracts/${file}`])), [file]);
    });
}

for (const captureDir of [undefined, 'ailleurs']) {
    test(`test:browser:captures sélectionne les neuf PNG ${captureDir ? 'avec' : 'sans'} CAPTURE_DIR`, () => {
        const suites = list('test:browser:captures', [], captureDir);
        assert.deepEqual(files(suites), ['result-captures.spec.js']);
        const png = readdirSync(resolve(root, 'docs/ux/122-result-layout')).filter(file => file.endsWith('.png'));
        assert.equal(png.length, 9);
        assert.deepEqual(suites[0].specs.map(spec => spec.title).sort(),
            png.map(file => `capture ${file.slice(0, -4)}`).sort());
    });
}
