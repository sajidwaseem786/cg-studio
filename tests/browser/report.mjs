// Builds docs/ux-amendment/responsive-acceptance-matrix.md from storage/app/playwright/measure.jsonl.
// Only checks that were actually executed are listed; a missing combination is reported as "not executed".
import fs from 'node:fs';
import { WORKSPACES, VIEWPORTS } from './workspaces.js';

const rows = fs.readFileSync('storage/app/playwright/measure.jsonl', 'utf8').trim().split('\n').map((l) => JSON.parse(l));
const last = new Map();
for (const r of rows) last.set(`${r.browser}|${r.workspace}|${r.w}x${r.h}`, r); // latest run wins
const browsers = [...new Set(rows.map((r) => r.browser))].sort();
let out = '# Responsive acceptance matrix (generated)\n\nGenerated ' + new Date().toISOString() + ' from `storage/app/playwright/measure.jsonl` by `node tests/browser/report.mjs`.\n';
out += 'Each cell: ✓ every executed check passed · ✗ a check failed (listed below) · — not executed.\n';
const failures = [];
const totals = {};
for (const b of browsers) {
    out += `\n## ${b}\n\n| Workspace | ${VIEWPORTS.map(([w, h]) => `${w}×${h}`).join(' | ')} |\n|---|${VIEWPORTS.map(() => '---').join('|')}|\n`;
    totals[b] = { pass: 0, fail: 0, missing: 0, checks: 0 };
    for (const [name] of WORKSPACES) {
        const cells = VIEWPORTS.map(([w, h]) => {
            const r = last.get(`${b}|${name}|${w}x${h}`);
            if (!r) { totals[b].missing++; return '—'; }
            const bad = Object.entries(r.checks).filter(([, c]) => !c.ok);
            totals[b].checks += Object.keys(r.checks).length;
            if (bad.length) { totals[b].fail++; failures.push(`- ${b} · ${name} · ${w}×${h}: ${bad.map(([k, c]) => `${k} (${c.detail})`).join('; ')}`); return '✗'; }
            totals[b].pass++; return '✓';
        });
        out += `| ${name} | ${cells.join(' | ')} |\n`;
    }
}
out += '\n## Totals\n\n| Browser | Passed | Failed | Not executed | Individual checks run |\n|---|---|---|---|---|\n';
for (const b of browsers) out += `| ${b} | ${totals[b].pass} | ${totals[b].fail} | ${totals[b].missing} | ${totals[b].checks} |\n`;
out += '\n## Failed checks\n\n' + (failures.length ? failures.join('\n') : 'None.') + '\n';
fs.mkdirSync('docs/ux-amendment', { recursive: true });
fs.writeFileSync('docs/ux-amendment/responsive-acceptance-matrix.md', out);
console.log(JSON.stringify(totals));
