import '../css/bill-language.css';

let choosing = false;
const printVersions = new WeakMap();

export function billLanguageEnabled() {
  return !!document.querySelector('[data-bill-language-dialog]');
}

export function withBillLanguage(value, language, parameters = {}) {
  const url = new URL(value, location.href);
  url.searchParams.set('language', language);
  for (const [key, value] of Object.entries(parameters)) {
    if (value === null) url.searchParams.delete(key);
    else url.searchParams.set(key, String(value));
  }
  return url.href;
}

export function chooseBillLanguage() {
  const dialog = document.querySelector('[data-bill-language-dialog]');
  if (!dialog) return Promise.resolve('en');
  if (choosing) return Promise.resolve(null);
  choosing = true;
  return new Promise((resolve) => {
    let choice = null;
    const click = (event) => {
      const button = event.target.closest('[data-bill-language]');
      if (button) {
        choice = button.dataset.billLanguage;
        dialog.close();
      } else if (event.target.closest('[data-bill-language-cancel]')) dialog.close();
    };
    const closed = () => {
      dialog.removeEventListener('click', click);
      choosing = false;
      resolve(choice);
    };
    dialog.addEventListener('click', click);
    dialog.addEventListener('close', closed, { once: true });
    dialog.showModal();
    dialog.querySelector('[data-bill-language="en"]').focus();
  });
}

// Never print an old load, a login/error page, or a closed preview.
export function printSelectedBillFrame(frame, url, language, canPrint = () => true) {
  const version = (printVersions.get(frame) || 0) + 1;
  printVersions.set(frame, version);
  return new Promise((resolve) => {
    frame.onload = async () => {
      if (printVersions.get(frame) !== version) return resolve(false);
      const page = frame.contentDocument;
      if (
        !page?.querySelector('.receipt, [data-tax-invoice]') ||
        page.documentElement.lang !== language
      ) {
        return resolve(false);
      }
      await page.fonts?.ready;
      if (printVersions.get(frame) !== version || !canPrint()) return resolve(false);
      frame.contentWindow.focus();
      frame.contentWindow.print();
      resolve(true);
    };
    frame.src = withBillLanguage(url, language, { embed: 1, print: null });
  });
}

document.addEventListener('click', async (event) => {
  const link = event.target.closest('a[data-bill-print-url]');
  if (link && billLanguageEnabled()) {
    event.preventDefault();
    const language = await chooseBillLanguage();
    if (language)
      window.open(withBillLanguage(link.href, language, { print: 1 }), '_blank', 'noopener');
  }
  const button = event.target.closest('[data-bill-print-current]');
  if (button && billLanguageEnabled()) {
    event.preventDefault();
    const language = await chooseBillLanguage();
    if (!language) return;
    if (language !== document.documentElement.lang) {
      location.assign(withBillLanguage(location.href, language, { print: 1 }));
    } else {
      await document.fonts?.ready;
      window.print();
    }
  }
});

// Older bookmarked ?print=1 links must ask before printing when enabled.
if (document.querySelector('[data-bill-request-language]')) {
  addEventListener('load', async () => {
    const language = await chooseBillLanguage();
    if (language) location.replace(withBillLanguage(location.href, language, { print: 1 }));
  });
}
