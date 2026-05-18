import { useCallback, useEffect, useRef } from "react";

export function useUnsavedChangesGuard(dirty, setDirty) {
  const skipBeforeUnloadRef = useRef(false);

  useEffect(() => {
    const onBeforeUnload = (e) => {
      if (!dirty || skipBeforeUnloadRef.current) return;
      e.preventDefault();
      e.returnValue = "";
    };
    window.addEventListener("beforeunload", onBeforeUnload);
    return () => window.removeEventListener("beforeunload", onBeforeUnload);
  }, [dirty]);

  const markCleanForNavigation = useCallback(() => {
    skipBeforeUnloadRef.current = true;
    setDirty(false);
  }, [setDirty]);

  const navigateAfterSave = useCallback(
    (url) => {
      markCleanForNavigation();
      window.location.href = url;
    },
    [markCleanForNavigation]
  );

  return { markCleanForNavigation, navigateAfterSave };
}
