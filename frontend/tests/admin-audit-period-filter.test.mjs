import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const dashboard = await readFile(new URL('../src/OperatorAdminDashboard.jsx', import.meta.url), 'utf8');
const operationsApi = await readFile(new URL('../src/api/operations.js', import.meta.url), 'utf8');

test('audit tab has visible from and to date controls with an apply action', () => {
    assert.match(dashboard, /name="audit-log-search"/);
    assert.match(dashboard, /auditFilters\.from/);
    assert.match(dashboard, /auditFilters\.to/);
    assert.match(dashboard, /Terapkan filter/);
    assert.match(dashboard, /onSubmit=\{\(event\) => \{ event\.preventDefault\(\); fetchAudit\(\); \}\}/);
});

test('audit API receives the selected period while category and keyword remain local filters', () => {
    assert.match(dashboard, /getAuditLogs\(filters\)/);
    assert.match(operationsApi, /getAuditLogs\(filters = \{\}\)/);
    assert.match(operationsApi, /\/operations\/audit-logs', \{ params: filters \}/);
    assert.match(dashboard, /auditLogs\[auditSubCategory\].*filter/);
    assert.match(dashboard, /auditSearch\.trim\(\)/);
});
