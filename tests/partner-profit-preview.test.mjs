import test from 'node:test';
import assert from 'node:assert/strict';
import {
  previewProfitShares,
  profitPercentageTotal,
  formatProfitAmount,
} from '../resources/js/partner-profit-preview.js';

test('preview keeps the exact total when rounding partner shares', () => {
  assert.deepEqual(
    previewProfitShares('100.01', [
      { id: '1', percentage: '60.00' },
      { id: '2', percentage: '40.00' },
    ]),
    [
      { id: '1', amount: '60.01' },
      { id: '2', amount: '40.00' },
    ],
  );
});
test('cent ties follow partner ID rather than display order', () => {
  assert.deepEqual(
    previewProfitShares('0.02', [
      { id: '2', percentage: '33.33' },
      { id: '1', percentage: '33.33' },
      { id: '3', percentage: '33.34' },
    ]),
    [
      { id: '2', amount: '0.00' },
      { id: '1', amount: '0.01' },
      { id: '3', amount: '0.01' },
    ],
  );
});
test('large amounts retain cents without floating point loss', () => {
  assert.deepEqual(
    previewProfitShares('999999999999.99', [
      { id: '1', percentage: '0.01' },
      { id: '2', percentage: '99.99' },
    ]),
    [
      { id: '1', amount: '100000000.00' },
      { id: '2', amount: '999899999999.99' },
    ],
  );
  assert.equal(formatProfitAmount('999899999999.99'), '999,899,999,999.99');
});
test('preview accepts partial percentages and rejects excess totals', () => {
  const shares = [{ id: '1', percentage: '100.00' }];
  for (const amount of ['', '0', '-1', '1e2', '0.001', '1000000000000'])
    assert.equal(previewProfitShares(amount, shares), null);
  assert.deepEqual(previewProfitShares('696', [{ id: '1', percentage: '10.00' }]), [
    { id: '1', amount: '69.60' },
  ]);
  assert.equal(
    previewProfitShares('10', [
      { id: '1', percentage: '90' },
      { id: '2', percentage: '20' },
    ]),
    null,
  );
  assert.equal(profitPercentageTotal(['33.33', '66.67']), '100.00');
  assert.equal(profitPercentageTotal(['']), null);
  assert.equal(profitPercentageTotal(['100.01']), null);
});
