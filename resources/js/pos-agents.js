export function createAgentPicker(select) {
  if (!select) return { get: () => [], set: () => {} };
  const root = select.closest('[data-pos-agents]');
  const checkboxes = [...root.querySelectorAll('[data-agent-checkbox]')];
  const search = root.querySelector('[data-agent-search]');
  const summary = root.querySelector('[data-agent-summary]');
  const chips = root.querySelector('[data-agent-chips]');
  const warning = root.querySelector('[data-agent-warning]');
  const get = () => [...select.selectedOptions].map((option) => option.value);
  const render = () => {
    const selected = [...select.selectedOptions];
    summary.textContent = selected.length
      ? `${selected.length} agent${selected.length === 1 ? '' : 's'} selected`
      : 'Choose agents';
    chips.replaceChildren();
    chips.hidden = selected.length === 0;
    warning.hidden = !selected.some((option) => option.dataset.unavailable === '1');
    for (const option of selected) {
      const button = document.createElement('button');
      button.type = 'button';
      button.className = 'pos-agent-chip';
      if (option.dataset.unavailable === '1') button.classList.add('unavailable');
      button.setAttribute('aria-label', `Remove ${option.textContent}`);
      const label = document.createElement('span');
      label.textContent = option.textContent;
      const close = document.createElement('span');
      close.textContent = '×';
      close.setAttribute('aria-hidden', 'true');
      button.append(label, close);
      button.addEventListener('click', () => {
        option.selected = false;
        select.dispatchEvent(new Event('change', { bubbles: true }));
      });
      chips.append(button);
    }
    for (const checkbox of checkboxes) {
      checkbox.checked = get().includes(checkbox.value);
      checkbox.disabled = selected.length >= 50 && !checkbox.checked;
    }
  };
  for (const checkbox of checkboxes)
    checkbox.addEventListener('change', () => {
      [...select.options].find((option) => option.value === checkbox.value).selected =
        checkbox.checked;
      select.dispatchEvent(new Event('change', { bubbles: true }));
    });
  search.addEventListener('input', () => {
    const term = search.value.trim().toLocaleLowerCase();
    let count = 0;
    for (const checkbox of checkboxes) {
      const label = checkbox.closest('label');
      label.hidden = !label.dataset.search.includes(term);
      if (!label.hidden) count++;
    }
    root.querySelector('[data-agent-no-matches]').hidden = count !== 0;
  });
  root.querySelector('details').addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') return;
    event.stopPropagation();
    root.querySelector('details').open = false;
    root.querySelector('summary').focus();
  });
  select.addEventListener('change', render);
  const set = (ids) => {
    const values = new Set(
      (Array.isArray(ids) ? ids : [])
        .slice(0, 50)
        .map(String)
        .filter((id) => /^[1-9]\d*$/.test(id)),
    );
    for (const id of values) {
      if (![...select.options].some((option) => option.value === id)) {
        const option = new Option(`Unavailable agent #${id}`, id);
        option.dataset.unavailable = '1';
        select.add(option);
      }
    }
    for (const option of select.options) option.selected = values.has(option.value);
    render();
  };
  render();
  return { get, set };
}
