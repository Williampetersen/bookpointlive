const FOCUSABLE_SELECTOR = [
  "a[href]",
  "area[href]",
  "button:not([disabled])",
  "input:not([disabled]):not([type=\"hidden\"])",
  "select:not([disabled])",
  "textarea:not([disabled])",
  "iframe",
  "object",
  "embed",
  "[contenteditable=\"true\"]",
  "[tabindex]:not([tabindex=\"-1\"])",
].join(",");

function isFocusable(element) {
  if (!(element instanceof HTMLElement)) return false;
  if (element.hidden) return false;

  const style = window.getComputedStyle(element);
  if (style.display === "none" || style.visibility === "hidden") return false;

  return element.getClientRects().length > 0;
}

function getFocusableElements(container, fallback = null) {
  if (!(container instanceof HTMLElement)) {
    return fallback ? [fallback] : [];
  }

  const focusables = Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter(isFocusable);
  if (focusables.length) return focusables;

  if (fallback instanceof HTMLElement) return [fallback];
  return [container];
}

export function trapFocusWithin(event, container, fallback = null) {
  if (event.key !== "Tab") return false;

  const focusables = getFocusableElements(container, fallback);
  if (!focusables.length) return false;

  const first = focusables[0];
  const last = focusables[focusables.length - 1];
  const active = document.activeElement;
  const containsActive = container instanceof HTMLElement && container.contains(active);

  if (event.shiftKey) {
    if (active === first || !containsActive) {
      event.preventDefault();
      last.focus();
      return true;
    }
    return false;
  }

  if (active === last || !containsActive) {
    event.preventDefault();
    first.focus();
    return true;
  }

  return false;
}
