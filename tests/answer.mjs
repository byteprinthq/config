// An error of the panel still shows the panel's own words. node tests/answer.mjs (Node 22.18 or newer reads the .ts file as it is).
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';
import { answerOf } from '../src/answer.ts';

const src = new URL('../src/', import.meta.url);
const refused = Object.assign(new Error('Request failed with status code 422'), { isAxiosError: true, response: { status: 422, data: { errors: [{ detail: 'That address is taken.' }] } } });
assert.equal(answerOf(refused)?.status, 422);
assert.equal(answerOf(refused)?.data.errors[0].detail, 'That address is taken.');
assert.equal(answerOf(Object.assign(new Error('Network Error'), { isAxiosError: true })), undefined);
for (const other of [new Error('no'), { response: { data: 'not from the panel' } }, null, undefined, 'text']) assert.equal(answerOf(other), undefined);
// And no file brings the library along again.
for (const file of readdirSync(src, { recursive: true }).filter((name) => /\.tsx?$/.test(name))) {
    assert.doesNotMatch(readFileSync(new URL(file.replaceAll('\\', '/'), src), 'utf8'), /from 'axios'/, file);
}
console.log('answer: all right');
