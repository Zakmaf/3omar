const test = require('node:test');
const assert = require('node:assert/strict');
const { verdict } = require('./audit-npm');

function response(severity, status) {
    const counts = { info: 0, low: 0, moderate: 0, high: 0, critical: 0, total: 0 };
    if (severity) counts[severity] = counts.total = 1;
    const stdout = JSON.stringify({
        metadata: { vulnerabilities: counts, dependencies: { dev: 1 } },
        vulnerabilities: severity ? { exemple: { severity } } : {},
    });
    return verdict({ status, stdout });
}

test('aucun avis et avis sous le seuil sont distingués', () => {
    const clean = response(null, 0);
    assert.equal(clean.code, 0);
    assert.match(clean.message, /aucun avis/);
    const moderate = response('moderate', 0);
    assert.equal(moderate.code, 0);
    assert.match(moderate.message, /exemple \(moderate\)/);
});

test('les avis high et critical bloquent le job', () => {
    for (const level of ['high', 'critical']) assert.equal(response(level, 1).code, 1);
});

test('registre indisponible, rapport incomplet ou code incohérent', () => {
    for (const stdout of ['', '<html>', '{}', '{"error":{"code":"E503"}}']) {
        assert.equal(verdict({ status: 1, stdout }).code, 2);
    }
    assert.equal(response(null, 1).code, 2);
    assert.equal(response('high', 0).code, 2);
});
