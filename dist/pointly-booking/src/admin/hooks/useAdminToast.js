import { useCallback } from "react";
import { showAdminToast } from "../utils/adminToast";

export function useAdminToast() {
  const showToast = useCallback((message, options = {}) => {
    showAdminToast(message, options);
  }, []);

  const showSuccessToast = useCallback((message, options = {}) => {
    showAdminToast(message, { ...options, type: "success" });
  }, []);

  const showErrorToast = useCallback((message, options = {}) => {
    showAdminToast(message, { ...options, type: "error" });
  }, []);

  return { showToast, showSuccessToast, showErrorToast };
}
