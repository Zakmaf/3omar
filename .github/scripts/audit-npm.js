// Vérifier le verrou du harnais sans installer ni exécuter ses dépendances.
const { spawnSync } = require('node:child_process');

function verdict({ status, stdout }) {
    const unavailable = {
        code: 2,
        message: 'Audit npm impossible. Vérifier le registre, le verrou et la sortie de npm.',
    };
    let report;
    try {
        report = JSON.parse(stdout);
    } catch {
        return unavailable;
    }
    const counts = report?.metadata?.vulnerabilities;
    const levels = ['info', 'low', 'moderate', 'high', 'critical'];
    if (report?.error || !counts || !(report.metadata.dependencies?.dev > 0)
        || Object.keys(counts).some(key => key !== 'total' && !levels.includes(key))
        || !levels.every(key => Number.isInteger(counts[key]) && counts[key] >= 0)
        || levels.reduce((sum, key) => sum + counts[key], 0) !== counts.total) {
        return unavailable;
    }

    const details = report.vulnerabilities;
    if (!details || typeof details !== 'object' || Array.isArray(details)) return unavailable;

    const entries = Object.entries(details);
    const actual = Object.fromEntries(levels.map(level => [level, 0]));
    for (const [name, item] of entries) {
        if (!name.trim() || !levels.includes(item?.severity)) return unavailable;
        actual[item.severity]++;
    }
    if (levels.some(level => actual[level] !== counts[level])) return unavailable;

    const blocking = counts.high + counts.critical;
    if (status !== (blocking ? 1 : 0)) return unavailable;
    if (!counts.total) return { code: 0, message: 'Audit npm terminé, aucun avis détecté.' };

    const packages = entries.map(([name, item]) => `${name} (${item.severity})`).join(', ');
    return {
        code: blocking ? 1 : 0,
        message: `Avis npm détectés, ${blocking} paquet(s) au seuil high ou critical. ${packages}`,
    };
}

if (require.main === module) {
    const result = spawnSync('npm', [
        'audit', '--package-lock-only', '--include=dev', '--ignore-scripts',
        '--audit-level=high', '--json', '--fetch-retries=1', '--fetch-timeout=20000',
    ], { encoding: 'utf8', stdio: ['ignore', 'pipe', 'inherit'] });
    const { code, message } = verdict(result);
    console.log(message);
    process.exitCode = code;
}

module.exports = { verdict };
