const test = require('node:test');
const assert = require('node:assert/strict');
const { verdict } = require('./audit-npm');

function audit(counts, vulnerabilities, status = 0) {
    const stdout = JSON.stringify({
        metadata: {
            vulnerabilities: { info: 0, low: 0, moderate: 0, high: 0, critical: 0, total: 0, ...counts },
            dependencies: { dev: 1 },
        },
        vulnerabilities,
    });
    return verdict({ status, stdout });
}

function response(severity, status) {
    if (!severity) return audit({}, {}, status);
    return audit({ [severity]: 1, total: 1 }, { exemple: { severity } }, status);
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

test('les avis de gravités différentes ou répétées restent visibles et sont comptés par paquet', () => {
    const packages = {
        alpha: { severity: 'info' },
        beta: { severity: 'low' },
        gamma: { severity: 'low' },
    };
    const result = audit({ info: 1, low: 2, total: 3 }, packages);
    assert.equal(result.code, 0);
    for (const name of ['alpha (info)', 'beta (low)', 'gamma (low)']) {
        assert.ok(result.message.includes(name));
    }

    const blocking = audit({ info: 1, low: 2, high: 1, critical: 1, total: 5 }, {
        ...packages, delta: { severity: 'high' }, epsilon: { severity: 'critical' },
    }, 1);
    assert.equal(blocking.code, 1);
    assert.match(blocking.message, /2 paquet/);
});

for (const [reason, detail] of [
    ['absent', undefined],
    ['nul', null],
    ['sous forme de chaîne', 'low'],
    ['sous forme de tableau', [{ severity: 'low' }]],
    ['vide', {}],
    ['avec un nom de paquet vide', { '': { severity: 'low' } }],
    ['avec un nom de paquet blanc', { ' \t ': { severity: 'low' } }],
    ['avec un paquet nul', { exemple: null }],
    ['avec un paquet sans gravité', { exemple: {} }],
    ['avec une gravité inconnue', { exemple: { severity: 'unknown' } }],
    ['avec une gravité non textuelle', { exemple: { severity: ['low'] } }],
]) {
    test(`rapport inexploitable pour un avis low et un détail ${reason}`, () => {
        assert.equal(audit({ low: 1, total: 1 }, detail).code, 2);
    });
}

test('un compteur inconnu invalide un rapport à total nul', () => {
    assert.equal(audit({ unknown: 1, total: 0 }, {}).code, 2);
});

test('un compteur inconnu invalide un rapport à total positif même si le détail concorde', () => {
    assert.equal(audit({ low: 1, urgent: 1, total: 1 }, { exemple: { severity: 'low' } }).code, 2);
});

test('un total nul exige un objet de paquets', () => {
    for (const detail of [undefined, null, []]) {
        assert.equal(audit({}, detail).code, 2);
    }
});

test('un total nul contredit la présence d’un paquet high', () => {
    assert.equal(audit({}, { exemple: { severity: 'high' } }).code, 2);
});

test('un compteur low ne peut pas masquer un paquet high', () => {
    assert.equal(audit({ low: 1, total: 1 }, { exemple: { severity: 'high' } }).code, 2);
});

test('le même total et le même nombre de paquets bloquants ne suffisent pas', () => {
    assert.equal(audit({ high: 2, critical: 1, total: 3 }, {
        alpha: { severity: 'high' },
        beta: { severity: 'critical' },
        gamma: { severity: 'critical' },
    }, 1).code, 2);
});

test('registre indisponible, rapport incomplet ou code incohérent', () => {
    for (const stdout of ['', '<html>', '{}', '{"error":{"code":"E503"}}']) {
        assert.equal(verdict({ status: 1, stdout }).code, 2);
    }
    assert.equal(response(null, 1).code, 2);
    assert.equal(response('high', 0).code, 2);
});
