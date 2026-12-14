import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { loginEmailError } from '../src/utils/loginEmail.js';

const welcome = readFileSync(new URL('../src/Welcome.jsx', import.meta.url), 'utf8');
const login = readFileSync(new URL('../src/Login.jsx', import.meta.url), 'utf8');

test('malformed login email gets a specific inline error and valid email proceeds', () => {
  assert.equal(loginEmailError('admin-at-example.com'), 'Format email salah. Gunakan format nama@email.com.');
  assert.equal(loginEmailError('admin@example.com'), '');
  assert.equal(loginEmailError(''), '');
  for (const source of [welcome, login]) {
    assert.match(source, /const emailError = loginEmailError\(formData\.email\)/);
    assert.match(source, /setErrors\(\{ email: \[emailError\] \}\)/);
    assert.match(source, /onBlur=\{handleEmailBlur\}/);
    assert.match(source, /errors\.email && <span[^\n]*\{errors\.email\[0\]\}/);
  }
});
