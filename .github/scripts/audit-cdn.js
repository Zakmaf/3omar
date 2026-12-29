const { readdirSync, readFileSync } = require('node:fs');
const { join } = require('node:path');

const registry = 'https://registry.npmjs.org/-/npm/v1/security/advisories/bulk';
const prefix = 'https://cdn.jsdelivr.net/npm/';
const asset = /^((?:@[a-z0-9][a-z0-9._-]*\/)?[a-z0-9][a-z0-9._-]*)@([^/]+)((?:\/[\w.+-]+)*)$/;
const versionNumber = /^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/;

function* bladeViews(directory) {
    for (const entry of readdirSync(directory, { withFileTypes: true })) {
        const path = join(directory, entry.name);
        if (entry.isDirectory()) yield* bladeViews(path);
        else if (entry.isFile() && path.endsWith('.blade.php')) yield [path, readFileSync(path, 'utf8')];
    }
}

function inventory(views) {
    const pairs = new Map();
    for (const [path, source] of views) {
        // Repérer aussi les références que le format accepté ne sait pas lire.
        for (const [url] of source.matchAll(/[^\s"'<>`()]+/g)) {
            if (!/\bjsdelivr\./i.test(url)) continue;
            const match = url.startsWith(prefix) && asset.exec(url.slice(prefix.length));
            if (!match || !versionNumber.test(match[2])
                || match[3].split('/').some(part => part === '.' || part === '..')) {
                throw new Error(`Référence jsDelivr non prise en charge dans ${path}.`);
            }
            const [, name, version] = match;
            pairs.set(`${name}@${version}`, [name, version]);
        }
    }
    if (!pairs.size) throw new Error('Inventaire jsDelivr vide.');
    return pairs;
}

function validNotice(item) {
    return Number.isSafeInteger(item?.id) && item.id > 0
        && ['info', 'low', 'moderate', 'high', 'critical'].includes(item.severity)
        && typeof item.title === 'string' && item.title.trim()
        && typeof item.url === 'string' && URL.canParse(item.url) && item.url.startsWith('https://')
        && typeof item.vulnerable_versions === 'string' && item.vulnerable_versions.trim();
}

function batchesFor(pairs) {
    // Le registre filtre les avis par version mais les regroupe par nom.
    // Une seule version par nom dans chaque lot évite toute ambiguïté.
    const batches = [];
    for (const [name, version] of pairs.values()) {
        let batch = batches.find(group => !Object.hasOwn(group, name));
        if (!batch) {
            batch = Object.create(null);
            batches.push(batch);
        }
        batch[name] = [version];
    }

    return batches;
}

async function lookup(batch, request, signal) {
    const response = await request(registry, {
        method: 'POST', headers: { 'content-type': 'application/json' },
        body: JSON.stringify(batch), redirect: 'error', credentials: 'omit', signal,
    });
    if (response.status !== 200) throw new Error('Registre indisponible.');
    const report = await response.json();
    if (!report || typeof report !== 'object' || Array.isArray(report)) throw new Error('Rapport invalide.');
    const notices = [];
    for (const [name, items] of Object.entries(report)) {
        if (!Object.hasOwn(batch, name) || !Array.isArray(items) || !items.length || !items.every(validNotice)) {
            throw new Error('Avis invalide.');
        }
        for (const item of items) {
            notices.push(`${name}@${batch[name][0]} : avis npm ${item.id} (${item.severity})`);
        }
    }
    return notices;
}

async function run(args, views = bladeViews('resources/views'), request = fetch) {
    if (args.length !== 1 || !['--inventory', '--check'].includes(args[0])) {
        return { code: 2, message: 'Usage : node .github/scripts/audit-cdn.js --inventory ou --check' };
    }
    let pairs;
    try {
        pairs = inventory(views);
    } catch (error) {
        return { code: 2, message: `Inventaire incomplet. ${error.message}` };
    }
    if (args[0] === '--inventory') return { code: 0, message: [...pairs.keys()].sort().join('\n') };
    const notices = [];
    const signal = AbortSignal.timeout(20000);
    try {
        for (const batch of batchesFor(pairs)) notices.push(...await lookup(batch, request, signal));
    } catch {
        notices.push('Consultation npm incomplète. Vérifier le registre et sa réponse.');
        return { code: 2, message: notices.join('\n') };
    }
    return notices.length
        ? { code: 1, message: notices.join('\n') }
        : { code: 0, message: 'Consultation npm terminée, aucun avis pour les versions CDN.' };
}

if (require.main === module) {
    run(process.argv.slice(2)).then(({ code, message }) => {
        console.log(message);
        process.exitCode = code;
    });
}

module.exports = { run };
