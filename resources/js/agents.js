function formatAgentAmount(value) {
  if (!/^\d{1,12}(\.\d{1,2})?$/.test(String(value))) return '—';
  const [whole, fraction = ''] = String(value).split('.');
  return `${whole.replace(/^0+(?=\d)/, '').replace(/\B(?=(\d{3})+(?!\d))/g, ',')}.${fraction.padEnd(2, '0')}`;
}

const profile = document.querySelector('[data-agent-profile-form]');
if (profile) {
  const amount = profile.querySelector('[data-agent-commission-value]');
  const choices = [...profile.querySelectorAll('[data-agent-commission-choice]')];
  const update = () => {
    const basis = profile.querySelector('[data-agent-commission-basis]').value;
    const percent = choices.find((choice) => choice.checked)?.value !== 'FIXED';
    amount.max = percent ? '100' : '999999999999.99';
    profile.querySelector('[data-agent-commission-label]').textContent = percent
      ? 'Commission percentage (%)'
      : 'Fixed commission amount';
    profile.querySelector('[data-agent-commission-hint]').textContent = percent
      ? 'Enter a percentage from 0 to 100.'
      : 'This amount is earned once per bill.';
    profile.querySelector('[data-agent-rate-suffix]').textContent = percent
      ? '%'
      : profile.dataset.currency;
    document.querySelector('[data-agent-preview-type]').textContent = percent
      ? `Percentage · ${basis === 'PROFIT' ? 'Profit' : 'Bill amount'}`
      : 'Fixed amount · Per bill';
    const formatted = amount.checkValidity() ? formatAgentAmount(amount.value) : '—';
    document.querySelector('[data-agent-preview-rate]').textContent =
      formatted === '—'
        ? '—'
        : percent
          ? `${formatted}%`
          : `${profile.dataset.currency} ${formatted}`;
    const name = profile.querySelector('[data-agent-profile="name"]').value.trim();
    document.querySelector('[data-agent-preview-name]').textContent = name || 'Your new agent';
    document.querySelector('[data-agent-preview-avatar]').textContent = (name || 'A')
      .slice(0, 1)
      .toUpperCase();
    document.querySelector('[data-agent-preview-phone]').textContent =
      profile.querySelector('[data-agent-profile="phone"]').value.trim() || 'Phone not added';
    document.querySelector('[data-agent-preview-email]').textContent =
      profile.querySelector('[data-agent-profile="email"]').value.trim() || 'Email not added';
  };
  profile.addEventListener('input', update);
  profile.addEventListener('change', update);
  update();
}

const payment = document.querySelector('[data-agent-payment-form]');
if (payment) {
  const agent = payment.querySelector('[data-agent-payment-agent]');
  const amount = payment.querySelector('[data-agent-payment-amount]');
  const update = () => {
    payment.querySelector('[data-agent-payment-review-name]').textContent =
      agent.selectedOptions[0]?.dataset.agentName || 'Choose an agent';
    const formatted = formatAgentAmount(amount.value || '0');
    payment.querySelector('[data-agent-payment-review-amount]').textContent =
      formatted === '—' ? '—' : `${payment.dataset.currency} ${formatted}`;
  };
  agent.addEventListener('change', update);
  amount.addEventListener('input', update);
  payment.addEventListener('submit', () => {
    const button = payment.querySelector('[type="submit"]');
    button.disabled = true;
    button.textContent = 'Saving payment…';
  });
  update();
}
