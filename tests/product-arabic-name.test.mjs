import test from 'node:test';
import assert from 'node:assert/strict';
import {
  createArabicNameState,
  canTranslateEnglish,
} from '../resources/js/product-arabic-state.js';

test('typing changes clear only generated suggestions and discard old responses', () => {
  const state = createArabicNameState('Milk');
  const first = state.request();
  state.setSource('Milk powder');
  assert.equal(state.accept(first, 'حليب'), false);
  const latest = state.request();
  assert.equal(state.accept(latest, 'حليب مجفف'), true);
  state.setSource('Tea');
  assert.equal(state.arabic, '');
});

test('manual corrections and deliberate clearing cannot be overwritten by a pending suggestion', () => {
  const state = createArabicNameState('Milk');
  const request = state.request();
  state.edit('حليب كامل الدسم');
  assert.equal(state.accept(request, 'حليب'), false);
  state.setSource('Fresh milk');
  assert.equal(state.arabic, 'حليب كامل الدسم');
  assert.equal(state.request(), null);
  state.edit('');
  state.setSource('Milk powder');
  assert.equal(state.request(), null);
});

test('switch off keeps the saved name and prevents in-flight requests replacing it', () => {
  const state = createArabicNameState('Milk', 'حليب');
  const request = state.request(true);
  state.toggle(false);
  assert.equal(state.accept(request, 'حليب كامل'), false);
  assert.equal(state.arabic, 'حليب');
  assert.equal(state.request(true), null);
  state.toggle(true);
  assert.equal(state.arabic, 'حليب');
});

test('explicit refresh can replace an earlier saved translation', () => {
  const state = createArabicNameState('Milk powder', 'حليب');
  assert.equal(state.request(), null);
  const request = state.request(true);
  assert.equal(state.accept(request, 'حليب مجفف'), true);
  assert.equal(state.manual, false);
});

test('non-English typing and excessive byte lengths do not trigger suggestions', () => {
  for (const value of ['A', '123', 'حليب', 'வணக்கம்', 'Milk حليب', 'x'.repeat(501)])
    assert.equal(canTranslateEnglish(value), false);
  assert.equal(canTranslateEnglish('Ceylon Tea 200g'), true);
});
