import React, { useEffect, useId, useRef } from "react";
import { acquireAdminOverlayLock, releaseAdminOverlayLock } from "./overlayLock";
import { trapFocusWithin } from "../../shared/focusTrap";

function toDrawerWidth(width) {
  if (typeof width === "number" && Number.isFinite(width) && width > 0) {
    return `${width}px`;
  }
  if (typeof width === "string" && width.trim() !== "") {
    return width.trim();
  }
  return "520px";
}

export function Drawer({
  open,
  title,
  subtitle = "",
  onClose,
  children,
  footer,
  width = "520px",
  initialFocusRef = null,
  headerActions = null,
}) {
  const titleId = useId();
  const panelRef = useRef(null);
  const closeRef = useRef(null);
  const restoreFocusRef = useRef(null);

  useEffect(() => {
    if (!open) return undefined;

    restoreFocusRef.current = document.activeElement instanceof HTMLElement ? document.activeElement : null;
    acquireAdminOverlayLock();

    const focusTarget = initialFocusRef?.current || closeRef.current || panelRef.current;
    const frame = window.requestAnimationFrame(() => {
      focusTarget?.focus?.();
    });

    const handleKeyDown = (event) => {
      if (event.key === "Escape") {
        event.preventDefault();
        onClose?.();
        return;
      }

      trapFocusWithin(event, panelRef.current, closeRef.current);
    };

    document.addEventListener("keydown", handleKeyDown);

    return () => {
      releaseAdminOverlayLock();
      document.removeEventListener("keydown", handleKeyDown);
      window.cancelAnimationFrame(frame);
      restoreFocusRef.current?.focus?.();
    };
  }, [open, onClose, initialFocusRef]);

  if (!open) return null;

  return (
    <div className="bp-ui-drawer-root">
      <div className="bp-ui-drawer-backdrop" onMouseDown={onClose} aria-hidden="true" />
      <section
        ref={panelRef}
        className="bp-ui-drawer-panel"
        style={{ "--bp-drawer-width": toDrawerWidth(width) }}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        tabIndex={-1}
        onMouseDown={(event) => event.stopPropagation()}
      >
        <div className="bp-ui-drawer-header">
          <div className="bp-ui-drawer-headings">
            <div id={titleId} className="bp-ui-drawer-title">{title}</div>
            {subtitle ? <div className="bp-ui-drawer-subtitle">{subtitle}</div> : null}
          </div>
          <div className="bp-ui-drawer-controls">
            {headerActions}
            <button ref={closeRef} type="button" className="bp-ui-drawer-close" onClick={onClose} aria-label="Close">
              x
            </button>
          </div>
        </div>
        <div className="bp-ui-drawer-body">{children}</div>
        {footer ? <div className="bp-ui-drawer-footer">{footer}</div> : null}
      </section>
    </div>
  );
}
