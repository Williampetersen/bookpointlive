import React, { useEffect, useState } from "react";
import { iconDataUri } from "../icons/iconData";
import { popQueuedAdminToast, subscribeAdminToast } from "../utils/adminToast";

const PAGE_CONTEXT = {
  pointlybooking_dashboard: {
    eyebrow: "Overview",
    title: "Dashboard workspace",
    subtitle: "Track bookings, services, staff activity, and booking performance.",
  },
  pointlybooking_bookings: {
    eyebrow: "Operations",
    title: "Bookings workspace",
    subtitle: "Review appointments, update statuses, and keep the calendar moving.",
  },
  pointlybooking_bookings_edit: {
    eyebrow: "Operations",
    title: "Booking editor",
    subtitle: "Create or update a booking with service, customer, and schedule details.",
  },
  pointlybooking_calendar: {
    eyebrow: "Planning",
    title: "Calendar workspace",
    subtitle: "Scan bookings, capacity, and daily scheduling at a glance.",
  },
  pointlybooking_services: {
    eyebrow: "Catalog",
    title: "Services workspace",
    subtitle: "Manage service cards, pricing, and availability-building blocks.",
  },
  pointlybooking_services_edit: {
    eyebrow: "Catalog",
    title: "Service editor",
    subtitle: "Adjust service details, pricing, duration, and category assignments.",
  },
  pointlybooking_categories: {
    eyebrow: "Catalog",
    title: "Categories workspace",
    subtitle: "Organize services into cleaner booking paths for customers.",
  },
  pointlybooking_categories_edit: {
    eyebrow: "Catalog",
    title: "Category editor",
    subtitle: "Update category labels, display order, and supporting content.",
  },
  pointlybooking_extras: {
    eyebrow: "Catalog",
    title: "Extras workspace",
    subtitle: "Shape upsells and optional add-ons in the booking flow.",
  },
  pointlybooking_extras_edit: {
    eyebrow: "Catalog",
    title: "Extra editor",
    subtitle: "Edit add-on details, pricing, and service availability.",
  },
  pointlybooking_locations: {
    eyebrow: "Scheduling",
    title: "Locations workspace",
    subtitle: "Manage where services run and how location choices appear.",
  },
  pointlybooking_locations_edit: {
    eyebrow: "Scheduling",
    title: "Location editor",
    subtitle: "Update location details, business info, and operational settings.",
  },
  pointlybooking_location_categories_edit: {
    eyebrow: "Scheduling",
    title: "Location categories",
    subtitle: "Control which service groups appear within each location.",
  },
  pointlybooking_agents: {
    eyebrow: "Team",
    title: "Agents workspace",
    subtitle: "Manage staff records, visibility, and service coverage.",
  },
  pointlybooking_agents_edit: {
    eyebrow: "Team",
    title: "Agent editor",
    subtitle: "Update staff details, schedules, and assigned services.",
  },
  pointlybooking_customers: {
    eyebrow: "CRM",
    title: "Customers workspace",
    subtitle: "Review customer records, booking history, and contact details.",
  },
  pointlybooking_customers_edit: {
    eyebrow: "CRM",
    title: "Customer editor",
    subtitle: "Update customer details and keep profile information consistent.",
  },
  pointlybooking_settings: {
    eyebrow: "Configuration",
    title: "Settings workspace",
    subtitle: "Tune booking rules, business defaults, and payment behavior.",
  },
  pointlybooking_settings_payments: {
    eyebrow: "Configuration",
    title: "Payments workspace",
    subtitle: "Configure payment gateways, checkout defaults, and payment behavior.",
  },
  pointlybooking_schedule: {
    eyebrow: "Configuration",
    title: "Schedule workspace",
    subtitle: "Set working hours, breaks, timezone defaults, and booking cadence.",
  },
  pointlybooking_holidays: {
    eyebrow: "Configuration",
    title: "Holidays workspace",
    subtitle: "Manage company-wide closures and agent-specific time off.",
  },
  pointlybooking_form_fields: {
    eyebrow: "Configuration",
    title: "Form fields workspace",
    subtitle: "Control the custom fields shown through the booking experience.",
  },
  pointlybooking_notifications: {
    eyebrow: "Automation",
    title: "Workflow workspace",
    subtitle: "Manage email, reminders, triggers, and workflow actions.",
  },
  pointlybooking_design_form: {
    eyebrow: "Experience",
    title: "Booking form",
    subtitle: "Refine the public booking flow layout, steps, and presentation.",
  },
  pointlybooking_how_to_use: {
    eyebrow: "Guides",
    title: "How-to workspace",
    subtitle: "Follow setup steps, publish the booking wizard, and learn the main workflow.",
  },
  pointlybooking_pro: {
    eyebrow: "Upgrade",
    title: "Pro center",
    subtitle: "Review premium capabilities, setup paths, and upgrade options.",
  },
  pointlybooking_promo_codes: {
    eyebrow: "Revenue",
    title: "Promo codes workspace",
    subtitle: "Create and manage discount rules for bookings and campaigns.",
  },
  pointlybooking_tools: {
    eyebrow: "Maintenance",
    title: "Tools workspace",
    subtitle: "Run diagnostics, imports, exports, and maintenance tasks.",
  },
  pointlybooking_audit: {
    eyebrow: "Logs",
    title: "Audit workspace",
    subtitle: "Inspect booking activity, history, and operational changes.",
  },
};

const SETTINGS_TAB_PAGE_MAP = {
  general: "pointlybooking_settings",
  payments: "pointlybooking_settings_payments",
  schedule: "pointlybooking_schedule",
  holidays: "pointlybooking_holidays",
  form_fields: "pointlybooking_form_fields",
  promo_codes: "pointlybooking_promo_codes",
  notifications: "pointlybooking_notifications",
  audit_log: "pointlybooking_audit",
  tools: "pointlybooking_tools",
};

function humanizePage(page) {
  const normalized = String(page || "")
    .replace(/^pointlybooking_/, "")
    .replace(/_/g, " ")
    .trim();
  if (!normalized) return "BookPoint workspace";
  return normalized.replace(/\b\w/g, (match) => match.toUpperCase());
}

export default function Shell({ theme, onToggleTheme, active, children }) {
  const page = window.pointlybooking_ADMIN?.page || "pointlybooking_dashboard";
  const settingsTab = new URLSearchParams(window.location.search).get("tab") || "general";
  const proTab = new URLSearchParams(window.location.search).get("pro_tab") || "overview";
  const canManageTools = Boolean(window.pointlybooking_ADMIN?.caps?.manageTools);
  const sanitizedSettingsTab = !canManageTools && (settingsTab === "audit_log" || settingsTab === "tools")
    ? "general"
    : settingsTab;
  const resolvedPage = page === "pointlybooking_settings" ? SETTINGS_TAB_PAGE_MAP[sanitizedSettingsTab] || page : page;
  const proActive = Boolean(window.pointlybooking_ADMIN?.proActive);
  const pluginUrl = String(window.pointlybooking_ADMIN?.pluginUrl || window.bpAdmin?.pluginUrl || "").replace(/\/$/, "");
  const publicImagesUrl = (
    window.pointlybooking_ADMIN?.publicImagesUrl ||
    window.bpAdmin?.publicImagesUrl ||
    (pluginUrl ? `${pluginUrl}/public/images` : "")
  ).replace(/\/$/, "");
  const publicIconsUrl = (
    window.pointlybooking_ADMIN?.publicIconsUrl ||
    window.bpAdmin?.iconsUrl ||
    (pluginUrl ? `${pluginUrl}/public/icons` : "")
  ).replace(/\/$/, "");
  const build = window.pointlybooking_ADMIN?.build || Date.now();
  const withBuildQuery = (url) => {
    if (!url) return "";
    const separator = url.includes("?") ? "&" : "?";
    return `${url}${separator}v=${encodeURIComponent(build)}`;
  };
  const customIconUrl = (fileName) => {
    if (!publicIconsUrl || !fileName) return "";
    const encodedPath = String(fileName)
      .split("/")
      .map((segment) => encodeURIComponent(segment))
      .join("/");
    return withBuildQuery(`${publicIconsUrl}/${encodedPath}`);
  };
  const logoBase = publicImagesUrl ? `${publicImagesUrl}/logo.png` : "";
  const logoUrl = withBuildQuery(logoBase);
  const wpLogoBase = publicImagesUrl ? `${publicImagesUrl}/wordpress-logo.png` : "";
  const wpLogoUrl = withBuildQuery(wpLogoBase);
  const ICON = (name, isActive = false) => iconDataUri(name, { active: isActive, theme });
  const dropdownIconUrl = customIconUrl("dropdown-icon.svg");
  const notificationIconUrl = customIconUrl("notification-bell.svg");
  const searchIconUrl = customIconUrl("search-button.svg");
  const accountIconUrl = customIconUrl("account-top.svg");
  const calendarTopIconUrl = ICON("calendar", false);
  const settingsTopIconUrl = ICON("settings", false);

  const [isDesktopSidebar, setIsDesktopSidebar] = useState(() => window.innerWidth >= 640);
  const [collapsed, setCollapsed] = useState(() => {
    try {
      return window.innerWidth >= 640 && window.localStorage.getItem("pointlybooking_sidebar_collapsed") === "1";
    } catch (e) {
      return false;
    }
  });
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [queuedToast, setQueuedToast] = useState(null);
  const [expandedSections, setExpandedSections] = useState({});

  const pickIcon = (name, isActive) => ICON(name, isActive);
  const is = (p) => {
    if (resolvedPage === p) return true;
    if (p === "pointlybooking_locations" && (page === "pointlybooking_locations_edit" || page === "pointlybooking_location_categories_edit")) return true;
    if (p === "pointlybooking_bookings" && page === "pointlybooking_bookings_edit") return true;
    if (p === "pointlybooking_services" && page === "pointlybooking_services_edit") return true;
    if (p === "pointlybooking_categories" && page === "pointlybooking_categories_edit") return true;
    if (p === "pointlybooking_extras" && page === "pointlybooking_extras_edit") return true;
    if (p === "pointlybooking_agents" && page === "pointlybooking_agents_edit") return true;
    if (p === "pointlybooking_customers" && page === "pointlybooking_customers_edit") return true;
    return false;
  };

  useEffect(() => {
    try {
      window.localStorage.setItem("pointlybooking_sidebar_collapsed", collapsed ? "1" : "0");
    } catch (e) {
      // ignore storage failures
    }
  }, [collapsed]);

  useEffect(() => {
    const onKey = (e) => {
      if (e.key === "Escape") setSidebarOpen(false);
    };
    const onResize = () => {
      const isDesktop = window.innerWidth >= 640;
      setIsDesktopSidebar(isDesktop);
      if (isDesktop) {
        setSidebarOpen(false);
      }
    };
    window.addEventListener("keydown", onKey);
    window.addEventListener("resize", onResize);
    return () => {
      window.removeEventListener("keydown", onKey);
      window.removeEventListener("resize", onResize);
    };
  }, []);

  useEffect(() => {
    const toast = popQueuedAdminToast();
    if (toast) {
      setQueuedToast(toast);
    }
    return subscribeAdminToast((nextToast) => {
      setQueuedToast(nextToast);
    });
  }, []);

  useEffect(() => {
    if (!queuedToast) return undefined;
    const timeout = window.setTimeout(() => setQueuedToast(null), queuedToast.duration || 2600);
    return () => window.clearTimeout(timeout);
  }, [queuedToast]);

  const iconMenu = ICON("menu", false);
  const proLabel = proActive ? "Pro" : "Pro+";
  const sidebarCollapsed = collapsed && isDesktopSidebar;
  const matchesNavItem = (item) => {
    if (item.match) {
      if (item.match.page && item.match.page !== page) return false;
      if (item.match.resolvedPage && item.match.resolvedPage !== resolvedPage) return false;
      if (item.match.proTab && item.match.proTab !== proTab) return false;
      if (item.match.proTabNot && item.match.proTabNot === proTab) return false;
      return true;
    }
    return is(item.key);
  };
  const itemIsActive = (item) => matchesNavItem(item) || (Array.isArray(item.children) && item.children.some((child) => matchesNavItem(child)));
  const navGroups = [
    {
      key: "primary",
      hideTitle: true,
      items: [
        { key: "pointlybooking_dashboard", label: "Dashboard", icon: "dashboard", href: "admin.php?page=pointlybooking_dashboard" },
        { key: "pointlybooking_calendar", label: "Calendar", icon: "calendar", href: "admin.php?page=pointlybooking_calendar" },
        { key: "pointlybooking_bookings", label: "Appointments", icon: "bookings", href: "admin.php?page=pointlybooking_bookings" },
        { key: "pointlybooking_customers", label: "Customers", icon: "customers", href: "admin.php?page=pointlybooking_customers" },
      ],
    },
    {
      key: "resources",
      title: "Resources",
      items: [
        {
          key: "pointlybooking_services",
          label: "Services",
          icon: "services",
          href: "admin.php?page=pointlybooking_services",
          children: [
            { key: "pointlybooking_categories", label: "Categories", href: "admin.php?page=pointlybooking_categories" },
          ],
        },
        { key: "pointlybooking_agents", label: "Agents", icon: "agents", href: "admin.php?page=pointlybooking_agents" },
        {
          key: "pointlybooking_locations",
          label: "Locations",
          icon: "locations",
          href: "admin.php?page=pointlybooking_locations",
          children: [
            { key: "pointlybooking_location_categories_edit", label: "Location Categories", href: "admin.php?page=pointlybooking_location_categories_edit" },
          ],
        },
        { key: "pointlybooking_extras", label: "Extra", icon: "service-extras", href: "admin.php?page=pointlybooking_extras" },
      ],
    },
    {
      key: "settings",
      title: "Settings",
      items: [
        {
          key: "pointlybooking_settings",
          label: "Settings",
          icon: "settings",
          href: "admin.php?page=pointlybooking_settings",
          children: [
            { key: "pointlybooking_settings_payments", label: "Payments", href: "admin.php?page=pointlybooking_settings&tab=payments" },
            { key: "pointlybooking_schedule", label: "Schedule", href: "admin.php?page=pointlybooking_settings&tab=schedule" },
            { key: "pointlybooking_holidays", label: "Holidays", href: "admin.php?page=pointlybooking_settings&tab=holidays" },
            { key: "pointlybooking_form_fields", label: "Form Fields", href: "admin.php?page=pointlybooking_settings&tab=form_fields" },
            { key: "pointlybooking_promo_codes", label: "Coupons", href: "admin.php?page=pointlybooking_settings&tab=promo_codes" },
            ...(canManageTools ? [
              { key: "pointlybooking_audit", label: "Audit Log", href: "admin.php?page=pointlybooking_settings&tab=audit_log" },
              { key: "pointlybooking_tools", label: "Tools", href: "admin.php?page=pointlybooking_settings&tab=tools" },
            ] : []),
          ],
        },
        { key: "pointlybooking_how_to_use", label: "How To Use", icon: "howtouse", href: "admin.php?page=pointlybooking_how_to_use" },
        { key: "pointlybooking_design_form", label: "Booking Form", icon: "designer", href: "admin.php?page=pointlybooking_design_form" },
        { key: "pointlybooking_notifications", label: "Automation", icon: "automation-3p-svgrepo-com", href: "admin.php?page=pointlybooking_settings&tab=notifications" },
        { key: "pointlybooking_pro_integrations", label: "Integrations", icon: "integrations-svgrepo-com", href: "admin.php?page=pointlybooking_pro&pro_tab=integrations", match: { page: "pointlybooking_pro", proTab: "integrations" } },
        { key: "pointlybooking_pro_addons", label: proLabel, icon: "pro", href: "admin.php?page=pointlybooking_pro", isUpgrade: !proActive, match: { page: "pointlybooking_pro", proTabNot: "integrations" } },
      ],
    },
  ];

  return (
    <div className="bp-app">
      <div className="bp-shell">
        <aside className={`bp-sidebar ${sidebarCollapsed ? "is-collapsed" : ""} ${sidebarOpen ? "is-open" : ""}`}>
          <div className="bp-brand">
            <div className="bp-logo">
              <img src={logoUrl} alt="BookPoint" />
            </div>
            <div className="bp-brand-spacer" />
            <button
              type="button"
              className="bp-sidebar-close"
              onClick={() => setSidebarOpen(false)}
              aria-label="Close menu"
            >
              <span className="dashicons dashicons-no-alt" aria-hidden="true" />
            </button>
            <button
              type="button"
              className="bp-sidebar-toggle"
              onClick={() => setCollapsed((v) => !v)}
              aria-label="Toggle sidebar"
            >
              <img src={iconMenu} alt="" />
            </button>
          </div>

          <div className="bp-nav-wrap">
            <nav className="bp-nav">
              {navGroups.map((group, groupIndex) => (
                <div
                  key={group.key || group.title || groupIndex}
                  className={`bp-sidegroup bp-sidegroup--${group.key} ${group.hideTitle ? "bp-sidegroup--plain" : ""}`.trim()}
                >
                  {!group.hideTitle ? <div className={`bp-group-title ${groupIndex === 0 ? "is-first" : ""}`}>{group.title}</div> : null}
                  {group.items.map((item) => {
                    const hasChildren = Array.isArray(item.children) && item.children.length > 0;
                    const activeItem = itemIsActive(item);
                    const openBranch = hasChildren && !sidebarCollapsed && ((item.key in expandedSections) ? expandedSections[item.key] : activeItem);
                    const itemClass = `bp-nav-item ${activeItem ? "active" : ""} ${item.isUpgrade ? "bp-nav-upgrade" : ""} ${hasChildren ? "bp-nav-item--branch" : ""}`.trim();

                    if (!hasChildren) {
                      return (
                        <a
                          key={item.key}
                          className={itemClass}
                          href={item.href}
                          aria-current={activeItem ? "page" : undefined}
                        >
                          <span className="bp-sidebar-item" title={sidebarCollapsed ? item.label : ""}>
                            <img className="bp-sidebar-icon" src={pickIcon(item.icon, activeItem)} alt="" aria-hidden="true" />
                            <span className="bp-sidebar-text">{item.label}</span>
                            {item.isUpgrade && !proActive ? <span className="bp-upgrade-dot" aria-hidden="true" /> : null}
                          </span>
                        </a>
                      );
                    }

                    return (
                      <div key={item.key} className="bp-nav-branch">
                        <div className={itemClass}>
                          <a
                            className="bp-sidebar-link"
                            href={item.href}
                            aria-current={activeItem ? "page" : undefined}
                          >
                            <span className="bp-sidebar-item" title={sidebarCollapsed ? item.label : ""}>
                              <img className="bp-sidebar-icon" src={pickIcon(item.icon, activeItem)} alt="" aria-hidden="true" />
                              <span className="bp-sidebar-text">{item.label}</span>
                            </span>
                          </a>
                          <button
                            type="button"
                            className={`bp-nav-caret ${openBranch ? "is-open" : ""}`}
                            aria-label={`Toggle ${item.label}`}
                            aria-expanded={openBranch}
                            onClick={(event) => {
                              event.preventDefault();
                              setExpandedSections((prev) => ({
                                ...prev,
                                [item.key]: !openBranch,
                              }));
                            }}
                          >
                            {dropdownIconUrl ? (
                              <img className="bp-nav-caret-icon" src={dropdownIconUrl} alt="" aria-hidden="true" />
                            ) : (
                              <span className="dashicons dashicons-arrow-right-alt2" aria-hidden="true" />
                            )}
                          </button>
                        </div>
                        {openBranch ? (
                          <div className="bp-subnav">
                            {item.children.map((child) => {
                              const childActive = is(child.key);
                              return (
                                <a
                                  key={child.key}
                                  className={`bp-sub-item ${childActive ? "active" : ""}`.trim()}
                                  href={child.href}
                                  aria-current={childActive ? "page" : undefined}
                                >
                                  <span className="bp-sidebar-text">{child.label}</span>
                                </a>
                              );
                            })}
                          </div>
                        ) : null}
                      </div>
                    );
                  })}
                </div>
              ))}
            </nav>
          </div>

          <div className="bp-sidebar-footer">
            <a className="bp-wp-link" href="index.php" aria-label="Back to WordPress">
              <img src={wpLogoUrl} alt="" aria-hidden="true" />
              <span className="bp-wp-link__label">Back to WordPress</span>
            </a>
          </div>
        </aside>

        <div
          className={`bp-sidebar-overlay ${sidebarOpen ? "is-open" : ""}`}
          onClick={() => setSidebarOpen(false)}
          aria-hidden={!sidebarOpen}
        />

        <main className="bp-main">
          {queuedToast ? (
            <div
              className={`bp-toast ${queuedToast.type === "error" ? "bp-alert bp-alert-error" : "bp-toast-success"} bp-toast-global`}
              role={queuedToast.type === "error" ? "alert" : "status"}
              aria-live={queuedToast.type === "error" ? "assertive" : "polite"}
            >
              {queuedToast.message}
            </div>
          ) : null}

          <header className="bp-topbar">
            <div className="bp-topbar__left">
              <button
                type="button"
                className="bp-topbar__menu"
                onClick={() => {
                  if (isDesktopSidebar) {
                    setCollapsed((v) => !v);
                  } else {
                    setSidebarOpen((v) => !v);
                  }
                }}
                aria-label="Toggle menu"
              >
                <img src={iconMenu} alt="" />
              </button>
            </div>

            <div className="bp-topbar__center">
              <label className="bp-topbar-search" aria-label="Search BookPoint">
                {searchIconUrl ? (
                  <img className="bp-topbar-search-icon" src={searchIconUrl} alt="" aria-hidden="true" />
                ) : (
                  <span className="dashicons dashicons-search" aria-hidden="true" />
                )}
                <input type="search" placeholder="Search..." />
              </label>
            </div>

            <div className="bp-topbar__right">
              <div className="bp-topbar__dock">
                <a className="bp-topbar-tool" href="admin.php?page=pointlybooking_notifications" aria-label="Automation">
                  {notificationIconUrl ? (
                    <img className="bp-topbar-tool-icon bp-topbar-tool-icon--notification" src={notificationIconUrl} alt="" aria-hidden="true" />
                  ) : (
                    <span className="dashicons dashicons-admin-comments" aria-hidden="true" />
                  )}
                </a>
                <a className="bp-topbar-tool" href="admin.php?page=pointlybooking_calendar" aria-label="Calendar">
                  {calendarTopIconUrl ? (
                    <img className="bp-topbar-tool-icon bp-topbar-tool-icon--calendar" src={calendarTopIconUrl} alt="" aria-hidden="true" />
                  ) : (
                    <span className="dashicons dashicons-calendar-alt" aria-hidden="true" />
                  )}
                </a>
                <a className="bp-topbar-tool" href="admin.php?page=pointlybooking_settings" aria-label="Settings">
                  {settingsTopIconUrl ? (
                    <img className="bp-topbar-tool-icon bp-topbar-tool-icon--settings" src={settingsTopIconUrl} alt="" aria-hidden="true" />
                  ) : (
                    <span className="dashicons dashicons-admin-generic" aria-hidden="true" />
                  )}
                </a>
              </div>

              <a className="bp-primary-btn bp-topbar__cta" href="admin.php?page=pointlybooking_bookings_edit&new=1">
                + Booking
              </a>
              <div className={`bp-topbar-avatar ${proActive ? "is-pro" : ""}`} aria-hidden="true">
                {accountIconUrl ? (
                  <img className="bp-topbar-avatar-icon" src={accountIconUrl} alt="" />
                ) : (
                  <span className="dashicons dashicons-admin-users" />
                )}
              </div>
            </div>
          </header>

          <div className="bp-content">{children}</div>
        </main>
      </div>
    </div>
  );
}
