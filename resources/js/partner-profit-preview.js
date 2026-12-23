// Decimal strings and integer cents keep this display consistent with saved allocations.
function hundredths(value, digits) {
  const text = String(value);
  if (!new RegExp(`^\\d{1,${digits}}(\\.\\d{1,2})?$`).test(text)) return null;
  const [whole, fraction = ''] = text.split('.');
  return BigInt(whole) * 100n + BigInt(fraction.padEnd(2, '0'));
}

function decimal(cents) {
  return `${cents / 100n}.${String(cents % 100n).padStart(2, '0')}`;
}

export function profitPercentageTotal(values) {
  let total = 0n;
  for (const value of values) {
    const percentage = hundredths(value, 3);
    if (percentage === null || percentage > 10000n) return null;
    total += percentage;
  }
  return decimal(total);
}

export function previewProfitShares(amount, partners) {
  const total = hundredths(amount, 12);
  if (total === null || total <= 0n || !partners.length) return null;
  const percentageTotal = profitPercentageTotal(partners.map((partner) => partner.percentage));
  if (percentageTotal === null || Number(percentageTotal) > 100) return null;
  const recipients = [
    ...partners,
    { id: 'business', percentage: (100 - Number(percentageTotal)).toFixed(2) },
  ];
  const shares = recipients.map((partner) => {
    const numerator = total * hundredths(partner.percentage, 3);
    return { id: String(partner.id), cents: numerator / 10000n, remainder: numerator % 10000n };
  });
  let left = total - shares.reduce((sum, share) => sum + share.cents, 0n);
  const ranked = [...shares].sort((a, b) => {
    if (a.remainder !== b.remainder) return a.remainder > b.remainder ? -1 : 1;
    if (a.id === 'business') return 1;
    if (b.id === 'business') return -1;
    return BigInt(a.id) < BigInt(b.id) ? -1 : BigInt(a.id) > BigInt(b.id) ? 1 : 0;
  });
  for (const share of ranked) {
    if (left <= 0n) break;
    share.cents += 1n;
    left -= 1n;
  }
  return shares
    .filter((share) => share.id !== 'business')
    .map((share) => ({ id: share.id, amount: decimal(share.cents) }));
}

export function formatProfitAmount(value) {
  const [whole, fraction] = value.split('.');
  return `${whole.replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${fraction}`;
}
