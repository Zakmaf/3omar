const assert = require('node:assert/strict');
const test = require('node:test');
const { scope, gate } = require('./ci-scope');

test('seule une PR peut réduire les contrôles', () => {
    for (const event of ['push', 'schedule']) assert.equal(scope(event, ['README.md']), 'full');
    assert.equal(scope('pull_request', []), 'full');
    assert.equal(scope('pull_request', ['docs/API.md', 'README.md', 'docs/ux/a.png']), 'docs');
    for (const file of ['app/a.php', 'docs/script.js', 'public/api/docs/openapi.json', 'tests/a.md']) {
        assert.equal(scope('pull_request', ['docs/API.md', file]), 'app');
    }
    for (const file of ['.github/workflows/ci.yml', '.github/scripts/verifier-tags-image.sh',
        'docker/release/Dockerfile', '.dockerignore', 'docs/RELEASES.md', 'config/app.php']) {
        assert.equal(scope('pull_request', ['docs/API.md', file]), 'full');
    }
});

for (const plan of ['docs', 'app', 'full']) {
    test(`gate : aucun échec ni saut imprévu sur le parcours ${plan}`, () => {
        const needs = { style: { result: 'success', outputs: { scope: plan } },
            tests: { result: 'success' }, audit: { result: 'success' } };
        for (const id of ['pint', 'release-image', 'browser']) {
            needs[id] = { result: plan === 'docs' ? 'skipped' : 'success' };
        }
        for (const id of ['release-tags', 'release-tags-verification']) {
            needs[id] = { result: plan === 'full' ? 'success' : 'skipped' };
        }
        assert.equal(gate('pull_request', needs), plan);
        if (plan !== 'full') assert.throws(() => gate('push', needs));
        for (const [id, job] of Object.entries(needs)) {
            for (const result of ['failure', 'cancelled', 'skipped', 'success']) {
                if (result === job.result) continue;
                assert.throws(() => gate('pull_request', { ...needs, [id]: { ...job, result } }));
            }
        }
        delete needs.tests;
        assert.throws(() => gate('pull_request', needs));
    });
}
