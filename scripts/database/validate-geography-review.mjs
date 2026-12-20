// Read-only structural audit. Does not establish legal completeness or authorize import.
import { readFileSync, readdirSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

export function validate(cross, inputs) {
    const errors = [];
    const check = (condition, message) => { if (!condition) errors.push(message); };
    const counts = rows => Object.fromEntries([...new Set(rows.map(r => r.status))].sort().map(s => [s, rows.filter(r => r.status === s).length]));
    const equal = (a, b) => JSON.stringify(a) === JSON.stringify(b);
    const sorted = o => Object.fromEntries(Object.entries(o).sort(([a], [b]) => a.localeCompare(b)));
    check(cross.import_gate?.allow_runtime_import === false, "review artifact must not authorize runtime import");
    const pins = new Set();
    for (const i of cross.inputs) {
        check(!pins.has(i.path), "duplicate input: " + i.path);
        pins.add(i.path);
        check(Object.hasOwn(inputs, i.path) && /^[a-f0-9]{40}$/.test(i.blob_sha) && inputs[i.path].sha === i.blob_sha, "input blob mismatch: " + i.path);
    }
    check(permitted.every(p => pins.has(p)) && pins.size === permitted.length, 'expected all four inputs');
    const evidence = new Map();
    for (const path of permitted.slice(2)) {
        const data = inputs[path].data;
        check(data.import_gate === false && data.baseline.blob_sha === inputs[permitted[0]].sha &&
            data.baseline.path === permitted[0], 'invalid statistical source ' + path);
        for (const group of data.governorates) {
            const keys = group.historical_rows?.map(r => r.historical_key) ??
                group.districts.flatMap(d => [d.historical_district_key, ...d.children.map(r => r.historical_key)]);
            for (const key of keys.filter(Boolean)) {
                check(!evidence.has(key), 'duplicate evidence ' + key);
                evidence.set(key, { path, governorate: group.governorate_code, pages: group.pdf_page_indexes });
            }
        }
    }
    const basePath = "docs/data/iraq-official-2023-coded-partial.json";
    const registerPath = "docs/data/iraq-geography-change-register-2026-11-24.json";
    const base = inputs[basePath]?.data;
    const reg = inputs[registerPath]?.data;
    if (!base || !reg) return [...errors, "required baseline or register missing"];
    check(reg.baseline.blob_sha === inputs[basePath].sha && reg.baseline.path === basePath, "register baseline mismatch");
    const expected = new Map(), unitCodes = new Set();
    for (const g of base.governorates) for (const d of g.districts) {
        for (const s of [null, ...d.subdistricts]) {
            const key = s ? "subdistrict:" + s.code : "district:" + d.district_code;
            const unit = s?.code ?? d.centre?.code ?? null;
            check(!expected.has(key), "duplicate baseline key: " + key);
            expected.set(key, {governorate:g.governorate_code, parent:d.district_code, unit});
            if (unit !== null) {
                check(!unitCodes.has(unit), "duplicate historical unit code: " + unit);
                unitCodes.add(unit);
            }
        }
    }
    const actual = new Set(), refs = new Map();
    const records = new Map(reg.records.map(r => [r.id,r]));
    check(records.size === reg.records.length, "duplicate register ID");
    for (const r of reg.records) for (const code of r.historical_unit_codes) {
        check(unitCodes.has(code), "unknown historical reference: " + code);
        check(!refs.has(code), "duplicate change reference: " + code);
        refs.set(code,r.id);
    }
    for (const r of cross.historical_rows) {
        const e = expected.get(r.historical_key);
        check(!actual.has(r.historical_key), "duplicate crosswalk key: " + r.historical_key);
        actual.add(r.historical_key);
        check(e && e.governorate === r.governorate && e.parent === r.district_code && e.unit === r.unit_code, "baseline identity mismatch: " + r.historical_key);
        const source = evidence.get(r.historical_key), citation = r.statistical_2024_evidence;
        check(source && source.governorate === r.governorate && source.path === citation?.source_path &&
            citation.pdf_page_indexes.length > 0 && citation.pdf_page_indexes.every(p => source.pages.includes(p)),
            'missing pinned evidence ' + r.historical_key);
        if (r.target) check(seeds.has(r.target.seed_code) && r.target.seed_code.startsWith(r.target.governorate + '-'),
            'unknown seed ' + r.historical_key);
        if (r.target?.change_id || refs.has(r.unit_code)) check(refs.get(r.unit_code) === r.target?.change_id, "change reference mismatch: " + r.historical_key);
    }
    check(actual.size === expected.size && [...expected.keys()].every(k => actual.has(k)), "historical coverage mismatch");
    const changes = new Set(), seedCodes = new Set();
    for (const r of cross.changes) {
        const src = records.get(r.id);
        check(!changes.has(r.id), "duplicate crosswalk change: " + r.id);
        changes.add(r.id);
        check(src && src.governorate === r.governorate && src.announced_code === r.announced_code && equal(src.historical_unit_codes,r.historical_unit_codes), "change source mismatch: " + r.id);
        if (r.seed_code) {
            check(seeds.has(r.seed_code), 'unknown seed ' + r.id);
            check(!seedCodes.has(r.seed_code), "duplicate seed code: " + r.seed_code);
            seedCodes.add(r.seed_code);
        }
        check(!r.status.startsWith("seed_prepared") || !!r.seed_code, "prepared change without seed code: " + r.id);
    }
    check(changes.size === records.size && [...records.keys()].every(k => changes.has(k)), "change coverage mismatch");
    const grouped = new Map();
    for (const r of reg.records) if (r.announced_code) {
        const ids = grouped.get(r.announced_code) ?? [];
        ids.push(r.id); grouped.set(r.announced_code,ids);
    }
    const collisions = [...grouped].filter(([,ids]) => ids.length > 1).map(([code,ids])=>({code,record_ids:ids.sort()})).sort((a,b)=>a.code.localeCompare(b.code));
    const declared = reg.validation.announced_code_collisions.map(r=>({code:r.code,record_ids:[...r.record_ids].sort()})).sort((a,b)=>a.code.localeCompare(b.code));
    check(equal(collisions,declared), "announced-code collision register mismatch");
    for (const c of collisions) for (const id of c.record_ids) check(cross.changes.find(r=>r.id===id)?.status.includes("collision"), "unflagged code collision: "+id);
    check(cross.summary.historical_rows === expected.size && cross.summary.historical_unit_codes === unitCodes.size, "historical summary mismatch");
    check(cross.summary.known_change_references_matched === refs.size, "change reference count mismatch");
    check(equal(sorted(cross.summary.historical_status_counts),counts(cross.historical_rows)), "historical status counts mismatch");
    check(equal(sorted(cross.summary.change_status_counts),counts(cross.changes)), "change status counts mismatch");
    check(reg.validation.record_count === records.size && reg.validation.unique_record_ids === records.size && reg.validation.known_historical_references === refs.size, "register summary mismatch");
    return errors;
}

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const migrations = resolve(root, 'backend/database/migrations');
const seeds = new Set(readdirSync(migrations).filter(name => /^2026_11_2[45]_\d+_seed_.*\.php$/.test(name))
    .flatMap(name => readFileSync(resolve(migrations, name), 'utf8').match(/LI-IQ-[A-Z0-9_-]+/g) ?? []));
const permitted = [
    'docs/data/iraq-official-2023-coded-partial.json',
    'docs/data/iraq-geography-change-register-2026-11-24.json',
    'docs/data/iraq-geography-2024-visual-reconciliation.json',
    'docs/data/iraq-geography-2024-remaining-tables-review.json',
];
if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) try {
    const cross = JSON.parse(readFileSync(resolve(root, 'docs/data/iraq-geography-reconciliation-2026-11-24.json'), 'utf8'));
    const inputs = {};
    for (const path of permitted) {
        const bytes = readFileSync(resolve(root, path));
        const sha = createHash('sha1').update('blob ' + bytes.length + '\0').update(bytes).digest('hex');
        inputs[path] = { sha, data: JSON.parse(bytes.toString('utf8')) };
    }
    const errors = validate(cross, inputs);
    if (errors.length) {
        for (const error of errors) console.error(error);
        process.exitCode = 1;
    } else {
        console.log('PASS: structural review audit; runtime import remains blocked.');
    }
} catch (error) {
    console.error('Geography review audit failed:', error.message);
    process.exitCode = 1;
}
