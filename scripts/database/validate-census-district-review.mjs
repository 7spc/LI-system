// Read-only census comparison integrity; never grants legal approval or writes to a database.
import { readFileSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { resolve, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

export function validate(review,inputs){
 const errors=[],check=(v,m)=>{if(!v)errors.push(m)};
 const cp="docs/data/iraq-geography-reconciliation-2026-11-24.json",ap="docs/data/iraq-geography-2024-count-reconciliation.json";
 check(review.allow_runtime_import===false,"census review cannot authorize import");
 check(review.inputs.length===2&&new Set(review.inputs.map(i=>i.path)).size===2,"expected two distinct input pins");
 for(const i of review.inputs)check(Object.hasOwn(inputs, i.path) && /^[a-f0-9]{40}$/.test(i.blob_sha) && inputs[i.path].sha === i.blob_sha,"stale input pin "+i.path);
 const c=inputs[cp]?.data,a=inputs[ap]?.data;
 if(!c||!a)return [...errors,"missing comparison inputs"];
 check([cp,ap].every(path => review.inputs.some(i => i.path === path)), 'incorrect census source set');
 const known=new Map(c.historical_rows.filter(r=>r.historical_key.startsWith("district:")).map(r=>[r.historical_key,r]));
 const groups=new Set(),keys=new Set(),sourceIds=new Set(),counts={};let population=0,n=0;
 for(const g of review.governorates){
  check(!groups.has(g.governorate),"duplicate governorate "+g.governorate);groups.add(g.governorate);
  const prior=a.governorates.find(x=>x.governorate===g.governorate);
  check(prior&&prior.reported_2024_districts===g.reported_2024_statistical_districts,"aggregate count mismatch "+g.governorate);
  check(g.rows.length===g.row_count&&g.delta_vs_statistical_district_count===g.row_count-g.reported_2024_statistical_districts,"row counts mismatch "+g.governorate);
  let subtotal=0;const matched=new Set();
  for(const r of g.rows){
   n++;check(!sourceIds.has(r.source_row_id),"duplicate census source row "+r.source_row_id);sourceIds.add(r.source_row_id);
   check(r.approved_for_new_import===false,"implicit approval "+r.source_row_id);
   check(Number.isSafeInteger(r.published_population)&&r.published_population>0,"invalid population "+r.source_row_id);subtotal+=r.published_population;
   counts[r.comparison_status]=(counts[r.comparison_status]??0)+1;
   if(r.historical_district_key){const h=known.get(r.historical_district_key);check(h&&h.governorate===g.governorate,"wrong historical parent "+r.source_row_id);check(!keys.has(r.historical_district_key),"duplicate historical candidate "+r.historical_district_key);keys.add(r.historical_district_key);matched.add(r.historical_district_key);}
  }
  check(subtotal===g.published_population_total,"population checksum mismatch "+g.governorate);population+=subtotal;
  const missing=[...known.values()].filter(r=>r.governorate===g.governorate&&!matched.has(r.historical_key)).map(r=>r.historical_key).sort();
  check(JSON.stringify(missing)===JSON.stringify([...g.unmatched_historical_district_keys].sort()),"unmatched group list mismatch "+g.governorate);
 }
 check(groups.size===18&&n===181&&population===46118793,"national census checksum mismatch");
 check(review.summary.governorates===groups.size&&review.summary.census_district_rows===n&&review.summary.population_checksum===population&&review.summary.all_governorate_population_sums_match===true,"national summary mismatch");
 check(review.summary.distinct_historical_district_candidates===keys.size&&review.summary.unmatched_historical_district_groups===known.size-keys.size,"historical mapping count mismatch");
 check(JSON.stringify(Object.entries(counts).sort())===JSON.stringify(Object.entries(review.summary.comparison_status_counts).sort()),"status summary mismatch");
 return errors;
}

const root = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) try {
 const review = JSON.parse(readFileSync(resolve(root, 'docs/data/iraq-geography-2024-census-district-review.json'), 'utf8'));
 const inputs = {};
 for (const p of ['docs/data/iraq-geography-reconciliation-2026-11-24.json','docs/data/iraq-geography-2024-count-reconciliation.json']) {
  const bytes = readFileSync(resolve(root,p));
  inputs[p] = { sha: createHash('sha1').update('blob '+bytes.length+'\0').update(bytes).digest('hex'), data: JSON.parse(bytes.toString('utf8')) };
 }
 const errors = validate(review,inputs);
 if (errors.length) { for (const e of errors) console.error(e); process.exitCode=1; }
 else console.log('PASS: census comparison structural integrity; legal import still blocked.');
} catch (e) { console.error('Census comparison failed:', e.message); process.exitCode=1; }
