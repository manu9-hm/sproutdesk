import assert from 'node:assert/strict';
import { test } from 'node:test';
import { age, isDate, money, month, time, toPaise } from '../src/lib/format.mjs';
import { isSameOrigin } from '../src/lib/origin.mjs';

test('toPaise reads rupees exactly, without float errors', () => {
  assert.equal(toPaise('1,250.50'), 125050);
  assert.equal(toPaise('19.99'), 1999); // 19.99 * 100 is 1998.9999999999998
  assert.equal(toPaise('9500'), 950000);
  assert.equal(toPaise('0.5'), 50);
  for (const bad of ['', 'abc', '-5', '1.234', '1e5']) assert.equal(toPaise(bad), null, bad);
});

test('money uses Indian digit grouping', () => {
  assert.equal(money(12345600), '₹1,23,456');
  assert.equal(money(125050), '₹1,250.50');
});

test('time and month format API strings as they are, whatever the machine time zone', () => {
  assert.equal(time('2026-03-10 00:05:00'), '12:05 am');
  assert.equal(time('2026-03-10 12:30:00'), '12:30 pm');
  assert.equal(time(null), '');
  assert.equal(month('2026-03'), 'March 2026');
});

test('isDate refuses dates that do not exist', () => {
  assert.equal(isDate('2024-02-29'), true);
  for (const bad of ['2026-02-31', '2026-2-1', 'today', undefined]) assert.equal(isDate(bad), false, String(bad));
});

test('age drops the empty part', () => {
  assert.deepEqual([age(5), age(24), age(31), age(0)], ['5 mo', '2 yr', '2 yr 7 mo', '0 mo']);
});

test('isSameOrigin blocks other sites and missing headers', () => {
  const check = (headers) => isSameOrigin(new Headers(headers));
  assert.equal(check({ origin: 'http://localhost:3000', host: 'localhost:3000' }), true);
  assert.equal(check({ origin: 'https://evil.test', host: 'localhost:3000' }), false);
  assert.equal(check({ origin: 'https://app.test', host: 'web:3000', 'x-forwarded-host': 'app.test' }), true);
  assert.equal(check({ host: 'localhost:3000' }), false);
  assert.equal(check({ origin: 'null', host: 'localhost:3000' }), false);
});
