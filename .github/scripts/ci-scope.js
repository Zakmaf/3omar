// La PR teste le commit de fusion. Son premier parent est la base intégrée.
const { execFileSync } = require('node:child_process');
const assert = require('node:assert/strict');

const guides = new Set(['AGENTS.md', 'CLAUDE.md', 'CONTRIBUTING.md', 'README.md', 'SECURITY.md']);

function scope(event, files) {
    if (event !== 'pull_request' || !files.length) return 'full';
    if (files.some(file => file.startsWith('.github/') || file.startsWith('docker/')
        || ['.dockerignore', 'config/app.php', 'docs/RELEASES.md'].includes(file))) return 'full';

    const docs = files.every(file => guides.has(file)
        || (file.startsWith('docs/') && file.endsWith('.md'))
        || (file.startsWith('docs/ux/') && file.endsWith('.png'))
        || file === 'docs/charte-graphique-editoriale.html');
    return docs ? 'docs' : 'app';
}

function changedFiles() {
    // Un renommage doit compter l'ancien ET le nouveau chemin. Une erreur Git
    // interrompt le job. Le séparateur nul préserve les retours à la ligne.
    const diff = execFileSync('git', ['diff', '--no-renames', '--name-only', '-z', 'HEAD^1', 'HEAD']);
    return diff.toString().split('\0').filter(Boolean);
}

function gate(event, needs) {
    const plan = needs.style.outputs.scope;
    assert.ok(['full', 'app', 'docs'].includes(plan), 'Périmètre absent ou invalide');
    if (event !== 'pull_request') assert.equal(plan, 'full');

    const skipped = new Set();
    if (plan !== 'full') {
        skipped.add('release-tags');
        skipped.add('release-tags-verification');
    }
    if (plan === 'docs') {
        for (const id of ['pint', 'release-image', 'browser']) skipped.add(id);
    }

    for (const id of ['style', 'tests', 'audit', 'pint', 'release-image', 'browser',
        'release-tags', 'release-tags-verification']) {
        assert.ok(Object.hasOwn(needs, id), `Job absent : ${id}`);
    }
    for (const [id, job] of Object.entries(needs)) {
        const expected = skipped.has(id) ? 'skipped' : 'success';
        assert.equal(job.result, expected, `${id} : ${job.result}, attendu ${expected}`);
    }
    return plan;
}

if (require.main === module) {
    const event = process.env.GITHUB_EVENT_NAME;
    if (process.argv[2] === 'gate') {
        const plan = gate(event, JSON.parse(process.env.RESULTATS));
        console.log(`Tous les résultats correspondent au parcours ${plan}.`);
    } else {
        console.log('scope=' + scope(event, event === 'pull_request' ? changedFiles() : []));
    }
}

module.exports = { scope, gate };
