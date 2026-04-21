import React from "react";

const FEATURE_GROUPS = [
  {
    title: "Automation",
    lead: "Automate follow-ups and event-based actions across bookings.",
    items: [
      { key: "advanced_workflows", label: "Advanced workflows" },
      { key: "advanced_webhooks", label: "Advanced webhooks" },
      { key: "sms_reminders", label: "SMS reminders" },
      { key: "whatsapp_notifications", label: "WhatsApp notifications" },
      { key: "mailchimp_crm", label: "Mailchimp and CRM integrations" },
    ],
  },
  {
    title: "Integrations",
    lead: "Connect BookPoint to calendars, meetings, and payment systems.",
    items: [
      { key: "google_calendar_sync", label: "Google Calendar sync" },
      { key: "outlook_calendar_sync", label: "Outlook and Microsoft 365 sync" },
      { key: "video_meetings", label: "Zoom and Google Meet links" },
      { key: "extra_payment_gateways", label: "More payment gateways" },
    ],
  },
  {
    title: "Revenue Tools",
    lead: "Sell more with repeat bookings, bundles, and flexible payment flows.",
    items: [
      { key: "recurring_appointments", label: "Recurring appointments" },
      { key: "packages_bundles", label: "Packages and bundles" },
      { key: "deposits_partial_payments", label: "Deposits and partial payments" },
      { key: "invoices", label: "Invoices" },
      { key: "payment_links", label: "Payment links" },
      { key: "refund_management", label: "Refund management" },
    ],
  },
  {
    title: "Business Controls",
    lead: "Give teams the visibility and permissions they need to run bookings.",
    items: [
      { key: "advanced_reports", label: "Advanced reports" },
      { key: "agent_dashboard", label: "Agent dashboard" },
      { key: "advanced_roles_permissions", label: "Advanced roles and permissions" },
      { key: "timezone_picker", label: "Timezone picker" },
    ],
  },
  {
    title: "Button And Widget Customization",
    lead: "Tune the public booking entry point to match your site and flow.",
    items: [
      { key: "button_widget_customization", label: "Custom booking button text" },
      { key: "button_widget_customization", label: "Custom booking button color and hover color" },
      { key: "button_widget_customization", label: "Custom button size, radius, icon, and full-width mode" },
      { key: "button_widget_customization", label: "Service-specific booking buttons" },
      { key: "shortcode_step_skipping", label: "Shortcode options to preselect service, agent, location, or category" },
      { key: "shortcode_step_skipping", label: "Shortcode options to skip selected booking steps" },
      { key: "button_widget_customization", label: "Advanced booking widget styling" },
    ],
  },
];

export default function ProScreen() {
  const admin = window.pointlybooking_ADMIN || {};
  const features = admin.features || {};
  const proActive = Boolean(admin.proActive);
  const proVersion = admin.proVersion || "1.4.0";
  const proUrl = admin.proUrl || "https://wpbookpoint.com/";
  const featureCount = FEATURE_GROUPS.reduce((count, group) => count + group.items.length, 0);

  return (
    <div className="myplugin-page bp-pro">
      <main className="myplugin-content">
        <div className="bp-page-head">
          <div>
            <div className="bp-h1">{proActive ? `BookPoint Pro ${proVersion}` : "BookPoint Pro"}</div>
            <div className="bp-muted">
              {proActive
                ? "Pro is active on this site. Premium feature flags are unlocked across the BookPoint admin."
                : "Free stays complete. Pro adds automation, integrations, revenue tools, and advanced business controls."}
            </div>
          </div>
          <div style={{ display: "flex", gap: 10, flexWrap: "wrap", justifyContent: "flex-end" }}>
            <span className={`bp-badge ${proActive ? "paid" : "pending_payment"}`}>{proActive ? "Pro active" : "Pro available"}</span>
            <span className="bp-badge completed">{featureCount} features</span>
            <a className="bp-primary-btn" href={proUrl} target="_blank" rel="noreferrer">
              {proActive ? "Visit Website" : "Learn More"}
            </a>
          </div>
        </div>

        <div className="bp-card bp-p-24 bp-pro-hero">
          <div>
            <div className="bp-section-title">{proActive ? "Premium features unlocked" : "Separate paid add-on"}</div>
            <p className="bp-muted bp-pro-copy">
              {proActive
                ? "All premium feature groups are now enabled for this install."
                : "BookPoint Pro is planned as a separate add-on from wpbookpoint.com. The WordPress.org plugin remains fully functional without a license key."}
            </p>
          </div>
          <a className="bp-top-btn" href={proUrl} target="_blank" rel="noreferrer">
            {proActive ? "Open Pro Site" : "View Pro Roadmap"}
          </a>
        </div>

        <div className="bp-pro-grid">
          {FEATURE_GROUPS.map((group) => (
            <section key={group.title} className="bp-card bp-p-16 bp-pro-card">
              <div className="bp-section-title">{group.title}</div>
              <div className="bp-muted bp-text-sm" style={{ marginTop: 6, lineHeight: 1.5 }}>
                {group.lead}
              </div>
              <ul className="bp-pro-list">
                {group.items.map((item) => (
                  <li key={item.label}>
                    <div className="bp-pro-list__text">
                      <div>{item.label}</div>
                      <div className="bp-pro-list__sub">
                        {proActive && features[item.key] ? "Unlocked in Pro" : "Available in Pro"}
                      </div>
                    </div>
                    <span className={`bp-badge bp-pro-list__badge ${proActive && features[item.key] ? "paid" : "pending_payment"}`}>
                      {proActive && features[item.key] ? "Included" : "Pro"}
                    </span>
                  </li>
                ))}
              </ul>
            </section>
          ))}
        </div>
      </main>
    </div>
  );
}
