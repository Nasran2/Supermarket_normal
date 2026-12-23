import './product-name.js';
import '../css/product-arabic-name.css';

import { canTranslateEnglish, createArabicNameState } from './product-arabic-state.js';

export function initArabicProductNames(root = document) {
  root.querySelectorAll('[data-product-arabic]').forEach((editor) => {
    if (editor.dataset.initialized) return;
    editor.dataset.initialized = '1';
    const automatic = editor.dataset.autoTranslation !== '0';
    const block = editor.closest('[data-product-name-block]');
    const english = block.querySelector('[data-product-name-input]');
    const mode = block.querySelector('[data-product-name-mode]');
    const toggle = editor.querySelector('[data-arabic-toggle]');
    const arabic = editor.querySelector('[data-arabic-input]');
    const fields = editor.querySelector('[data-arabic-fields]');
    const off = editor.querySelector('[data-arabic-off]');
    const status = editor.querySelector('[data-arabic-status]');
    const button = editor.querySelector('[data-arabic-suggest]');
    const source = () => (block.querySelector('[name="name"]')?.value ?? english.value).trim();
    let state = createArabicNameState(source(), arabic.value, toggle.checked);
    let timer, controller;
    const stop = () => {
      clearTimeout(timer);
      controller?.abort();
      controller = null;
    };
    const render = () => {
      fields.hidden = !state.enabled;
      off.hidden = state.enabled;
      arabic.value = state.arabic;
      button.hidden = !automatic;
      button.disabled =
        !automatic ||
        !state.enabled ||
        (mode && mode.value !== 'english') ||
        !canTranslateEnglish(state.source);
    };
    const suggest = async (force = false) => {
      stop();
      if (!automatic || (mode && mode.value !== 'english')) return;
      const request = state.request(force);
      if (!request) return;
      controller = new AbortController();
      status.textContent = 'Getting an Arabic suggestion… You can still save the English name.';
      try {
        const response = await fetch(editor.dataset.translationUrl, {
          method: 'POST',
          signal: controller.signal,
          headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
          },
          body: JSON.stringify({ name: request.source }),
        });
        const result = await response.json().catch(() => ({}));
        if (
          !response.ok ||
          typeof result.name_ar !== 'string' ||
          !result.name_ar.trim() ||
          Array.from(result.name_ar).length > 255 ||
          !/[\p{Script=Arabic}]/u.test(result.name_ar)
        ) {
          throw new Error(
            'No Arabic suggestion is available right now. Enter the Arabic name manually or try again.',
          );
        }
        if (!state.accept(request, result.name_ar)) return;
        render();
        status.textContent =
          'Automatic suggestion. Check the Arabic name and correct it if needed.';
      } catch (error) {
        if (error.name === 'AbortError' || !state.current(request)) return;
        status.textContent =
          'No Arabic suggestion is available right now. Enter the Arabic name manually or try again.';
      }
    };
    const changed = () => {
      stop();
      state.invalidate();
      state.setSource(source());
      render();
      if (!state.enabled) return;
      if (state.manual) {
        status.textContent = automatic
          ? 'Your Arabic name is kept. Review it after changing the English name, or request a new suggestion.'
          : 'Your Arabic name is kept. Review it after changing the English name.';
      } else if (!automatic) {
        status.textContent =
          'Enter the Arabic name manually. English bills will keep the main name.';
      } else if ((!mode || mode.value === 'english') && canTranslateEnglish(state.source)) {
        status.textContent = 'An Arabic suggestion will appear after you finish typing.';
        timer = setTimeout(() => suggest(), 1000);
      } else {
        status.textContent =
          'Enter an English name above for a suggestion, or type the Arabic name manually.';
      }
    };
    english.addEventListener('input', changed);
    english.addEventListener('product-name:prefill', changed);
    mode?.addEventListener('change', changed);
    toggle.addEventListener('change', () => {
      stop();
      state.toggle(toggle.checked);
      changed();
    });
    arabic.addEventListener('input', () => {
      stop();
      state.edit(arabic.value);
      status.textContent = 'Your corrected Arabic name will be used on Arabic bills.';
    });
    button.addEventListener('click', () => suggest(true));
    english.form.addEventListener('reset', () =>
      queueMicrotask(() => {
        stop();
        state = createArabicNameState(source(), arabic.defaultValue, toggle.defaultChecked);
        render();
        status.textContent = automatic
          ? 'Type an English name above for an automatic suggestion.'
          : 'Enter the Arabic name manually. English bills will keep the main name.';
      }),
    );
    english.form.addEventListener('submit', () => {
      stop();
      state.invalidate();
    });
    render();
    if (!state.manual && state.source) changed();
  });
}

if (typeof document !== 'undefined') initArabicProductNames();
