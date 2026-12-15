import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';

const dashboard = await readFile(new URL('../src/OperatorAdminDashboard.jsx', import.meta.url), 'utf8');
const phone = await readFile(new URL('../src/utils/phone.js', import.meta.url), 'utf8');

test('Admin operator form requires passwords containing letters and digits and shows guidance', () => {
    assert.match(dashboard, /const OPERATOR_PASSWORD_PATTERN = \/\^\(\?=\.\*\[A-Za-z\]\)\(\?=\.\*\\d\)\.\{8,\}\$\//);
    assert.match(dashboard, /Password awal<input[^>]*minLength="8"[^>]*pattern="\(\?=\.\*\[A-Za-z\]\)\(\?=\.\*\[0-9\]\)\.\{8,\}"[^>]*title=\{OPERATOR_PASSWORD_MESSAGE\}/);
    assert.match(dashboard, /Password minimal 8 karakter dan harus mengandung huruf serta angka\./);
});

test('Admin operator phone form advertises the same 8 to 15 digit range validated by the backend', () => {
    assert.match(phone, /PHONE_MIN_DIGITS = 8/);
    assert.match(phone, /PHONE_MAX_DIGITS = 15/);
    assert.match(dashboard, /pattern=\{PHONE_PATTERN\} maxLength=\{PHONE_MAX_DIGITS\} title=\{PHONE_VALIDATION_MESSAGE\}/);
    assert.match(dashboard, /normalizeOperatorPhone\(e\.target\.value\)/);
});
