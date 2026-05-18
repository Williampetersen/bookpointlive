import React, { useEffect, useMemo, useState } from "react";
import { bpFetch } from "../api/client";
import { EntityKpiCards, EntitySearchFilters, EntityStateCard } from "../components/EntityIndexControls";

const STATUS_OPTIONS = [
  { value: "all", toolbarLabel: "All statuses", sheetLabel: "All" },
  { value: "active", toolbarLabel: "Active", sheetLabel: "Active" },
  { value: "inactive", toolbarLabel: "Inactive", sheetLabel: "Inactive" },
];

const SORT_OPTIONS = [
  { value: "name", toolbarLabel: "Sort: Name", sheetLabel: "Name" },
  { value: "services", toolbarLabel: "Sort: Services", sheetLabel: "Services" },
];

export default function CategoriesScreen() {
  const [categories, setCategories] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");

  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("all");
  const [sortBy, setSortBy] = useState("name");
  const [filtersOpen, setFiltersOpen] = useState(false);

  useEffect(() => {
    loadCategories();
  }, []);

  async function loadCategories() {
    try {
      setError("");
      setLoading(true);
      const resp = await bpFetch("/admin/categories");
      setCategories(resp?.data || []);
    } catch (e) {
      console.error(e);
      setError(e?.message || "Failed to load categories");
    } finally {
      setLoading(false);
    }
  }

  const filtered = useMemo(() => {
    return (categories || [])
      .filter((c) => {
        const hay = `${c.name || ""} ${c.title || ""} ${c.description || ""}`.toLowerCase();
        return hay.includes(search.toLowerCase());
      })
      .filter((c) => {
        if (status === "all") return true;
        const isActive =
          c.is_active !== undefined
            ? !!Number(c.is_active)
            : c.is_enabled !== undefined
              ? !!Number(c.is_enabled)
              : true;
        return status === "active" ? isActive : !isActive;
      })
      .sort((a, b) => {
        if (sortBy === "services") {
          const ac = Number(a.services_count ?? a.service_count ?? 0) || 0;
          const bc = Number(b.services_count ?? b.service_count ?? 0) || 0;
          return bc - ac;
        }
        const an = (a.name || "").toLowerCase();
        const bn = (b.name || "").toLowerCase();
        return an.localeCompare(bn);
      });
  }, [categories, search, status, sortBy]);

  const stats = useMemo(() => {
    return (categories || []).reduce(
      (acc, c) => {
        const isActive =
          c.is_active !== undefined
            ? !!Number(c.is_active)
            : c.is_enabled !== undefined
              ? !!Number(c.is_enabled)
              : true;
        acc.total += 1;
        if (isActive) acc.active += 1;
        else acc.inactive += 1;
        return acc;
      },
      { total: 0, active: 0, inactive: 0 }
    );
  }, [categories]);

  return (
    <div className="myplugin-page bp-categories">
      <main className="myplugin-content bp-entity-index">
        <div className="bp-page-head">
          <div>
            <div className="bp-h1">Categories</div>
            <div className="bp-muted">Group services for easier discovery.</div>
          </div>
          <div className="bp-head-actions">
            <a className="bp-primary-btn" href="admin.php?page=pointlybooking_categories_edit">
              + New Category
            </a>
          </div>
        </div>

        {error ? <div className="bp-error">{error}</div> : null}

        <EntityKpiCards
          items={[
            { label: "Total", value: loading ? "..." : stats.total },
            { label: "Active", value: loading ? "..." : stats.active },
            { label: "Inactive", value: loading ? "..." : stats.inactive },
          ]}
        />

        <EntitySearchFilters
          desktopClassName="bp-categories__filters-inline"
          mobileClassName="bp-categories__toolbar"
          searchPlaceholder="Search categories..."
          searchValue={search}
          onSearchChange={setSearch}
          statusValue={status}
          onStatusChange={setStatus}
          statusOptions={STATUS_OPTIONS}
          sortValue={sortBy}
          onSortChange={setSortBy}
          sortOptions={SORT_OPTIONS}
          filtersOpen={filtersOpen}
          setFiltersOpen={setFiltersOpen}
          shownCount={filtered.length}
          loading={loading}
          onClear={() => {
            setSearch("");
            setStatus("all");
            setSortBy("name");
          }}
        />

        {loading ? (
          <EntityStateCard>Loading...</EntityStateCard>
        ) : filtered.length === 0 ? (
          <EntityStateCard>No categories found.</EntityStateCard>
        ) : (
          <div className="bp-entity-grid bp-categories__grid">
            {filtered.map((c) => {
              const name = c.name || c.title || `#${c.id}`;
              const imageUrl = c.image_url || c.image || "";
              const initial = (name || "?").trim().slice(0, 1).toUpperCase();
              const count = Number(c.services_count ?? c.service_count ?? 0) || 0;
              const isActive =
                c.is_active !== undefined
                  ? !!Number(c.is_active)
                  : c.is_enabled !== undefined
                    ? !!Number(c.is_enabled)
                    : true;
              const editHref = `admin.php?page=pointlybooking_categories_edit&id=${c.id}`;

              return (
                <a key={c.id} className="bp-entity-card bp-entity-card--link" href={editHref}>
                  <div className="bp-entity-head">
                    <div className="bp-entity-thumb">
                      {imageUrl ? <img src={imageUrl} alt={name} /> : <div className="bp-entity-initial">{initial}</div>}
                    </div>
                    <div className="bp-entity-main">
                      <div className="bp-entity-title">{name}</div>
                      <div className="bp-entity-sub">Services: {count}</div>
                    </div>
                    <span className={`bp-status-pill ${isActive ? "active" : "inactive"}`}>
                      {isActive ? "Active" : "Inactive"}
                    </span>
                  </div>
                  <div className="bp-entity-actions">
                    <span className="bp-btn-sm">Edit</span>
                  </div>
                </a>
              );
            })}
          </div>
        )}
      </main>
    </div>
  );
}
