import '../css/pos-scale.css';
import { sellingPriceOptions } from './pos-price-options.js';
import { createSerialScale } from './scale-reader.js';

export function setupScale({ money, snapshot, add, available }) {
  const dialog = document.getElementById('scale-dialog');
  if (!dialog) return;
  const $ = (id) => document.getElementById(`scale-${id}`);
  const config = JSON.parse($('config').textContent);
  const openButton = document.getElementById('open-scale');
  let product = null,
    groups = [],
    reading = null,
    version = 0,
    quote = null;
  let timer,
    searchTimer,
    searchVersion = 0,
    readingAt = 0,
    posting = false,
    disconnecting = Promise.resolve();
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const showError = (text = '') => {
    $('error').textContent = text;
    $('error').hidden = !text;
  };
  const serial = createSerialScale({
    settings: config,
    onRaw: (line) => {
      if ($('raw')) $('raw').textContent = line || '(message too long)';
    },
    onReading: (next) => {
      const same =
        reading &&
        next &&
        Number(reading.value) === Number(next.value) &&
        reading.unit === next.unit &&
        reading.stable === next.stable;
      readingAt = Date.now();
      if (!same) $('stable-confirm').checked = false;
      reading = next;
      if (next) $('connection').textContent = 'Connected - receiving live weight';
      if (!same) changed();
      displayWeight();
    },
    onStatus: (text, connected) => {
      $('connection').textContent = text;
      $('connect').disabled = connected;
      $('disconnect').disabled = !connected;
    },
  });
  async function request(body) {
    const response = await fetch(dialog.dataset.quoteUrl, {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        Accept: 'application/json',
        'X-CSRF-TOKEN': csrf,
      },
      body: JSON.stringify(body),
    });
    const data = await response.json();
    if (!response.ok)
      throw new Error(
        Object.values(data.errors || {}).flat()[0] ||
          data.message ||
          'Unable to price this weight.',
      );
    return data;
  }
  function clearQuote() {
    quote = null;
    $('add').disabled = true;
    ['unit-price', 'gross', 'discount-amount', 'total', 'footer-total'].forEach(
      (id) => ($(id).textContent = '—'),
    );
  }
  function weight() {
    if (!reading || Date.now() - readingAt > 3000) return null;
    return { ...reading, stable: reading.stable ?? $('stable-confirm').checked };
  }
  function displayWeight() {
    const w = weight();
    if (!w) {
      $('weight').textContent = 'Waiting for weight';
      $('weight-status').textContent = 'A fresh net weight from the connected scale is required.';
      return;
    }
    const kg = Number(w.value) / (w.unit === 'g' ? 1000 : 1);
    const unit = $('display-unit').value;
    $('weight').textContent =
      `${(kg * (unit === 'g' ? 1000 : 1)).toLocaleString(undefined, { maximumFractionDigits: 3 })} ${unit}`;
    $('weight-status').textContent = w.stable
      ? 'Stable net weight · received automatically'
      : 'Waiting for a stable weight';
  }
  function body() {
    const group = $('price').value === '' ? null : groups[Number($('price').value)];
    if (!product || !group || (group.expired && !$('expired').checked)) return null;
    const w = weight();
    if (!w || !w.stable || !(Number(w.value) > 0)) return null;
    return {
      items: snapshot().items,
      product_id: product.id,
      source: 'SERIAL',
      weight: String(w.value).replace(/^\+/, ''),
      weight_unit: w.unit,
      stock_price: group.stock_price,
      stock_layer_id: group.stock_layer_id ?? null,
      expires_at: group.expires_at ?? null,
      expired_confirmed: group.expired === true,
      use_default_discount: $('default-discount').checked,
      discount_type: $('discount-type')?.value || 'AMOUNT',
      discount_value: $('discount')?.value || '0',
    };
  }
  function changed() {
    version++;
    clearTimeout(timer);
    clearQuote();
    showError();
    displayWeight();
    if (dialog.open) timer = setTimeout(preview, 180);
  }
  async function preview() {
    const data = body();
    if (!data) return;
    const current = version;
    try {
      const result = await request(data);
      if (current !== version || !dialog.open) return;
      quote = result;
      $('unit-price').textContent = `${money(result.line.price)} / ${product.scale.mass_unit}`;
      $('gross').textContent = money(result.line.line_subtotal);
      $('discount-amount').textContent = money(result.line.line_discount);
      $('total').textContent = money(result.line.total);
      $('footer-total').textContent = money(result.line.total);
      $('add').disabled = posting || !available();
    } catch (e) {
      if (current === version) showError(e.message);
    }
  }
  function selectProduct(p) {
    product = p;
    groups = sellingPriceOptions(p);
    $('selected').textContent = `${p.name} · price per ${p.scale.mass_unit}`;
    $('price').replaceChildren(new Option('Choose selling price / stock batch', ''));
    groups.forEach((group, i) =>
      $('price').add(
        new Option(
          `${money(group.stock_price)} / ${p.scale.mass_unit} · ${group.quantity} available${group.expiry_label ? ` · ${group.expiry_label}` : ''}${group.expired ? ' · EXPIRED' : ''}`,
          String(i),
        ),
      ),
    );
    $('price').disabled = !groups.length;
    if (groups.length === 1) $('price').value = '0';
    $('expired').checked = false;
    $('expired-wrap').hidden = !groups[Number($('price').value)]?.expired;
    changed();
    if (!groups.length) showError('This product has no sellable stock.');
  }
  async function search() {
    const current = ++searchVersion;
    $('products').textContent = 'Finding weighed products…';
    try {
      const url = new URL(dialog.dataset.productsUrl);
      url.searchParams.set('q', $('search').value);
      const response = await fetch(url, { headers: { Accept: 'application/json' } });
      if (!response.ok)
        throw new Error('Unable to load weighed products. Check your permissions and register.');
      const data = await response.json();
      if (current !== searchVersion || !dialog.open) return;
      $('products').replaceChildren();
      for (const p of data) {
        const button = document.createElement('button');
        button.type = 'button';
        button.textContent = `${p.name} · per ${p.scale.mass_unit}`;
        button.addEventListener('click', () => selectProduct(p));
        $('products').append(button);
      }
      if (!data.length)
        $('products').textContent =
          'No weighing products found. Ask a manager to enable products in Scale settings.';
    } catch (e) {
      if (current === searchVersion) $('products').textContent = e.message;
    }
  }
  function open() {
    if (!available() || document.querySelector('dialog[open]')) return;
    product = null;
    groups = [];
    reading = null;
    readingAt = 0;
    $('selected').textContent = 'No product selected';
    $('price').replaceChildren(new Option('Select a product first', ''));
    $('price').disabled = true;
    $('default-discount').checked = true;
    if ($('discount-tools')) $('discount-tools').hidden = true;
    if ($('discount')) $('discount').value = '0';
    $('stable-confirm-wrap').hidden = config.scale_serial_format !== 'PLAIN';
    $('expired-wrap').hidden = true;
    $('search').value = '';
    dialog.showModal();
    changed();
    search();
    $('search').focus();
    disconnecting
      .then(() => {
        if (dialog.open) return serial.resume();
      })
      .catch((e) => showError(e.message));
  }
  openButton.addEventListener('click', open);
  document.addEventListener('keydown', (event) => {
    if (event.key === config.scale_shortcut && !event.repeat) {
      event.preventDefault();
      open();
    }
  });
  ['close', 'cancel'].forEach((id) => $(id).addEventListener('click', () => dialog.close()));
  dialog.addEventListener('close', () => {
    version++;
    searchVersion++;
    clearTimeout(timer);
    clearTimeout(searchTimer);
    disconnecting = serial.disconnect();
    openButton.focus();
  });
  $('search').addEventListener('input', () => {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(search, 180);
  });
  $('connect').addEventListener('click', async () => {
    showError();
    $('connect').disabled = true;
    try {
      await serial.connect();
    } catch (e) {
      showError(e.message);
      $('connect').disabled = false;
    }
  });
  $('disconnect').addEventListener('click', () => serial.disconnect({ forget: true }));
  ['stable-confirm', 'expired', 'discount', 'discount-type', 'display-unit'].forEach((id) =>
    $(id)?.addEventListener('input', changed),
  );
  $('price').addEventListener('change', () => {
    $('expired').checked = false;
    $('expired-wrap').hidden = !groups[Number($('price').value)]?.expired;
    changed();
  });
  $('default-discount').disabled = !!$('no-discount');
  $('default-discount').addEventListener('change', () => {
    if ($('discount-tools')) $('discount-tools').hidden = $('default-discount').checked;
    changed();
  });
  $('add').addEventListener('click', async () => {
    if (posting || !quote || !available()) return;
    const data = body();
    if (!data) {
      changed();
      return;
    }
    posting = true;
    $('add').disabled = true;
    const current = version;
    try {
      const result = await request(data);
      if (current !== version || !dialog.open || !available() || !body()) return;
      if (add(product, groups[Number($('price').value)], result)) dialog.close();
    } catch (e) {
      if (current === version) showError(e.message);
    } finally {
      posting = false;
      if (dialog.open) changed();
    }
  });
  const staleTimer = setInterval(() => {
    if (dialog.open && reading && Date.now() - readingAt > 3000) {
      reading = null;
      $('stable-confirm').checked = false;
      changed();
    }
  }, 250);
  window.addEventListener(
    'pagehide',
    () => {
      clearInterval(staleTimer);
      serial.disconnect();
    },
    { once: true },
  );
}
