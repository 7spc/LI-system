import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
test('super admin shell has no mock privileged actions', () => {
 const src=readFileSync('apps/super-admin-web/src/main.tsx','utf8');
 assert.match(src,/non-functional shell/);
 assert.doesNotMatch(src,/localStorage|mockToken|adminToken/);
});
test('platform decision preserves PostgreSQL and React Native', () => {
 const doc=readFileSync('docs/architecture/CROSS_PLATFORM_TARGET.md','utf8');
 assert.match(doc,/PostgreSQL/);
 assert.match(doc,/React Native/);
});

test('unified shell exposes three public service categories', () => {
 const html = readFileSync('apps/web/index.html', 'utf8');
 const css = readFileSync('apps/web/styles.css', 'utf8');
 assert.match(html, /<html lang="ar" dir="rtl">/); assert.match(html, /id="laboratory"/); assert.match(html, /id="pharmacy"/); assert.match(html, /id="doctor"/);
});
test('public shell does not expose privileged routes or collect credentials', () => {
 const html = readFileSync('apps/web/index.html', 'utf8');
 const css = readFileSync('apps/web/styles.css', 'utf8');
 assert.doesNotMatch(html, /<form\b|<input\b|<script\b|\/platform\/|\/identity|super-admin|https?:\/\//i); assert.equal((html.match(/<button type="button" disabled>/g) || []).length, 2);
});
test('unified shell links to existing sections', () => {
 const html = readFileSync('apps/web/index.html', 'utf8');
 const css = readFileSync('apps/web/styles.css', 'utf8');
 const ids = new Set([...html.matchAll(/\bid="([^"]+)"/g)].map(m => m[1])); for (const m of html.matchAll(/href="#([^"]+)"/g)) assert.ok(ids.has(m[1]), m[1]);
});
test('unified shell includes responsive and keyboard accessibility styles', () => {
 const html = readFileSync('apps/web/index.html', 'utf8');
 const css = readFileSync('apps/web/styles.css', 'utf8');
 assert.match(css, /:focus-visible/); assert.match(css, /prefers-reduced-motion/); assert.match(css, /@media \(max-width: 760px\)/); assert.match(html, /href="#main"/);
});

test('Laravel landing mirrors the canonical public preview with only URL changes', () => {
 const html = readFileSync('apps/web/index.html', 'utf8');
 const source = readFileSync('backend/resources/views/landing.blade.php', 'utf8');
 const deployed = source.replace(/ {10}@if\(\\App\\Domain\\Iam\\ScopedRecoveryPilot::enabled\(\)\)\n[\s\S]*? {10}@else\n([\s\S]*?)\n {10}@endif/, '$1');
 assert.match(source, /href="\/identity"/); assert.doesNotMatch(source, /\/platform\//);
 assert.equal(deployed, html.replace('href="./styles.css"', 'href="/landing/styles.css"').replace('href="./index.html"', 'href="/"'));
 assert.equal(readFileSync('backend/public/landing/styles.css', 'utf8'), readFileSync('apps/web/styles.css', 'utf8'));
});
