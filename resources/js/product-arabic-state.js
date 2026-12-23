export function canTranslateEnglish(name) {
  return (
    name.trim().length >= 2 &&
    /[A-Za-z]/.test(name) &&
    !/[\p{Script=Arabic}\p{Script=Tamil}]/u.test(name) &&
    new TextEncoder().encode(name).length <= 500
  );
}

// Only the most recent source/request can replace an automatic suggestion.
export function createArabicNameState(source = '', arabic = '', enabled = true) {
  let version = 0;
  let manual = !!arabic;
  return {
    source,
    arabic,
    enabled,
    get manual() {
      return manual;
    },
    setSource(next) {
      if (next === this.source) return;
      this.source = next;
      version++;
      if (!manual) this.arabic = '';
    },
    edit(value) {
      this.arabic = value;
      manual = true;
      version++;
    },
    toggle(value) {
      this.enabled = value;
      version++;
    },
    invalidate() {
      version++;
    },
    request(force = false) {
      if (!this.enabled || (manual && !force) || !canTranslateEnglish(this.source)) return null;
      return { version: ++version, source: this.source };
    },
    current(request) {
      return request.version === version && request.source === this.source && this.enabled;
    },
    accept(request, value) {
      if (!this.current(request)) return false;
      this.arabic = value;
      manual = false;
      return true;
    },
  };
}
