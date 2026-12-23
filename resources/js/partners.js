// Contextual help stays usable with a mouse, keyboard or touch screen.
const partnerHelp = [...document.querySelectorAll('[data-partner-help]')];
let activeHelp = null;
let pinnedHelp = null;
let helpCloseTimer = null;

function closePartnerHelp() {
  clearTimeout(helpCloseTimer);
  helpCloseTimer = null;
  if (!activeHelp) return;
  activeHelp.querySelector('[role="tooltip"]').hidden = true;
  activeHelp.querySelector('button').setAttribute('aria-expanded', 'false');
  activeHelp = null;
  pinnedHelp = null;
}

function openPartnerHelp(wrapper) {
  clearTimeout(helpCloseTimer);
  helpCloseTimer = null;
  if (activeHelp !== wrapper) closePartnerHelp();
  activeHelp = wrapper;
  const trigger = wrapper.querySelector('button');
  const panel = wrapper.querySelector('[role="tooltip"]');
  panel.hidden = false;
  trigger.setAttribute('aria-expanded', 'true');
  const anchor = trigger.getBoundingClientRect();
  const width = panel.getBoundingClientRect().width;
  const height = panel.getBoundingClientRect().height;
  const left = Math.max(16, Math.min(anchor.left - 12, innerWidth - width - 16));
  const below = anchor.bottom + 10;
  const top = below + height <= innerHeight - 16 ? below : Math.max(16, anchor.top - height - 10);
  panel.style.left = `${left}px`;
  panel.style.top = `${top}px`;
}

partnerHelp.forEach((wrapper) => {
  const trigger = wrapper.querySelector('button');
  wrapper.addEventListener('pointerenter', (event) => {
    if (event.pointerType !== 'touch') openPartnerHelp(wrapper);
  });
  wrapper.addEventListener('pointerleave', () => {
    helpCloseTimer = setTimeout(() => {
      if (
        activeHelp === wrapper &&
        pinnedHelp !== wrapper &&
        !wrapper.contains(document.activeElement)
      ) {
        closePartnerHelp();
      }
    }, 150);
  });
  trigger.addEventListener('focus', () => openPartnerHelp(wrapper));
  trigger.addEventListener('blur', () => {
    if (activeHelp === wrapper) closePartnerHelp();
  });
  trigger.addEventListener('click', () => {
    if (pinnedHelp === wrapper) {
      closePartnerHelp();
    } else {
      openPartnerHelp(wrapper);
      pinnedHelp = wrapper;
    }
  });
});

if (partnerHelp.length) {
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && activeHelp) {
      closePartnerHelp();
      event.stopPropagation();
    }
  });
  document.addEventListener('pointerdown', (event) => {
    if (activeHelp && !activeHelp.contains(event.target)) closePartnerHelp();
  });
  const repositionHelp = () => {
    if (!activeHelp) return;
    const anchor = activeHelp.querySelector('button').getBoundingClientRect();
    if (
      anchor.bottom < 0 ||
      anchor.top > innerHeight ||
      anchor.right < 0 ||
      anchor.left > innerWidth
    ) {
      closePartnerHelp();
    } else {
      openPartnerHelp(activeHelp);
    }
  };
  addEventListener('resize', repositionHelp);
  addEventListener(
    'scroll',
    (event) => {
      if (activeHelp && !activeHelp.contains(event.target)) repositionHelp();
    },
    true,
  );
}

import { profitPercentageTotal } from './partner-profit-preview.js';

const percentagesForm = document.querySelector('[data-profit-percentages]');
if (percentagesForm) {
  const inputs = [...percentagesForm.querySelectorAll('[data-profit-percentage]')];
  const updateTotal = () => {
    const total = profitPercentageTotal(inputs.map((input) => input.value));
    const ready = total !== null && Number(total) <= 100;
    percentagesForm.querySelector('[data-profit-percentage-total]').textContent =
      total === null ? 'Check values' : `${total}%`;
    const status = percentagesForm.querySelector('[data-profit-percentage-status]');
    status.classList.toggle('ready', ready);
    status.classList.toggle('needs-attention', !ready);
    percentagesForm.querySelector('[data-profit-percentage-message]').textContent = ready
      ? `${(100 - Number(total)).toFixed(2)}% stays with the business.`
      : 'Reduce partner percentages to 100% or less.';
    percentagesForm.querySelector('[data-save-profit-percentages]').disabled = !ready;
  };
  inputs.forEach((input) => input.addEventListener('input', updateTotal));
  updateTotal();
}

const profitRange = document.querySelector('[data-profit-range]');
if (profitRange) {
  document.querySelectorAll('[data-profit-date]').forEach((input) => {
    input.addEventListener('input', () => {
      profitRange.value = 'custom';
    });
  });
}

const paymentPartner = document.querySelector('[data-profit-payment-partner]');
if (paymentPartner) {
  const balanceMessage = document.querySelector('[data-profit-payment-balance]');
  const defaultMessage = balanceMessage.textContent;
  const updateBalance = () => {
    balanceMessage.textContent =
      paymentPartner.selectedOptions[0]?.dataset.balanceLabel || defaultMessage;
  };
  paymentPartner.addEventListener('change', updateBalance);
  updateBalance();
}
