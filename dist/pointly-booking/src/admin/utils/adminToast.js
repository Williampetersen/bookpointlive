const STORAGE_KEY = "pointlybooking_admin_toast";
const listeners = new Set();

function normalizeToast(message, options = {}) {
  const text = String(message || "").trim();
  if (!text) return null;

  const duration = Number(options.duration);

  return {
    type: options.type === "error" ? "error" : "success",
    message: text,
    duration: Number.isFinite(duration) && duration > 0 ? duration : 2600,
  };
}

export function queueAdminToast(message, options = {}) {
  const toast = normalizeToast(message, options);
  if (!toast) return;

  try {
    window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify(toast));
  } catch (e) {
    // Ignore storage issues and continue without a persisted toast.
  }
}

export function showAdminToast(message, options = {}) {
  const toast = normalizeToast(message, options);
  if (!toast) return;

  listeners.forEach((listener) => {
    try {
      listener(toast);
    } catch (e) {
      // Ignore listener failures so one screen cannot break toast delivery.
    }
  });
}

export function subscribeAdminToast(listener) {
  if (typeof listener !== "function") return () => {};
  listeners.add(listener);
  return () => {
    listeners.delete(listener);
  };
}

export function popQueuedAdminToast() {
  try {
    const raw = window.sessionStorage.getItem(STORAGE_KEY);
    if (!raw) return null;
    window.sessionStorage.removeItem(STORAGE_KEY);
    const parsed = JSON.parse(raw);
    return normalizeToast(parsed?.message, parsed || {});
  } catch (e) {
    return null;
  }
}
