const { readdirSync, readFileSync } = require('node:fs');
const { join } = require('node:path');

const registry = 'https://registry.npmjs.org/-/npm/v1/security/advisories/bulk';
const prefix = 'https://cdn.jsdelivr.net/npm/';
const asset = /^((?:@[a-z0-9][a-z0-9._-]*\/)?[a-z0-9][a-z0-9._-]*)@([^/]+)((?:\/[\w.+-]+)*)$/;
const versionNumber = /^(0|[1-9]\d*)\.(0|[1-9]\d*)\.(0|[1-9]\d*)$/;

function validVersion(version) {
    return versionNumber.test(version) && version.split('.').every(part => Number.isSafeInteger(Number(part)));
}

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
        // Garder les espaces internes des URL entre guillemets et les parenthèses des valeurs nues.
        const literals = /(["'`])\s*((?:https?:)?\/\/[^"'`<>]*)|([^\s"'`<>]+)/gi;
        for (const token of source.matchAll(literals)) {
            const [, quote, quoted, bare] = token;
            const url = quoted ?? bare.replace(/^(?:src|href)=/i, '');
            // Repérer aussi un hôte scindé, puis vérifier la valeur d’origine.
            if (!/\bjsdelivr\.[a-z0-9]/i.test(url.replace(/[\r\n\t]/g, ''))) continue;
            const truncated = quote && source[token.index + token[0].length] !== quote;
            const match = url.startsWith(prefix) && asset.exec(url.slice(prefix.length));
            if (truncated || !match || !validVersion(match[2])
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

function plausibleRange(range, version) {
    // Refuser les opérateurs scindés avant de supprimer les espaces.
    if (typeof range !== 'string' || /[<>=~^]\s+[<>=~^]/.test(range)) return false;
    const simple = /^(<=?|>=?|=)?\s*v?(\d+\.\d+\.\d+)$/.exec(range.trim());
    if (!simple) {
        // Un joker occupe une composante entière, même après la première borne.
        const comparator = /^(?:[<>]=?|=|~>?|\^)?v?(?:\d+|[xX*])(?:\.(?:\d+|[xX*])){0,2}(?:[-+][\w.+-]+)?$/;
        return range.split('||').every(part => {
            const compact = part.trim().replace(/([<>=~^])\s+/g, '$1');
            return compact.split(/\s+-\s+|\s+/).every(token => comparator.test(token));
        });
    }
    const [, operator, bound] = simple;
    if (!validVersion(bound)) return false;
    const [major, minor, patch] = version.split('.').map(Number);
    const [x, y, z] = bound.split('.').map(Number);
    const order = major - x || minor - y || patch - z;
    switch (operator) {
        case '<': return order < 0;
        case '<=': return order <= 0;
        case '>': return order > 0;
        case '>=': return order >= 0;
        default: return order === 0;
    }
}

function validNotice(item, version) {
    return Number.isSafeInteger(item?.id) && item.id > 0
        && ['info', 'low', 'moderate', 'high', 'critical'].includes(item.severity)
        && typeof item.title === 'string' && item.title.trim()
        && typeof item.url === 'string' && URL.canParse(item.url) && item.url.startsWith('https://')
        && plausibleRange(item.vulnerable_versions, version);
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
        if (!Object.hasOwn(batch, name) || !Array.isArray(items) || !items.length) {
            throw new Error('Avis invalide.');
        }
        const [version] = batch[name];
        for (const item of items) {
            if (!validNotice(item, version)) throw new Error('Avis invalide.');
            notices.push(`${name}@${version} : avis npm ${item.id} (${item.severity})`);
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
