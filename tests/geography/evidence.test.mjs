import test from 'node:test';
import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { validate as checkHistory } from '../../scripts/database/validate-geography-review.mjs';
import { validate as checkCensus } from '../../scripts/database/validate-census-district-review.mjs';

const root = new URL('../../', import.meta.url);
const read = path => readFileSync(new URL(path, root));
const pathOf = name => 'docs/data/iraq-geography-' + name + '.json';
const files = ['2024-census-district-review', 'import-review-2026-11-24', 'regional-orders-review-2026-11-25'].map(pathOf);
const [census, queue, regional] = files.map(path => JSON.parse(read(path)));
const history = JSON.parse(read(pathOf('reconciliation-2026-11-24')));
const cross = JSON.parse(read(pathOf('2026-census-crosscheck')));
const digest = bytes => createHash('sha256').update(bytes).digest('hex');
const inputs = Object.fromEntries([...history.inputs, ...census.inputs].map(({ path }) => {
    const bytes = read(path);
    const sha = createHash('sha1').update('blob ' + bytes.length + '\0').update(bytes).digest('hex');
    return [path, { sha, data: JSON.parse(bytes) }];
}));

test('closed, pinned source reviews and reproducible review queue', () => {
    assert.deepEqual(checkHistory(history, inputs), []);
    assert.deepEqual(checkCensus(census, inputs), []);
    assert.equal(queue.allow_runtime_import, false);
    assert.equal(queue.approved_new_rows, 0);
    for (const r of queue.governorates.flatMap(g => g.records)) assert.equal(r.approved_for_new_import, false);
    const generated = execFileSync(process.execPath, ['scripts/database/plan-geography-review.mjs'], { cwd: root });
    assert.deepEqual(generated, read(files[1]));
    assert.equal(regional.allow_runtime_import, false);
    assert.deepEqual(regional.input, census.inputs.find(i => i.path === pathOf('reconciliation-2026-11-24')));
    assert.equal(new Set(regional.orders.map(o => o.id)).size, 8);
    assert.equal(regional.orders.length, 8);
    assert.deepEqual(regional.orders.filter(o => o.seed_code).map(o => [o.id, o.kind, o.governorate, o.seed_code]),
        [['krg-khurmal', 'district', 'LI-IQ-HALABJA', 'LI-IQ-HALABJA-KHURMAL']]);
});

test('a missing pin, unrelated source, missing digest or invented reference fails closed', () => {
    for (const [data, validate] of [[history, checkHistory], [census, checkCensus]]) {
        const copy = structuredClone(data);
        copy.inputs.splice(1, 1);
        assert.ok(validate(copy, inputs).length);
        copy.inputs.push({ path: 'docs/data/unknown.json' });
        assert.ok(validate(copy, inputs).length);
        copy.inputs[copy.inputs.length - 1] = { ...data.inputs[1], blob_sha: '' };
        assert.ok(validate(copy, inputs).length);
    }
    const swapped = structuredClone(history);
    swapped.historical_rows[0].statistical_2024_evidence.source_path = history.inputs[0].path;
    assert.ok(checkHistory(swapped, inputs).length);
    const unknown = structuredClone(history);
    unknown.historical_rows.find(r => r.target).target.seed_code = 'LI-IQ-BAGHDAD-UNKNOWN';
    assert.ok(checkHistory(unknown, inputs).length);
});

// Printed pages, with running headers, subtotal and national total lines excluded.
const pageSizes = [24,33,33,33,33,33,33,33,32,33,33,33,33,21];
const positions = pageSizes.flatMap((size, page) => Array.from({length: size}, (_, i) =>
    String(page + 68) + ':' + String(i + 1).padStart(2, '0')));
function verify(data) {
    assert.equal(data.allow_runtime_import, false);
    assert.equal(data.approved_new_rows, 0);
    assert.equal(data.table, 26);
    assert.equal(data.reference_year, 2024);
    assert.equal(new URL(data.source).origin, 'https://hci.mop.gov.iq');
    assert.deepEqual(data.inputs, files.map(path => ({ path, sha256: digest(read(path)) })));
    const byId = new Map(census.governorates.flatMap(g => g.rows.map(r => [r.source_row_id, [g.governorate, r]])));
    const byKey = new Map(queue.governorates.flatMap(g => g.records.map(r => [r.historical_key, r])));
    const used = new Set(), differences = {};
    let offset = 0, population = 0, variants = 0;
    for (const group of data.districts) {
        assert.equal(group.first, positions[offset]);
        assert.ok(Number.isInteger(group.rows) && group.rows >= 1);
        assert.ok(Number.isSafeInteger(group.total) && group.total > 0);
        assert.equal(typeof group.label_agrees, 'boolean');
        assert.ok(byId.has(group.id), group.id);
        const [province, prior] = byId.get(group.id);
        byId.delete(group.id);
        const delta = group.total - prior.published_population;
        if (delta) differences[group.id] = delta;
        if (!group.label_agrees) variants++;
        const offsets = new Set();
        for (const [ordinal, key] of group.child_candidates) {
            assert.ok(!delta && group.label_agrees && prior.comparison_status === 'normalized_name_match');
            assert.ok(prior.historical_district_key && key.startsWith('subdistrict:'));
            assert.ok(Number.isInteger(ordinal) && ordinal >= 1 && ordinal <= group.rows);
            assert.ok(!offsets.has(ordinal) && !used.has(key));
            const child = byKey.get(key);
            assert.equal(child.governorate, province);
            assert.equal(child.historical_parent_key, prior.historical_district_key);
            assert.equal(child.approved_for_new_import, false);
            offsets.add(ordinal);
            used.add(key);
        }
        offset += group.rows;
        population += group.total;
    }
    assert.equal(byId.size, 0);
    assert.deepEqual(differences, { 'CENSUS2024-WASIT-01': 867, 'CENSUS2024-MAYSAN-06': -867 });
    assert.equal(offset, 440);
    assert.equal(population, 46118793);
    assert.equal(used.size, 130);
    assert.equal(variants, 18);
    assert.deepEqual(data.summary, { observations: offset, districts: data.districts.length, population,
        equal_totals: data.districts.length - Object.keys(differences).length,
        different_labels: variants, child_candidates: used.size });
}

test('table 26 covers 440 observations in 181 groups and retains both discrepancies', () => verify(cross));
test('a balanced total cannot hide a district change, duplicate position, reparenting or an open gate', () => {
    for (const mutate of [
        x => { x.districts[0].total++; x.districts[1].total--; },
        x => { x.districts[2].first = x.districts[1].first; },
        x => { x.allow_runtime_import = true; },
        x => { x.inputs.pop(); },
        x => {
            const [a, b] = x.districts.filter(d => d.child_candidates.length);
            const first = a.child_candidates[0], other = b.child_candidates[0];
            [first[1], other[1]] = [other[1], first[1]];
        },
    ]) {
        const copy = structuredClone(cross);
        mutate(copy);
        assert.throws(() => verify(copy));
    }
});
