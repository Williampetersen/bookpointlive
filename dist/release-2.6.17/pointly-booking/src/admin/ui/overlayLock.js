const BODY_CLASS = "bp-admin-overlay-open";
const COUNT_KEY = "bpAdminOverlayCount";

function getCount(body) {
  const value = Number(body?.dataset?.[COUNT_KEY] || "0");
  return Number.isFinite(value) && value > 0 ? value : 0;
}

export function acquireAdminOverlayLock() {
  if (typeof document === "undefined" || !document.body) {
    return;
  }

  const body = document.body;
  const next = getCount(body) + 1;
  body.dataset[COUNT_KEY] = String(next);
  body.classList.add(BODY_CLASS);
}

export function releaseAdminOverlayLock() {
  if (typeof document === "undefined" || !document.body) {
    return;
  }

  const body = document.body;
  const next = Math.max(0, getCount(body) - 1);

  if (next === 0) {
    delete body.dataset[COUNT_KEY];
    body.classList.remove(BODY_CLASS);
    return;
  }

  body.dataset[COUNT_KEY] = String(next);
}
