// Dry-run planning only: no DB connections, migrations, or automatic approval.
import { readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

function plan(cross, sourceSha) {
    if (cross.import_gate?.allow_runtime_import !== false) throw Error("Expected closed national import gate.");
    const known = new Set(["historical_only_current_unverified","blocked_semantic_review","existing_seed_parent_match","seed_prepared_official_code_collision","changed_seed_prepared"]);
    const clean = new Set(["hierarchy_visually_corroborated_not_current_legal_verification","named_row_and_group_correspondence"]);
    const rows = new Map();
    for (const r of cross.historical_rows) {
        if (rows.has(r.historical_key) || !known.has(r.status) || !r.statistical_2024_evidence) throw Error("Invalid historical review row: " + r.historical_key);
        rows.set(r.historical_key,r);
    }
    if (rows.size !== cross.summary.historical_rows) throw Error("Historical row count mismatch.");
    const classify = r => {
        if (r.status === "seed_prepared_official_code_collision") return "existing_seed_official_code_hold";
        if (r.status === "existing_seed_parent_match" || r.status === "changed_seed_prepared") {
            if (!r.target?.seed_code) throw Error("Missing existing seed reference: " + r.historical_key);
            return "existing_seed_reference";
        }
        if (r.status === "blocked_semantic_review" || !clean.has(r.statistical_2024_evidence.status) || r.statistical_2024_evidence.review_note && r.statistical_2024_evidence.status === "hierarchy_visually_corroborated_not_current_legal_verification") return "semantic_or_identity_review";
        return "current_legal_evidence_required";
    };
    const result = [];
    for (const r of rows.values()) {
        const child = r.historical_key.startsWith("subdistrict:");
        const parentKey = child ? "district:" + r.district_code : null;
        const parent = parentKey ? rows.get(parentKey) : null;
        if (child && (!parent || parent.governorate !== r.governorate)) throw Error("Missing or incompatible historical parent: " + r.historical_key);
        const status = classify(r);
        const parentStatus = parent ? classify(parent) : null;
        result.push({
            historical_key:r.historical_key, governorate:r.governorate, historical_parent_key:parentKey,
            name_ar:r.statistical_2024_evidence.name_ar ?? r.name_ar,
            name_en:r.statistical_2024_evidence.name_en ?? r.name_en,
            historical_unit_code:r.unit_code, disposition:status,
            existing_seed_code:r.target?.seed_code ?? null,
            parent_disposition:parentStatus,
            parent_seed_code:parentStatus === "existing_seed_reference" && parent.target?.kind === "district" ? parent.target.seed_code : null,
            requires_explicit_parent_review:child && status !== "existing_seed_reference" && (parentStatus !== "existing_seed_reference" || parent.target?.kind !== "district"),
            evidence:{path:r.statistical_2024_evidence.source_path,pdf_page_indexes:r.statistical_2024_evidence.pdf_page_indexes,status:r.statistical_2024_evidence.status},
            review_note:r.note ?? r.statistical_2024_evidence.review_note ?? null,
            approved_for_new_import:false
        });
    }
    const groups = [...new Set(result.map(r=>r.governorate))].sort().map(governorate=>{
        const records=result.filter(r=>r.governorate===governorate);
        return {governorate,counts:records.reduce((a,r)=>(a[r.disposition]=(a[r.disposition]??0)+1,a),{}),parent_review_required:records.filter(r=>r.requires_explicit_parent_review).length,records};
    });
    return {status:"dry_run_review_queue_not_importable",source_blob_sha:sourceSha,allow_runtime_import:false,approved_new_rows:0,summary:{historical_rows:result.length,governorates:groups.length,dispositions:result.reduce((a,r)=>(a[r.disposition]=(a[r.disposition]??0)+1,a),{}),parent_review_required:result.filter(r=>r.requires_explicit_parent_review).length},governorates:groups,pending_change_records:cross.changes.filter(r=>!r.seed_code).map(r=>({id:r.id,governorate:r.governorate,name_ar:r.name_ar,status:r.status,source_url:r.source_url})),requirements:["Obtain current legal evidence and independent semantic approval per new row.","Resolve parent identities before any child insert; historical parent does not authorize a current parent.","Preserve existing stable identifiers and do not import promoted historical child rows again.","Resolve official-code collisions separately; never assign historical codes as current.","Run reviewed owner-only migrations in disposable PostgreSQL before release."]};
}

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
try {
    const bytes = readFileSync(resolve(root, 'docs/data/iraq-geography-reconciliation-2026-11-24.json'));
    const sha = createHash('sha1').update('blob ' + bytes.length + '\0').update(bytes).digest('hex');
    const cross = JSON.parse(bytes.toString('utf8'));
    console.log(JSON.stringify(plan(cross, sha), null, 2));
} catch (error) {
    console.error('Geography dry-run failed:', error.message);
    process.exitCode = 1;
}
