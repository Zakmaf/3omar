const test = require('node:test');
const assert = require('node:assert/strict');
const { run } = require('./audit-cdn');

const view = '<script src="https://cdn.jsdelivr.net/npm/exemple@1.2.3/dist/app.js"></script>';
const views = [['pages/test.blade.php', view]];
const widget = 'https://cdn.jsdelivr.net/npm/widget@1.2.3/app.js';
const notice = {
    id: 42, title: 'Avis de test', url: 'https://example.org/42',
    severity: 'low', vulnerable_versions: '<1.2.4',
};

test('un avis sur la version CDN remonte même à faible gravité', async () => {
    const bulk = async (url, options) => {
        const packages = JSON.parse(options.body);
        return Response.json(packages.exemple?.includes('1.2.3') ? { exemple: [notice] } : {});
    };
    const result = await run(['--check'], views, bulk);
    assert.equal(result.code, 1, result.message);
    assert.match(result.message, /exemple@1\.2\.3/);
    assert.match(result.message, /42.*low/);
});

function checkRange(range) {
    const bulk = async () => Response.json({ exemple: [{ ...notice, vulnerable_versions: range }] });
    return run(['--check'], views, bulk);
}

for (const range of ['2.0.0', '???', '>=2.0.0', '<1.2.3', 'pas-une-plage', '1.2.3.4',
    '> = 9.0.0', '< = 1.0.0', '~ > 1.2.0',
    '>= 1.0.0 <\t= 2.0.0', '< 1.0.0 || > = 1.2.0', '1.2.3 || ~\t>1.2.0',
    '1.2.3x', '1.2.**', '2.0.0X', '>=1.0.0 <2.0.0X', '1.0.0 - 2.*2',
    '<1.0.0 || >=1.2.0 < 2.0.x*',
    '1..3', '= 1.2.4', '>1.2.3', '<=1.2.2', '<9007199254740992.0.0', null]) {
    test(`une plage incohérente pour 1.2.3 rend la consultation incomplète (${range})`, async () => {
        const result = await checkRange(range);
        assert.equal(result.code, 2, result.message);
        assert.match(result.message, /incomplète/);
        assert.doesNotMatch(result.message, /avis npm 42|aucun avis/);
    });
}

test('les plages simples compatibles et les plages composées filtrées par npm restent lisibles', async () => {
    for (const range of ['1.2.3', '<=1.2.3', '<1.10.0', '>1.2.2', '>= 1.2.3',
        '<= 1.2.3', '~> 1.2.0', '>= 1.0.0 <=\t2.0.0', '< 1.0.0 || >= 1.2.0',
        '*', '1.2', '1.2.x', '1.X', '1.2.*', '>=1.0.0 < 2.x', '^1.2.0', '~1.2.0', '1.0.0 - 1.2.3',
        '>=1.0.0 <1.2.4 || >=2.0.0 <2.1.0', '<1.0.0 || >=1.2.3-beta.1 <1.2.4']) {
        const result = await checkRange(range);
        assert.equal(result.code, 1, range);
        assert.match(result.message, /exemple@1\.2\.3 : avis npm 42/);
    }
});

test('l’inventaire hors ligne suit les mises à jour et ajouts sans doublon', async () => {
    const inventory = source => run(['--inventory'], source, assert.fail);
    assert.deepEqual(await inventory(views), { code: 0, message: 'exemple@1.2.3' });
    const changed = await inventory([
        ['index.blade.php', view.replace('1.2.3', '2.0.0').repeat(2)],
        ['a/b/c.blade.php', "<link href='https://cdn.jsdelivr.net/npm/@test/icone.js@1.0.0/a.css'>"],
    ]);
    assert.equal(changed.code, 0);
    assert.deepEqual(changed.message.split('\n').sort(), ['@test/icone.js@1.0.0', 'exemple@2.0.0']);
});

for (const attribute of ['src', 'href', 'SrC', 'HREF']) {
    test(`l’inventaire reconnaît une URL sans guillemets accolée à ${attribute}=`, async () => {
        const tag = attribute.toLowerCase() === 'src' ? 'script' : 'link';
        const source = `<${tag} ${attribute}=${widget}>`;
        const result = await run(['--inventory'], [['page.blade.php', source]], assert.fail);
        assert.deepEqual(result, { code: 0, message: 'widget@1.2.3' });
    });
}

test('les attributs src et href sans guillemets donnent une seule consultation par version', async () => {
    const source = `<script src=${widget}></script><link href=${widget} rel=preload>`;
    const requests = [];
    const result = await run(['--check'], [['page.blade.php', source]], async (url, options) => {
        requests.push(JSON.parse(options.body));
        return Response.json({});
    });
    assert.deepEqual([result.code, requests], [0, [{ widget: ['1.2.3'] }]], result.message);
});

test('un nom partiel ou une URL nue invalide bloque toute consultation', async t => {
    const bulk = t.mock.fn(async () => Response.json({}));
    for (const attribute of [
        `data-src=${widget}`, `xhref=${widget}`, `src==${widget}`,
        `src=${widget.replace('1.2.3', '1.2.3(bad)')}`, `href=${widget.replace('1.2.3', '01.2.3')}`,
        `href=${widget.replace('https:', 'http:')}`,
    ]) {
        const result = await run(['--check'], [...views, ['erreur.blade.php', `<link ${attribute}>`]], bulk);
        assert.deepEqual([result.code, bulk.mock.callCount()], [2, 0], attribute);
        assert.match(result.message, /erreur\.blade\.php/);
    }
});

test('une seule requête par lot, sans chemin, doublon, identifiant ni redirection', async t => {
    const requests = [];
    const timeout = t.mock.method(AbortSignal, 'timeout');
    const other = view.replace('exemple', '@test/autre') + '<link href="https://example.org/style.css">';
    const sources = [...views, ...views, ['autre.blade.php', other]];
    const result = await run(['--check'], sources, async (url, options) => {
        requests.push({ url, ...options });
        return Response.json({});
    });
    assert.deepEqual(timeout.mock.calls[0].arguments, [20000]);
    assert.deepEqual(requests, [{
        url: 'https://registry.npmjs.org/-/npm/v1/security/advisories/bulk',
        method: 'POST', headers: { 'content-type': 'application/json' },
        redirect: 'error', credentials: 'omit', signal: timeout.mock.calls[0].result,
        body: JSON.stringify({ exemple: ['1.2.3'], '@test/autre': ['1.2.3'] }),
    }]);
    assert.ok(requests[0].signal instanceof AbortSignal);
    assert.equal(result.code, 0);
    assert.match(result.message, /aucun avis/);
});

test('deux versions distinctes sont interrogées et seule la version concernée est signalée', async () => {
    const versions = [];
    const result = await run(['--check'], [...views, ['autre.blade.php', view.replace('1.2.3', '1.2.4')]],
        async (url, options) => {
            const [version] = JSON.parse(options.body).exemple;
            versions.push(version);
            return Response.json(version === '1.2.3' ? { exemple: [notice] } : {});
        });
    assert.deepEqual(versions.sort(), ['1.2.3', '1.2.4']);
    assert.equal(result.code, 1);
    assert.match(result.message, /exemple@1\.2\.3/);
    assert.doesNotMatch(result.message, /1\.2\.4/);
});

test('un échec ultérieur donne le code 2 et conserve les avis du premier lot', async () => {
    const sources = [...views, ['autre.blade.php', view.replace('1.2.3', '1.2.4')]];
    const result = await run(['--check'], sources, async (url, options) => {
        if (options.body.includes('1.2.3')) return Response.json({ exemple: [notice] });
        return new Response('', { status: 503 });
    });
    assert.equal(result.code, 2);
    assert.match(result.message, /exemple@1\.2\.3/);
    assert.match(result.message, /incomplète/);
});

for (const version of ['1.2.3\n4', '1.2.3 - 2.0.0', '1.2.3(bad)', '1.9007199254740992.3']) {
    test(`une version ambiguë ou hors limites arrête l’inventaire avant tout appel (${JSON.stringify(version)})`, async t => {
        const bulk = t.mock.fn(async () => Response.json({}));
        const source = view + `<script src="https://cdn.jsdelivr.net/npm/pkg@${version}/a.js"></script>`;
        const result = await run(['--check'], [['erreur.blade.php', source]], bulk);
        assert.equal(result.code, 2, result.message);
        assert.match(result.message, /erreur\.blade\.php/);
        assert.equal(bulk.mock.callCount(), 0);
    });
}

for (const value of [
    ' https://cdn.jsdelivr.net/npm/pkg@1.2.3(bad)/a.js',
    '"https://cdn.jsdelivr.\nnet/npm/pkg@1.2.3/a.js"',
    "'https://cdn.jsdelivr.\rnet/npm/pkg@1.2.3/a.js'",
    '"https://cdn.jsdelivr.\tnet/npm/pkg@1.2.3/a.js"',
]) {
    test(`une référence tronquée ou scindée bloque tout appel (src=${JSON.stringify(value)})`, async t => {
        const bulk = t.mock.fn(async () => Response.json({}));
        const source = view + `<script src=${value}></script>`;
        const result = await run(['--check'], [['erreur.blade.php', source]], bulk);
        assert.deepEqual([result.code, bulk.mock.callCount()], [2, 0]);
        assert.match(result.message, /erreur\.blade\.php/);
    });
}

test('une mention de jsDelivr en fin de phrase ne crée aucune référence', async () => {
    const source = '{{-- Bibliothèque via jsDelivr. --}}' + view;
    const result = await run(['--inventory'], [['page.blade.php', source]], assert.fail);
    assert.deepEqual(result, { code: 0, message: 'exemple@1.2.3' });
});

test('inventaire vide ou référence non prise en charge, même après une URL valide', async t => {
    const bulk = t.mock.fn();
    assert.equal((await run(['--check'], [], bulk)).code, 2);
    for (const ref of [
        'npm/exemple', 'npm/exemple@latest/a', 'npm/exemple@^1.2.3/a', 'npm/exemple@1.2/a',
        'npm/exemple@01.2.3/a', 'npm/exemple@1.2.3x/a', 'npm/exemple@{{ $version }}/a',
        'npm/exemple@1.2.3/../../autre', 'npm//a', 'gh/a/b', 'combine/npm/a@1.2.3/a',
        'https://fastly.jsdelivr.net/npm/a@1.2.3', '//cdn.jsdelivr.net/npm/a@1.2.3',
    ]) {
        const url = ref.includes('jsdelivr') ? ref : 'https://cdn.jsdelivr.net/' + ref;
        const result = await run(['--check'], [...views, ['erreur.blade.php', '<script src="' + url + '">']], bulk);
        assert.equal(result.code, 2, ref);
        assert.match(result.message, /erreur\.blade\.php/);
    }
    assert.equal(bulk.mock.callCount(), 0);
});

test('une consultation incomplète ne donne jamais un bilan rassurant', async () => {
    for (const bulk of [
        async () => { throw new Error('indisponible'); },
        async () => { throw new DOMException('délai', 'TimeoutError'); },
        async () => new Response('{}', { status: 503 }),
        async () => new Response('{}', { status: 206 }),
        async () => new Response('<html>'),
        ...[null, [], 'ok', { error: 'échec' }, { autre: [notice] }, { exemple: [] },
            { exemple: null }, { exemple: [notice, {}] }, { exemple: [{ ...notice, severity: 'x' }] },
            { exemple: [{ ...notice, vulnerable_versions: '' }] }].map(body => async () => Response.json(body)),
    ]) {
        const result = await run(['--check'], views, bulk);
        assert.equal(result.code, 2);
        assert.doesNotMatch(result.message, /aucun avis/);
    }
});
