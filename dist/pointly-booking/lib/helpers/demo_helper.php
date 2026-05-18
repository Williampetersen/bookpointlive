<?php
defined('ABSPATH') || exit;
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Demo seeding writes only to local plugin tables with validated identifiers and plugin-owned payloads.

final class POINTLYBOOKING_DemoHelper {

  private const DEFAULT_PRESET = 'consultation';
  private const MANIFEST_OPTION = 'pointlybooking_demo_manifest';
  private const PAGE_META_KEY = '_pointlybooking_demo_page';

  public static function generate(int $services, int $agents, int $customers, int $bookings, array $options = []) : array {
    $services = max(0, min(50, $services));
    $agents = max(0, min(50, $agents));
    $customers = max(0, min(200, $customers));
    $bookings = max(0, min(500, $bookings));

    $preset_key = self::normalize_preset((string)($options['preset'] ?? ''));
    $preset = self::preset_catalog()[$preset_key] ?? self::preset_catalog()[self::DEFAULT_PRESET];
    $currency = self::demo_currency();

    $category_ids_by_slug = self::seed_categories($preset['categories'] ?? []);
    $agent_records = self::seed_agents($preset_key, $preset['agents'] ?? [], $agents);
    $service_records = self::seed_services($preset['services'] ?? [], $services, $currency, $category_ids_by_slug, $agent_records['ids_by_slug']);
    $location_records = self::seed_locations($preset['locations'] ?? [], $service_records['rows']);
    $extra_ids = self::seed_extras($preset_key, $preset['extras'] ?? [], $service_records['ids_by_slug']);
    $promo_ids = self::seed_promo_codes($preset['promo_codes'] ?? []);
    $customer_records = self::seed_customers($preset_key, $preset['customers'] ?? [], $customers);
    $booking_ids = self::seed_bookings($preset, $bookings, $currency, $service_records['rows'], $customer_records['rows']);

    $result = [
      'preset' => $preset_key,
      'preset_label' => (string)($preset['label'] ?? ucfirst($preset_key)),
      'preset_summary' => (string)($preset['summary'] ?? ''),
      'generated_at' => current_time('mysql'),
      'services_created' => count($service_records['rows']),
      'agents_created' => count($agent_records['rows']),
      'customers_created' => count($customer_records['rows']),
      'bookings_created' => count($booking_ids),
      'categories_created' => count($category_ids_by_slug),
      'locations_created' => count($location_records['ids']),
      'extras_created' => count($extra_ids),
      'promo_codes_created' => count($promo_ids),
      'seeded_features' => array_values((array)($preset['seeded_features'] ?? [])),
      'next_steps' => array_values((array)($preset['next_steps'] ?? [])),
      'pro_highlights' => array_values((array)($preset['pro_highlights'] ?? [])),
    ];

    self::store_manifest([
      'latest_preset' => $preset_key,
      'latest_preset_label' => (string)($result['preset_label'] ?? ''),
      'latest_generated_at' => (string)($result['generated_at'] ?? ''),
      'latest_summary' => $result,
      'ids' => [
        'categories' => array_values($category_ids_by_slug),
        'services' => array_column($service_records['rows'], 'id'),
        'agents' => array_column($agent_records['rows'], 'id'),
        'customers' => array_column($customer_records['rows'], 'id'),
        'bookings' => $booking_ids,
        'locations' => $location_records['ids'],
        'extras' => $extra_ids,
        'promo_codes' => $promo_ids,
      ],
    ]);

    return $result;
  }

  public static function status(): array {
    $manifest = self::get_manifest();
    $pages = self::collect_demo_pages($manifest);
    $counts = self::manifest_counts($manifest);
    $counts['pages'] = count($pages);

    $latest_summary = is_array($manifest['latest_summary'] ?? null) ? $manifest['latest_summary'] : null;
    if ($latest_summary !== null && empty($latest_summary['page']) && !empty($pages)) {
      $latest_summary['page'] = $pages[0];
    }

    return [
      'has_seeded_data' => array_sum(array_map('intval', $counts)) > ($counts['pages'] ?? 0),
      'has_demo_page' => !empty($pages),
      'latest_preset' => (string)($manifest['latest_preset'] ?? self::DEFAULT_PRESET),
      'latest_preset_label' => (string)($manifest['latest_preset_label'] ?: ((string)(self::preset_catalog()[$manifest['latest_preset'] ?? self::DEFAULT_PRESET]['label'] ?? ''))),
      'latest_generated_at' => (string)($manifest['latest_generated_at'] ?? ''),
      'counts' => $counts,
      'pages' => $pages,
      'latest_summary' => $latest_summary,
    ];
  }

  public static function create_demo_page(array $options = []) : array {
    $manifest = self::get_manifest();
    $preset_key = self::normalize_preset((string)($options['preset'] ?? ($manifest['latest_preset'] ?? self::DEFAULT_PRESET)));
    $preset = self::preset_catalog()[$preset_key] ?? self::preset_catalog()[self::DEFAULT_PRESET];
    $existing_pages = self::collect_demo_pages($manifest);
    $existing_page_id = !empty($existing_pages[0]['id']) ? (int)$existing_pages[0]['id'] : 0;

    $page_id = absint($options['page_id'] ?? 0);
    if ($page_id <= 0) {
      $page_id = $existing_page_id;
    }

    $content = self::demo_page_content($preset_key, $preset);
    $postarr = [
      'post_type' => 'page',
      'post_status' => 'publish',
      'post_title' => sanitize_text_field((string)($options['title'] ?? 'BookPoint Demo Booking')),
      'post_name' => sanitize_title((string)($options['slug'] ?? 'bookpoint-demo-booking')),
      'post_content' => $content,
    ];

    $is_update = false;
    if ($page_id > 0) {
      $existing = get_post($page_id);
      if ($existing instanceof WP_Post && $existing->post_type === 'page') {
        $postarr['ID'] = $page_id;
        $is_update = true;
      } else {
        $page_id = 0;
      }
    }

    if ($page_id > 0) {
      $page_id = wp_update_post($postarr, true);
    } else {
      $page_id = wp_insert_post($postarr, true);
    }

    if (is_wp_error($page_id) || (int)$page_id <= 0) {
      return [
        'created' => false,
        'updated' => false,
        'page' => null,
        'message' => __('Unable to create the demo booking page.', 'pointly-booking'),
      ];
    }

    $page_id = (int)$page_id;
    update_post_meta($page_id, self::PAGE_META_KEY, 1);

    $page = self::page_payload($page_id);
    $latest_summary = is_array($manifest['latest_summary'] ?? null) ? $manifest['latest_summary'] : [];
    if (empty($latest_summary)) {
      $latest_summary = [
        'preset' => $preset_key,
        'preset_label' => (string)($preset['label'] ?? ucfirst($preset_key)),
        'preset_summary' => (string)($preset['summary'] ?? ''),
        'generated_at' => current_time('mysql'),
      ];
    }
    $latest_summary['page'] = $page;

    self::store_manifest([
      'latest_preset' => $preset_key,
      'latest_preset_label' => (string)($preset['label'] ?? ucfirst($preset_key)),
      'latest_generated_at' => (string)($latest_summary['generated_at'] ?? current_time('mysql')),
      'latest_summary' => $latest_summary,
      'ids' => [
        'pages' => [$page_id],
      ],
    ]);

    return [
      'created' => !$is_update,
      'updated' => $is_update,
      'page' => $page,
      'shortcode' => '[pointlybooking_booking_form]',
      'status' => self::status(),
    ];
  }

  public static function reset_demo(): array {
    $manifest = self::get_manifest();
    $pages = self::collect_demo_pages($manifest);
    $previous_counts = self::manifest_counts($manifest);
    $previous_counts['pages'] = count($pages);

    $deleted = [
      'bookings' => 0,
      'customers' => 0,
      'services' => 0,
      'agents' => 0,
      'categories' => 0,
      'locations' => 0,
      'extras' => 0,
      'promo_codes' => 0,
      'pages' => 0,
    ];

    global $wpdb;

    $location_ids = self::manifest_ids($manifest, 'locations');
    $extra_ids = self::manifest_ids($manifest, 'extras');
    $service_ids = self::manifest_ids($manifest, 'services');
    $agent_ids = self::manifest_ids($manifest, 'agents');

    $deleted['bookings'] = self::delete_rows_in(pointlybooking_table('bookings'), 'id', self::manifest_ids($manifest, 'bookings'));

    self::delete_rows_in(pointlybooking_table('location_agents'), 'location_id', $location_ids);
    $deleted['locations'] = self::delete_rows_in(pointlybooking_table('locations'), 'id', $location_ids);

    self::delete_rows_in(pointlybooking_table('extra_services'), 'extra_id', $extra_ids);
    foreach ($extra_ids as $extra_id) {
      if (class_exists('POINTLYBOOKING_ServiceExtraModel') && POINTLYBOOKING_ServiceExtraModel::delete($extra_id)) {
        $deleted['extras']++;
      }
    }

    foreach (self::manifest_ids($manifest, 'promo_codes') as $promo_id) {
      if (class_exists('POINTLYBOOKING_PromoCodeModel') && POINTLYBOOKING_PromoCodeModel::delete($promo_id)) {
        $deleted['promo_codes']++;
      }
    }

    self::delete_rows_in(pointlybooking_table('service_agents'), 'service_id', $service_ids);
    self::delete_rows_in(pointlybooking_table('service_categories'), 'service_id', $service_ids);
    self::delete_rows_in(pointlybooking_table('agent_services'), 'service_id', $service_ids);
    self::delete_rows_in(pointlybooking_table('extra_services'), 'service_id', $service_ids);
    foreach ($service_ids as $service_id) {
      if (class_exists('POINTLYBOOKING_ServiceModel') && POINTLYBOOKING_ServiceModel::delete($service_id)) {
        $deleted['services']++;
      }
      delete_transient('pointlybooking_service_agents_' . $service_id);
    }

    self::delete_rows_in(pointlybooking_table('service_agents'), 'agent_id', $agent_ids);
    self::delete_rows_in(pointlybooking_table('agent_services'), 'agent_id', $agent_ids);
    $deleted['customers'] = self::delete_rows_in(pointlybooking_table('customers'), 'id', self::manifest_ids($manifest, 'customers'));
    foreach ($agent_ids as $agent_id) {
      if (class_exists('POINTLYBOOKING_AgentModel') && POINTLYBOOKING_AgentModel::delete($agent_id)) {
        $deleted['agents']++;
      }
    }

    foreach (self::manifest_ids($manifest, 'categories') as $category_id) {
      if (class_exists('POINTLYBOOKING_CategoryModel') && POINTLYBOOKING_CategoryModel::delete($category_id)) {
        $deleted['categories']++;
      }
    }

    foreach ($pages as $page) {
      $page_id = (int)($page['id'] ?? 0);
      if ($page_id <= 0) {
        continue;
      }
      delete_post_meta($page_id, self::PAGE_META_KEY);
      $page_deleted = wp_delete_post($page_id, true);
      if ($page_deleted) {
        $deleted['pages']++;
      }
    }

    delete_option(self::MANIFEST_OPTION);
    delete_transient('pointlybooking_services_all_all');
    delete_transient('pointlybooking_services_all_active_1');
    delete_transient('pointlybooking_services_all_active_0');
    delete_transient('pointlybooking_agents_all_all');
    delete_transient('pointlybooking_agents_all_active');
    if (function_exists('pointlybooking_invalidate_agents_picker_cache')) {
      pointlybooking_invalidate_agents_picker_cache();
    }
    if (function_exists('wp_cache_flush')) {
      wp_cache_flush();
    }

    return [
      'deleted_counts' => $deleted,
      'previous_counts' => $previous_counts,
      'removed_total' => array_sum(array_map('intval', $deleted)),
      'status' => self::status(),
    ];
  }

  private static function normalize_preset(string $preset): string {
    $preset = sanitize_key($preset);
    $catalog = self::preset_catalog();
    if ($preset === '' || !isset($catalog[$preset])) {
      return self::DEFAULT_PRESET;
    }
    return $preset;
  }

  private static function demo_currency(): string {
    $currency = 'USD';
    if (class_exists('POINTLYBOOKING_SettingsHelper')) {
      $currency = strtoupper((string)POINTLYBOOKING_SettingsHelper::get('currency', 'USD'));
    }
    if (!preg_match('/^[A-Z]{3}$/', $currency)) {
      $currency = 'USD';
    }
    return $currency;
  }

  private static function manifest_template(): array {
    return [
      'latest_preset' => self::DEFAULT_PRESET,
      'latest_preset_label' => '',
      'latest_generated_at' => '',
      'latest_summary' => null,
      'ids' => [
        'categories' => [],
        'services' => [],
        'agents' => [],
        'customers' => [],
        'bookings' => [],
        'locations' => [],
        'extras' => [],
        'promo_codes' => [],
        'pages' => [],
      ],
    ];
  }

  private static function get_manifest(): array {
    $stored = get_option(self::MANIFEST_OPTION, []);
    $manifest = self::manifest_template();

    if (!is_array($stored)) {
      return $manifest;
    }

    $preset = sanitize_key((string)($stored['latest_preset'] ?? ''));
    if ($preset !== '' && isset(self::preset_catalog()[$preset])) {
      $manifest['latest_preset'] = $preset;
    }
    $manifest['latest_preset_label'] = sanitize_text_field((string)($stored['latest_preset_label'] ?? ''));
    $manifest['latest_generated_at'] = sanitize_text_field((string)($stored['latest_generated_at'] ?? ''));
    $manifest['latest_summary'] = is_array($stored['latest_summary'] ?? null) ? $stored['latest_summary'] : null;

    $stored_ids = is_array($stored['ids'] ?? null) ? $stored['ids'] : [];
    foreach (array_keys($manifest['ids']) as $key) {
      $manifest['ids'][$key] = self::normalize_id_list($stored_ids[$key] ?? []);
    }

    return $manifest;
  }

  private static function store_manifest(array $payload): array {
    $manifest = self::get_manifest();

    if (!empty($payload['latest_preset'])) {
      $manifest['latest_preset'] = self::normalize_preset((string)$payload['latest_preset']);
    }
    if (isset($payload['latest_preset_label'])) {
      $manifest['latest_preset_label'] = sanitize_text_field((string)$payload['latest_preset_label']);
    }
    if (isset($payload['latest_generated_at'])) {
      $manifest['latest_generated_at'] = sanitize_text_field((string)$payload['latest_generated_at']);
    }
    if (is_array($payload['latest_summary'] ?? null)) {
      $manifest['latest_summary'] = $payload['latest_summary'];
    }

    $ids = is_array($payload['ids'] ?? null) ? $payload['ids'] : [];
    foreach (array_keys($manifest['ids']) as $key) {
      $manifest['ids'][$key] = self::merge_id_lists($manifest['ids'][$key], $ids[$key] ?? []);
    }

    update_option(self::MANIFEST_OPTION, $manifest, false);
    return $manifest;
  }

  private static function manifest_counts(array $manifest): array {
    $counts = [];
    foreach ((array)($manifest['ids'] ?? []) as $key => $ids) {
      $counts[$key] = count(self::normalize_id_list($ids));
    }
    return $counts;
  }

  private static function manifest_ids(array $manifest, string $key): array {
    return self::normalize_id_list($manifest['ids'][$key] ?? []);
  }

  private static function merge_id_lists(array $base, $extra): array {
    return self::normalize_id_list(array_merge($base, is_array($extra) ? $extra : []));
  }

  private static function normalize_id_list($ids): array {
    if (!is_array($ids)) {
      return [];
    }
    return array_values(array_unique(array_filter(array_map('absint', $ids))));
  }

  private static function collect_demo_pages(array $manifest): array {
    $page_ids = self::manifest_ids($manifest, 'pages');
    $tagged_ids = get_posts([
      'post_type' => 'page',
      'post_status' => ['publish', 'draft', 'pending', 'private', 'future'],
      'posts_per_page' => -1,
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin-only demo tooling needs to find pages previously tagged by this plugin.
      'meta_key' => self::PAGE_META_KEY,
      // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Admin-only demo tooling matches only the plugin's demo-page marker value.
      'meta_value' => '1',
      'fields' => 'ids',
      'orderby' => 'date',
      'order' => 'DESC',
    ]);
    if (is_array($tagged_ids)) {
      $page_ids = array_values(array_unique(array_merge($page_ids, array_map('absint', $tagged_ids))));
    }

    $pages = [];
    foreach ($page_ids as $page_id) {
      $page = self::page_payload($page_id);
      if ($page !== null) {
        $pages[] = $page;
      }
    }
    return $pages;
  }

  private static function page_payload(int $page_id): ?array {
    $page = get_post($page_id);
    if (!$page instanceof WP_Post || $page->post_type !== 'page') {
      return null;
    }

    return [
      'id' => (int)$page->ID,
      'title' => (string)get_the_title($page),
      'url' => (string)get_permalink($page),
      'edit_url' => (string)get_edit_post_link($page, ''),
      'status' => (string)$page->post_status,
    ];
  }

  private static function demo_page_content(string $preset_key, array $preset): string {
    $label = sanitize_text_field((string)($preset['label'] ?? ucfirst($preset_key)));
    $summary = sanitize_text_field((string)($preset['summary'] ?? ''));

    $lines = [
      '<!-- wp:paragraph -->',
      /* translators: %s: demo scenario label, such as Consultation or Salon. */
      '<p>' . esc_html(sprintf(__('This demo page was created by BookPoint for the %s scenario. Use it to test the full customer booking flow.', 'pointly-booking'), $label)) . '</p>',
      '<!-- /wp:paragraph -->',
    ];

    if ($summary !== '') {
      $lines[] = '<!-- wp:paragraph -->';
      $lines[] = '<p>' . esc_html($summary) . '</p>';
      $lines[] = '<!-- /wp:paragraph -->';
    }

    $lines[] = '[pointlybooking_booking_form]';

    return implode("\n\n", $lines);
  }

  private static function delete_rows_in(string $table, string $column, array $ids): int {
    global $wpdb;

    $ids = self::normalize_id_list($ids);
    if (empty($ids) || !self::is_safe_sql_identifier($table) || !self::is_safe_sql_identifier($column) || !pointlybooking_db_table_exists($table)) {
      return 0;
    }

    $deleted = 0;
    foreach (array_chunk($ids, 100) as $chunk) {
      $safe_ids = implode(',', array_map('intval', $chunk));
      $sql = "DELETE FROM {$table} WHERE {$column} IN ({$safe_ids})";
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Demo reset intentionally deletes only tracked records from plugin-owned tables.
      $result = $wpdb->query($sql);
      if ($result !== false) {
        $deleted += (int)$result;
      }
    }

    return $deleted;
  }

  private static function is_safe_sql_identifier(string $identifier): bool {
    return preg_match('/^[A-Za-z0-9_]+$/', $identifier) === 1;
  }

  private static function seed_categories(array $categories): array {
    $ids_by_slug = [];
    if (!class_exists('POINTLYBOOKING_CategoryModel') || empty($categories)) {
      return $ids_by_slug;
    }

    foreach ($categories as $index => $category) {
      $name = sanitize_text_field((string)($category['name'] ?? 'Category ' . ($index + 1)));
      if ($name === '') {
        continue;
      }
      $slug = sanitize_key((string)($category['slug'] ?? sanitize_title($name)));
      if ($slug === '') {
        $slug = 'category-' . ($index + 1);
      }
      $id = POINTLYBOOKING_CategoryModel::save([
        'name' => $name,
        'description' => sanitize_textarea_field((string)($category['description'] ?? '')),
        'sort_order' => $index,
        'is_active' => 1,
      ]);
      if ($id > 0) {
        $ids_by_slug[$slug] = $id;
      }
    }

    return $ids_by_slug;
  }

  private static function seed_agents(string $preset_key, array $base_agents, int $count): array {
    $rows = [];
    $ids_by_slug = [];
    if (!class_exists('POINTLYBOOKING_AgentModel') || $count <= 0) {
      return ['rows' => $rows, 'ids_by_slug' => $ids_by_slug];
    }

    $expanded = self::expand_blueprints($base_agents, $count, 'Agent');
    foreach ($expanded as $index => $agent) {
      $first_name = sanitize_text_field((string)($agent['first_name'] ?? 'Agent'));
      $last_name = sanitize_text_field((string)($agent['last_name'] ?? (string)($index + 1)));
      $slug = sanitize_key((string)($agent['slug'] ?? sanitize_title($first_name . '-' . $last_name . '-' . ($index + 1))));
      if ($slug === '') {
        $slug = 'agent-' . ($index + 1);
      }
      $email_local = sanitize_title((string)($agent['email_local'] ?? ($first_name . '.' . $last_name)));
      if ($email_local === '') {
        $email_local = 'agent-' . ($index + 1);
      }
      $email = $email_local . '.' . $preset_key . '.' . ($index + 1) . '@example.test';
      $phone = self::demo_phone('45', 2, $index + 1);

      $id = POINTLYBOOKING_AgentModel::create([
        'first_name' => $first_name,
        'last_name' => $last_name,
        'email' => $email,
        'phone' => $phone,
        'is_active' => 1,
        'schedule_json' => null,
      ]);

      if ($id <= 0) {
        continue;
      }

      $rows[] = [
        'id' => $id,
        'slug' => $slug,
        'first_name' => $first_name,
        'last_name' => $last_name,
      ];
      $ids_by_slug[$slug] = $id;
    }

    return ['rows' => $rows, 'ids_by_slug' => $ids_by_slug];
  }

  private static function seed_services(array $base_services, int $count, string $currency, array $category_ids_by_slug, array $agent_ids_by_slug): array {
    $rows = [];
    $ids_by_slug = [];
    if (!class_exists('POINTLYBOOKING_ServiceModel') || $count <= 0) {
      return ['rows' => $rows, 'ids_by_slug' => $ids_by_slug];
    }

    $expanded = self::expand_blueprints($base_services, $count, 'Service');
    foreach ($expanded as $index => $service) {
      $name = sanitize_text_field((string)($service['name'] ?? 'Service ' . ($index + 1)));
      if ($name === '') {
        continue;
      }
      $slug = sanitize_key((string)($service['slug'] ?? sanitize_title($name)));
      if ($slug === '') {
        $slug = 'service-' . ($index + 1);
      }

      $category_slug = sanitize_key((string)($service['category_slug'] ?? ''));
      $category_id = $category_slug !== '' ? (int)($category_ids_by_slug[$category_slug] ?? 0) : 0;
      $duration = max(15, min(240, (int)($service['duration_minutes'] ?? 60)));
      $price_cents = max(0, (int)($service['price_cents'] ?? 0));
      $buffer_before = max(0, min(120, (int)($service['buffer_before_minutes'] ?? 0)));
      $buffer_after = max(0, min(120, (int)($service['buffer_after_minutes'] ?? 0)));
      $capacity = max(1, min(12, (int)($service['capacity'] ?? 1)));

      $id = POINTLYBOOKING_ServiceModel::create([
        'name' => $name,
        'description' => sanitize_textarea_field((string)($service['description'] ?? '')),
        'category_id' => $category_id,
        'duration_minutes' => $duration,
        'price_cents' => $price_cents,
        'currency' => $currency,
        'is_active' => 1,
        'capacity' => $capacity,
        'buffer_before_minutes' => $buffer_before,
        'buffer_after_minutes' => $buffer_after,
        'use_global_schedule' => 1,
        'schedule_json' => null,
      ]);
      if ($id <= 0) {
        continue;
      }

      if ($category_id > 0) {
        POINTLYBOOKING_ServiceModel::set_categories($id, [$category_id]);
      }

      $agent_ids = self::resolve_agent_ids((array)($service['agent_slugs'] ?? []), $agent_ids_by_slug);
      if (empty($agent_ids)) {
        $agent_ids = self::pick_random_ids(array_values($agent_ids_by_slug), max(1, min(2, count($agent_ids_by_slug))));
      }
      if (class_exists('POINTLYBOOKING_ServiceAgentModel') && !empty($agent_ids)) {
        POINTLYBOOKING_ServiceAgentModel::set_agents_for_service($id, $agent_ids);
      }

      $rows[] = [
        'id' => $id,
        'slug' => $slug,
        'name' => $name,
        'duration_minutes' => $duration,
        'price_cents' => $price_cents,
        'agent_ids' => $agent_ids,
        'location_slugs' => array_values(array_filter(array_map('sanitize_key', (array)($service['location_slugs'] ?? [])))),
      ];
      $ids_by_slug[$slug] = $id;
    }

    return ['rows' => $rows, 'ids_by_slug' => $ids_by_slug];
  }

  private static function seed_locations(array $locations, array $services): array {
    $rows = [];
    $ids = [];
    if (empty($locations)) {
      return ['rows' => $rows, 'ids' => $ids];
    }

    if (class_exists('POINTLYBOOKING_Locations_Migrations_Helper')) {
      POINTLYBOOKING_Locations_Migrations_Helper::ensure_tables();
    }

    global $wpdb;
    $locations_table = $wpdb->prefix . 'pointlybooking_locations';
    $map_table = $wpdb->prefix . 'pointlybooking_location_agents';
    if (
      !preg_match('/^[A-Za-z0-9_]+$/', $locations_table)
      || !preg_match('/^[A-Za-z0-9_]+$/', $map_table)
      || !pointlybooking_db_table_exists($locations_table)
      || !pointlybooking_db_table_exists($map_table)
    ) {
      return ['rows' => $rows, 'ids' => $ids];
    }

    $service_map_by_location = [];
    foreach ($services as $service) {
      $service_id = (int)($service['id'] ?? 0);
      if ($service_id <= 0) {
        continue;
      }
      foreach ((array)($service['location_slugs'] ?? []) as $location_slug) {
        $location_slug = sanitize_key((string)$location_slug);
        if ($location_slug === '') {
          continue;
        }
        foreach ((array)($service['agent_ids'] ?? []) as $agent_id) {
          $agent_id = (int)$agent_id;
          if ($agent_id <= 0) {
            continue;
          }
          $service_map_by_location[$location_slug][$agent_id][] = $service_id;
        }
      }
    }

    $now = current_time('mysql');
    foreach ($locations as $index => $location) {
      $name = sanitize_text_field((string)($location['name'] ?? 'Location ' . ($index + 1)));
      if ($name === '') {
        continue;
      }
      $slug = sanitize_key((string)($location['slug'] ?? sanitize_title($name)));
      if ($slug === '') {
        $slug = 'location-' . ($index + 1);
      }
      $payload = [
        'status' => 'active',
        'name' => $name,
        'address' => sanitize_text_field((string)($location['address'] ?? '')),
        'category_id' => 0,
        'image_id' => 0,
        'use_custom_schedule' => 0,
        'schedule_json' => null,
        'created_at' => $now,
        'updated_at' => $now,
      ];
      // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Demo seeding intentionally writes directly to plugin-owned tables.
      $inserted = $wpdb->insert($locations_table, $payload, ['%s','%s','%s','%d','%d','%d','%s','%s','%s']);
      if ($inserted === false) {
        continue;
      }
      $location_id = (int)$wpdb->insert_id;
      $ids[] = $location_id;
      $rows[] = [
        'id' => $location_id,
        'slug' => $slug,
        'name' => $name,
      ];

      foreach (($service_map_by_location[$slug] ?? []) as $agent_id => $service_ids) {
        $service_ids = array_values(array_unique(array_filter(array_map('intval', $service_ids))));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Demo seeding intentionally writes directly to plugin-owned tables.
        $wpdb->insert($map_table, [
          'location_id' => $location_id,
          'agent_id' => (int)$agent_id,
          'services_json' => wp_json_encode($service_ids),
          'created_at' => $now,
          'updated_at' => $now,
        ], ['%d','%d','%s','%s','%s']);
      }
    }

    return ['rows' => $rows, 'ids' => $ids];
  }

  private static function seed_extras(string $preset_key, array $extras, array $service_ids_by_slug): array {
    $ids = [];
    if (!class_exists('POINTLYBOOKING_ServiceExtraModel') || empty($extras)) {
      return $ids;
    }

    foreach ($extras as $index => $extra) {
      $service_slug = sanitize_key((string)($extra['service_slug'] ?? ''));
      $service_id = (int)($service_ids_by_slug[$service_slug] ?? 0);
      if ($service_id <= 0) {
        continue;
      }
      $name = sanitize_text_field((string)($extra['name'] ?? 'Extra ' . ($index + 1)));
      if ($name === '') {
        $name = ucfirst($preset_key) . ' Extra ' . ($index + 1);
      }
      $id = POINTLYBOOKING_ServiceExtraModel::save([
        'service_id' => $service_id,
        'name' => $name,
        'description' => sanitize_textarea_field((string)($extra['description'] ?? '')),
        'price' => round((float)($extra['price'] ?? 0), 2),
        'duration_min' => max(0, (int)($extra['duration_min'] ?? 0)),
        'sort_order' => $index,
        'is_active' => 1,
      ]);
      if ($id > 0) {
        $ids[] = $id;
      }
    }

    return $ids;
  }

  private static function seed_promo_codes(array $promo_codes): array {
    $ids = [];
    if (!class_exists('POINTLYBOOKING_PromoCodeModel') || empty($promo_codes)) {
      return $ids;
    }

    foreach ($promo_codes as $promo) {
      $code = strtoupper(sanitize_text_field((string)($promo['code'] ?? '')));
      if ($code === '') {
        continue;
      }
      $id = POINTLYBOOKING_PromoCodeModel::save([
        'code' => $code,
        'type' => sanitize_key((string)($promo['type'] ?? 'percent')),
        'amount' => round((float)($promo['amount'] ?? 0), 2),
        'min_total' => isset($promo['min_total']) ? round((float)$promo['min_total'], 2) : null,
        'max_uses' => isset($promo['max_uses']) ? (int)$promo['max_uses'] : null,
        'is_active' => 1,
      ]);
      if ($id > 0) {
        $ids[] = $id;
      }
    }

    return $ids;
  }

  private static function seed_customers(string $preset_key, array $base_customers, int $count): array {
    $rows = [];
    if (!class_exists('POINTLYBOOKING_CustomerModel') || $count <= 0) {
      return ['rows' => $rows];
    }

    $expanded = self::expand_blueprints($base_customers, $count, 'Customer');
    foreach ($expanded as $index => $customer) {
      $first_name = sanitize_text_field((string)($customer['first_name'] ?? 'Customer'));
      $last_name = sanitize_text_field((string)($customer['last_name'] ?? (string)($index + 1)));
      $email_local = sanitize_title((string)($customer['email_local'] ?? ($first_name . '.' . $last_name)));
      if ($email_local === '') {
        $email_local = 'customer-' . ($index + 1);
      }
      $email = $email_local . '.' . $preset_key . '.' . ($index + 1) . '@example.test';
      $id = POINTLYBOOKING_CustomerModel::create([
        'first_name' => $first_name,
        'last_name' => $last_name,
        'email' => $email,
        'phone' => self::demo_phone('45', 8, $index + 1),
      ]);
      if ($id <= 0) {
        continue;
      }
      $rows[] = [
        'id' => $id,
        'name' => trim($first_name . ' ' . $last_name),
      ];
    }

    return ['rows' => $rows];
  }

  private static function seed_bookings(array $preset, int $count, string $currency, array $services, array $customers): array {
    $booking_ids = [];
    if (!class_exists('POINTLYBOOKING_BookingModel') || $count <= 0 || empty($services) || empty($customers)) {
      return $booking_ids;
    }

    $status_pool = array_values((array)($preset['booking_statuses'] ?? ['confirmed', 'pending', 'confirmed', 'completed', 'cancelled']));
    if (empty($status_pool)) {
      $status_pool = ['confirmed', 'pending'];
    }
    $payment_methods = array_values((array)($preset['payment_methods'] ?? ['cash', 'stripe', 'paypal']));
    if (empty($payment_methods)) {
      $payment_methods = ['cash'];
    }
    $notes = array_values((array)($preset['booking_notes'] ?? ['']));
    if (empty($notes)) {
      $notes = [''];
    }

    for ($i = 0; $i < $count; $i++) {
      $service = $services[array_rand($services)];
      $customer = $customers[array_rand($customers)];
      $status = sanitize_key((string)$status_pool[array_rand($status_pool)]);
      if (!in_array($status, ['pending', 'pending_payment', 'confirmed', 'cancelled', 'completed', 'failed_payment'], true)) {
        $status = 'pending';
      }

      $agent_ids = array_values(array_filter(array_map('intval', (array)($service['agent_ids'] ?? []))));
      $agent_id = !empty($agent_ids) ? (int)$agent_ids[array_rand($agent_ids)] : 0;
      $duration = max(15, (int)($service['duration_minutes'] ?? 60));
      $price_total = round(((int)($service['price_cents'] ?? 0)) / 100, 2);
      $day_offset = random_int(0, 20);
      $hour = random_int(9, 17);
      $minute_choices = [0, 15, 30, 45];
      $minute = $minute_choices[array_rand($minute_choices)];
      $start = strtotime(gmdate('Y-m-d', strtotime('+' . $day_offset . ' days')) . sprintf(' %02d:%02d:00', $hour, $minute));
      $end = $start + ($duration * 60);
      $payment_method = (string)$payment_methods[array_rand($payment_methods)];
      $payment_status = self::payment_status_for_booking($status);

      $booking_id = POINTLYBOOKING_BookingModel::create([
        'service_id' => (int)$service['id'],
        'customer_id' => (int)$customer['id'],
        'agent_id' => $agent_id > 0 ? $agent_id : null,
        'start_datetime' => gmdate('Y-m-d H:i:s', $start),
        'end_datetime' => gmdate('Y-m-d H:i:s', $end),
        'status' => $status,
        'notes' => sanitize_text_field((string)$notes[array_rand($notes)]),
        'payment_method' => $payment_method,
        'payment_status' => $payment_status,
        'currency' => $currency,
        'payment_currency' => $currency,
        'total_price' => $price_total,
        'payment_amount' => $price_total,
      ]);

      if ($booking_id > 0) {
        POINTLYBOOKING_BookingModel::rotate_manage_token($booking_id);
        $booking_ids[] = $booking_id;
      }
    }

    return $booking_ids;
  }

  private static function payment_status_for_booking(string $status): string {
    if (in_array($status, ['confirmed', 'completed'], true)) {
      return 'paid';
    }
    if ($status === 'cancelled') {
      return 'cancelled';
    }
    if ($status === 'pending_payment') {
      return 'pending';
    }
    return 'unpaid';
  }

  private static function resolve_agent_ids(array $slugs, array $agent_ids_by_slug): array {
    $ids = [];
    foreach ($slugs as $slug) {
      $slug = sanitize_key((string)$slug);
      if ($slug === '' || empty($agent_ids_by_slug[$slug])) {
        continue;
      }
      $ids[] = (int)$agent_ids_by_slug[$slug];
    }
    return array_values(array_unique(array_filter($ids)));
  }

  private static function pick_random_ids(array $ids, int $count): array {
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
    if (empty($ids) || $count <= 0) {
      return [];
    }
    if (count($ids) <= $count) {
      return $ids;
    }
    shuffle($ids);
    return array_slice($ids, 0, $count);
  }

  private static function expand_blueprints(array $base, int $count, string $fallback_prefix): array {
    if ($count <= 0) {
      return [];
    }
    if (empty($base)) {
      $base = [['name' => $fallback_prefix, 'slug' => sanitize_title($fallback_prefix)]];
    }

    $expanded = [];
    $base_count = count($base);
    for ($i = 0; $i < $count; $i++) {
      $source = $base[$i % $base_count];
      $copy = is_array($source) ? $source : [];
      if ($i >= $base_count) {
        if (!empty($copy['name'])) {
          $copy['name'] = trim((string)$copy['name'] . ' ' . ($i + 1));
        }
        if (!empty($copy['slug'])) {
          $copy['slug'] = sanitize_key((string)$copy['slug'] . '-' . ($i + 1));
        }
        if (!empty($copy['email_local'])) {
          $copy['email_local'] = sanitize_title((string)$copy['email_local'] . '.' . ($i + 1));
        }
      }
      $expanded[] = $copy;
    }
    return $expanded;
  }

  private static function demo_phone(string $prefix, int $bucket, int $index): string {
    return '+' . $prefix . str_pad((string)($bucket * 1000000 + $index), 8, '0', STR_PAD_LEFT);
  }

  private static function preset_catalog(): array {
    return [
      'salon' => [
        'label' => 'Salon and Beauty Studio',
        'summary' => 'Showcase team-based services, add-ons, locations, promos, and high-frequency booking flow.',
        'categories' => [
          ['slug' => 'hair', 'name' => 'Hair Services', 'description' => 'Cuts, styling, and color sessions.'],
          ['slug' => 'nails', 'name' => 'Nail Care', 'description' => 'Manicures, pedicures, and finishing touches.'],
          ['slug' => 'spa', 'name' => 'Spa Treatments', 'description' => 'Facials and treatment add-ons.'],
        ],
        'locations' => [
          ['slug' => 'downtown-studio', 'name' => 'Downtown Studio', 'address' => '12 Market Street'],
          ['slug' => 'uptown-studio', 'name' => 'Uptown Studio', 'address' => '88 Maple Avenue'],
        ],
        'agents' => [
          ['slug' => 'ava-lopez', 'first_name' => 'Ava', 'last_name' => 'Lopez', 'email_local' => 'ava.lopez'],
          ['slug' => 'mia-jensen', 'first_name' => 'Mia', 'last_name' => 'Jensen', 'email_local' => 'mia.jensen'],
          ['slug' => 'sofia-brown', 'first_name' => 'Sofia', 'last_name' => 'Brown', 'email_local' => 'sofia.brown'],
          ['slug' => 'ella-khan', 'first_name' => 'Ella', 'last_name' => 'Khan', 'email_local' => 'ella.khan'],
        ],
        'services' => [
          ['slug' => 'signature-haircut', 'name' => 'Signature Haircut', 'category_slug' => 'hair', 'duration_minutes' => 45, 'price_cents' => 6500, 'description' => 'Consultation, haircut, and finish.', 'agent_slugs' => ['ava-lopez', 'mia-jensen'], 'location_slugs' => ['downtown-studio', 'uptown-studio']],
          ['slug' => 'balayage-refresh', 'name' => 'Balayage Refresh', 'category_slug' => 'hair', 'duration_minutes' => 120, 'price_cents' => 14500, 'description' => 'Refresh color with toner and finish.', 'agent_slugs' => ['ava-lopez', 'sofia-brown'], 'location_slugs' => ['downtown-studio']],
          ['slug' => 'spa-manicure', 'name' => 'Spa Manicure', 'category_slug' => 'nails', 'duration_minutes' => 50, 'price_cents' => 5200, 'description' => 'Nail shaping, cuticle care, and polish.', 'agent_slugs' => ['ella-khan', 'mia-jensen'], 'location_slugs' => ['uptown-studio']],
          ['slug' => 'glow-facial', 'name' => 'Glow Facial', 'category_slug' => 'spa', 'duration_minutes' => 60, 'price_cents' => 7800, 'description' => 'Deep cleansing and hydration treatment.', 'agent_slugs' => ['sofia-brown', 'ella-khan'], 'location_slugs' => ['downtown-studio']],
        ],
        'extras' => [
          ['name' => 'Deep Conditioning', 'service_slug' => 'signature-haircut', 'price' => 18, 'duration_min' => 15, 'description' => 'Repair and shine treatment.'],
          ['name' => 'Nail Art Upgrade', 'service_slug' => 'spa-manicure', 'price' => 12, 'duration_min' => 10, 'description' => 'Accent design for one set.'],
          ['name' => 'LED Mask Add-On', 'service_slug' => 'glow-facial', 'price' => 20, 'duration_min' => 15, 'description' => 'Calming light therapy finish.'],
        ],
        'promo_codes' => [
          ['code' => 'GLOW10', 'type' => 'percent', 'amount' => 10, 'min_total' => 60],
          ['code' => 'WELCOME25', 'type' => 'fixed', 'amount' => 25, 'min_total' => 125],
        ],
        'customers' => [
          ['first_name' => 'Emma', 'last_name' => 'Taylor', 'email_local' => 'emma.taylor'],
          ['first_name' => 'Liam', 'last_name' => 'Nguyen', 'email_local' => 'liam.nguyen'],
          ['first_name' => 'Olivia', 'last_name' => 'Santos', 'email_local' => 'olivia.santos'],
          ['first_name' => 'Noah', 'last_name' => 'Patel', 'email_local' => 'noah.patel'],
          ['first_name' => 'Chloe', 'last_name' => 'Meyer', 'email_local' => 'chloe.meyer'],
        ],
        'booking_statuses' => ['confirmed', 'confirmed', 'pending', 'completed', 'cancelled'],
        'payment_methods' => ['cash', 'stripe', 'paypal'],
        'booking_notes' => ['Color consultation requested.', 'Prefers afternoon slots.', 'Returning customer package.', 'Requested quiet room if available.'],
        'seeded_features' => ['Categories', 'Locations', 'Service extras', 'Promo codes', 'Themed bookings'],
        'next_steps' => ['Open Services to review durations, pricing, and team assignments.', 'Check Locations to confirm multi-branch staff mapping.', 'Review Bookings and Promo Codes to validate the seeded salon scenario.'],
        'pro_highlights' => ['Recurring beauty packages', 'SMS reminders before appointments', 'Agent dashboard for staff schedules', 'Deposits for premium color sessions'],
      ],
      'clinic' => [
        'label' => 'Clinic and Practice',
        'summary' => 'Seed structured services, multiple practitioners, and front-desk style appointment management.',
        'categories' => [
          ['slug' => 'consultation', 'name' => 'Consultations', 'description' => 'Initial assessments and follow-ups.'],
          ['slug' => 'therapy', 'name' => 'Therapies', 'description' => 'Treatment and procedure sessions.'],
          ['slug' => 'wellness', 'name' => 'Wellness Checks', 'description' => 'Routine maintenance appointments.'],
        ],
        'locations' => [
          ['slug' => 'main-clinic', 'name' => 'Main Clinic', 'address' => '47 Health Avenue'],
          ['slug' => 'north-wing', 'name' => 'North Wing', 'address' => '47 Health Avenue, Suite B'],
        ],
        'agents' => [
          ['slug' => 'dr-owen', 'first_name' => 'Owen', 'last_name' => 'Brooks', 'email_local' => 'owen.brooks'],
          ['slug' => 'dr-aisha', 'first_name' => 'Aisha', 'last_name' => 'Rahman', 'email_local' => 'aisha.rahman'],
          ['slug' => 'lisa-ward', 'first_name' => 'Lisa', 'last_name' => 'Ward', 'email_local' => 'lisa.ward'],
        ],
        'services' => [
          ['slug' => 'initial-assessment', 'name' => 'Initial Assessment', 'category_slug' => 'consultation', 'duration_minutes' => 40, 'price_cents' => 8900, 'description' => 'New patient intake and assessment.', 'agent_slugs' => ['dr-owen', 'dr-aisha'], 'location_slugs' => ['main-clinic']],
          ['slug' => 'follow-up-visit', 'name' => 'Follow-Up Visit', 'category_slug' => 'consultation', 'duration_minutes' => 25, 'price_cents' => 5900, 'description' => 'Progress review and care updates.', 'agent_slugs' => ['dr-owen', 'dr-aisha', 'lisa-ward'], 'location_slugs' => ['main-clinic', 'north-wing']],
          ['slug' => 'therapy-session', 'name' => 'Therapy Session', 'category_slug' => 'therapy', 'duration_minutes' => 60, 'price_cents' => 9500, 'description' => 'Guided therapy or treatment session.', 'agent_slugs' => ['lisa-ward'], 'location_slugs' => ['north-wing']],
          ['slug' => 'wellness-check', 'name' => 'Wellness Check', 'category_slug' => 'wellness', 'duration_minutes' => 30, 'price_cents' => 4900, 'description' => 'Routine health and maintenance visit.', 'agent_slugs' => ['dr-aisha', 'lisa-ward'], 'location_slugs' => ['main-clinic']],
        ],
        'extras' => [
          ['name' => 'Priority Report Copy', 'service_slug' => 'initial-assessment', 'price' => 22, 'duration_min' => 0, 'description' => 'Printed and emailed summary report.'],
          ['name' => 'Home Exercise Plan', 'service_slug' => 'therapy-session', 'price' => 15, 'duration_min' => 5, 'description' => 'Take-home follow-up guide.'],
        ],
        'promo_codes' => [
          ['code' => 'CHECKIN15', 'type' => 'percent', 'amount' => 15, 'min_total' => 75],
          ['code' => 'NEWPATIENT20', 'type' => 'fixed', 'amount' => 20, 'min_total' => 90],
        ],
        'customers' => [
          ['first_name' => 'Mason', 'last_name' => 'Carter', 'email_local' => 'mason.carter'],
          ['first_name' => 'Sophia', 'last_name' => 'Mills', 'email_local' => 'sophia.mills'],
          ['first_name' => 'Ethan', 'last_name' => 'Ng', 'email_local' => 'ethan.ng'],
          ['first_name' => 'Grace', 'last_name' => 'Keller', 'email_local' => 'grace.keller'],
        ],
        'booking_statuses' => ['confirmed', 'confirmed', 'pending', 'completed'],
        'payment_methods' => ['cash', 'stripe', 'woocommerce'],
        'booking_notes' => ['Requested front-desk callback.', 'Needs morning follow-up window.', 'Prefers practitioner continuity.'],
        'seeded_features' => ['Structured services', 'Multiple practitioners', 'Locations', 'Promo codes', 'Patient-style bookings'],
        'next_steps' => ['Review practitioner assignments under Agents and Services.', 'Open Bookings to inspect front-desk style scheduling data.', 'Check Locations to see clinic room distribution.'],
        'pro_highlights' => ['Reminder automations', 'Google and Outlook calendar sync', 'Advanced staff permissions', 'Invoice generation for practice workflows'],
      ],
      'coach' => [
        'label' => 'Coaching and Consulting',
        'summary' => 'Highlight session types, online consult flow, and flexible booking journeys for solo or team coaching.',
        'categories' => [
          ['slug' => 'strategy', 'name' => 'Strategy Sessions', 'description' => 'Planning and goal-setting calls.'],
          ['slug' => 'accountability', 'name' => 'Accountability', 'description' => 'Recurring check-ins and progress reviews.'],
          ['slug' => 'intensive', 'name' => 'Intensives', 'description' => 'Longer premium workshops.'],
        ],
        'locations' => [
          ['slug' => 'online', 'name' => 'Online Studio', 'address' => 'Remote session room'],
          ['slug' => 'hq-office', 'name' => 'HQ Office', 'address' => '9 Bridge Lane'],
        ],
        'agents' => [
          ['slug' => 'nora-hale', 'first_name' => 'Nora', 'last_name' => 'Hale', 'email_local' => 'nora.hale'],
          ['slug' => 'jack-li', 'first_name' => 'Jack', 'last_name' => 'Li', 'email_local' => 'jack.li'],
        ],
        'services' => [
          ['slug' => 'clarity-call', 'name' => 'Clarity Call', 'category_slug' => 'strategy', 'duration_minutes' => 30, 'price_cents' => 4500, 'description' => 'Short strategy discovery call.', 'agent_slugs' => ['nora-hale', 'jack-li'], 'location_slugs' => ['online']],
          ['slug' => 'weekly-check-in', 'name' => 'Weekly Check-In', 'category_slug' => 'accountability', 'duration_minutes' => 45, 'price_cents' => 6800, 'description' => 'Progress review with action plan.', 'agent_slugs' => ['nora-hale'], 'location_slugs' => ['online', 'hq-office']],
          ['slug' => 'deep-dive-intensive', 'name' => 'Deep Dive Intensive', 'category_slug' => 'intensive', 'duration_minutes' => 120, 'price_cents' => 18000, 'description' => 'Half-day planning intensive.', 'agent_slugs' => ['nora-hale', 'jack-li'], 'location_slugs' => ['hq-office']],
        ],
        'extras' => [
          ['name' => 'Workbook Pack', 'service_slug' => 'deep-dive-intensive', 'price' => 35, 'duration_min' => 0, 'description' => 'Printable planning workbook bundle.'],
          ['name' => 'Session Recording', 'service_slug' => 'clarity-call', 'price' => 12, 'duration_min' => 0, 'description' => 'Private replay recording link.'],
        ],
        'promo_codes' => [
          ['code' => 'FOCUS10', 'type' => 'percent', 'amount' => 10, 'min_total' => 40],
          ['code' => 'SPRINT50', 'type' => 'fixed', 'amount' => 50, 'min_total' => 150],
        ],
        'customers' => [
          ['first_name' => 'Harper', 'last_name' => 'Cole', 'email_local' => 'harper.cole'],
          ['first_name' => 'Lucas', 'last_name' => 'Price', 'email_local' => 'lucas.price'],
          ['first_name' => 'Amelia', 'last_name' => 'Reed', 'email_local' => 'amelia.reed'],
          ['first_name' => 'Daniel', 'last_name' => 'Stone', 'email_local' => 'daniel.stone'],
        ],
        'booking_statuses' => ['confirmed', 'confirmed', 'pending', 'completed'],
        'payment_methods' => ['stripe', 'paypal'],
        'booking_notes' => ['Wants notes shared after the call.', 'Remote-only client.', 'Preparing for quarterly planning sprint.'],
        'seeded_features' => ['Session categories', 'Online/offline locations', 'Add-ons', 'Promos', 'Consulting bookings'],
        'next_steps' => ['Inspect Services for online and in-person session types.', 'Open Bookings to review a consulting-style pipeline.', 'Use the booking form to test a remote consultation flow.'],
        'pro_highlights' => ['Zoom and Google Meet links', 'Recurring accountability series', 'Payment links for follow-ups', 'Timezone-aware client booking'],
      ],
      'rental' => [
        'label' => 'Rental and Reservation',
        'summary' => 'Model inventory-style reservations with locations, upsells, and reservation follow-up workflows.',
        'categories' => [
          ['slug' => 'equipment', 'name' => 'Equipment Rentals', 'description' => 'Daily-use equipment and kits.'],
          ['slug' => 'spaces', 'name' => 'Room and Space Hire', 'description' => 'Private rooms and event spaces.'],
          ['slug' => 'support', 'name' => 'Support Services', 'description' => 'Setup, delivery, and assistant time.'],
        ],
        'locations' => [
          ['slug' => 'warehouse', 'name' => 'Central Warehouse', 'address' => '24 Logistics Road'],
          ['slug' => 'event-hub', 'name' => 'Event Hub', 'address' => '3 Harbor Plaza'],
        ],
        'agents' => [
          ['slug' => 'leo-ross', 'first_name' => 'Leo', 'last_name' => 'Ross', 'email_local' => 'leo.ross'],
          ['slug' => 'maya-ford', 'first_name' => 'Maya', 'last_name' => 'Ford', 'email_local' => 'maya.ford'],
          ['slug' => 'erin-day', 'first_name' => 'Erin', 'last_name' => 'Day', 'email_local' => 'erin.day'],
        ],
        'services' => [
          ['slug' => 'camera-kit', 'name' => 'Camera Kit Reservation', 'category_slug' => 'equipment', 'duration_minutes' => 60, 'price_cents' => 12500, 'description' => 'Reserve pickup and return for camera kit.', 'agent_slugs' => ['leo-ross', 'maya-ford'], 'location_slugs' => ['warehouse']],
          ['slug' => 'meeting-room', 'name' => 'Meeting Room Booking', 'category_slug' => 'spaces', 'duration_minutes' => 90, 'price_cents' => 9800, 'description' => 'Book a private room and access support.', 'agent_slugs' => ['erin-day'], 'location_slugs' => ['event-hub']],
          ['slug' => 'event-setup', 'name' => 'Event Setup Support', 'category_slug' => 'support', 'duration_minutes' => 120, 'price_cents' => 15500, 'description' => 'On-site support and setup assistance.', 'agent_slugs' => ['maya-ford', 'erin-day'], 'location_slugs' => ['warehouse', 'event-hub']],
        ],
        'extras' => [
          ['name' => 'Delivery Service', 'service_slug' => 'camera-kit', 'price' => 45, 'duration_min' => 0, 'description' => 'Door-to-door delivery add-on.'],
          ['name' => 'Refreshments Package', 'service_slug' => 'meeting-room', 'price' => 65, 'duration_min' => 0, 'description' => 'Tea, coffee, and snacks.'],
        ],
        'promo_codes' => [
          ['code' => 'RESERVE10', 'type' => 'percent', 'amount' => 10, 'min_total' => 100],
          ['code' => 'EVENT75', 'type' => 'fixed', 'amount' => 75, 'min_total' => 250],
        ],
        'customers' => [
          ['first_name' => 'Zoe', 'last_name' => 'Bennett', 'email_local' => 'zoe.bennett'],
          ['first_name' => 'Caleb', 'last_name' => 'Hughes', 'email_local' => 'caleb.hughes'],
          ['first_name' => 'Layla', 'last_name' => 'Young', 'email_local' => 'layla.young'],
          ['first_name' => 'Wyatt', 'last_name' => 'Grant', 'email_local' => 'wyatt.grant'],
        ],
        'booking_statuses' => ['confirmed', 'pending_payment', 'confirmed', 'cancelled'],
        'payment_methods' => ['woocommerce', 'stripe', 'cash'],
        'booking_notes' => ['Requires pickup instructions.', 'Needs invoice for company reimbursement.', 'Awaiting final headcount.'],
        'seeded_features' => ['Reservation services', 'Locations', 'Support add-ons', 'Promo codes', 'Mixed booking statuses'],
        'next_steps' => ['Review Services for rental-style pricing and durations.', 'Inspect Locations and Bookings for warehouse and venue flow.', 'Use Promo Codes to test discount handling on larger reservations.'],
        'pro_highlights' => ['Deposits and partial payments', 'Refund handling for cancellations', 'Extra payment gateway options', 'Automated reminder sequences before pickup'],
      ],
      'consultation' => [
        'label' => 'Consultation and Professional Services',
        'summary' => 'Provide a neutral business scenario with categories, locations, extras, promos, and mixed booking outcomes.',
        'categories' => [
          ['slug' => 'discovery', 'name' => 'Discovery', 'description' => 'Introductory and scoping sessions.'],
          ['slug' => 'delivery', 'name' => 'Delivery Sessions', 'description' => 'Working sessions and review calls.'],
          ['slug' => 'support', 'name' => 'Support', 'description' => 'Advisory and retained support time.'],
        ],
        'locations' => [
          ['slug' => 'hq', 'name' => 'Head Office', 'address' => '18 King Street'],
          ['slug' => 'remote-room', 'name' => 'Remote Room', 'address' => 'Virtual meeting space'],
        ],
        'agents' => [
          ['slug' => 'alex-moore', 'first_name' => 'Alex', 'last_name' => 'Moore', 'email_local' => 'alex.moore'],
          ['slug' => 'priya-shah', 'first_name' => 'Priya', 'last_name' => 'Shah', 'email_local' => 'priya.shah'],
          ['slug' => 'jonas-lund', 'first_name' => 'Jonas', 'last_name' => 'Lund', 'email_local' => 'jonas.lund'],
        ],
        'services' => [
          ['slug' => 'discovery-call', 'name' => 'Discovery Call', 'category_slug' => 'discovery', 'duration_minutes' => 30, 'price_cents' => 3500, 'description' => 'Scope goals and define the next step.', 'agent_slugs' => ['alex-moore', 'priya-shah'], 'location_slugs' => ['remote-room']],
          ['slug' => 'strategy-session', 'name' => 'Strategy Session', 'category_slug' => 'delivery', 'duration_minutes' => 60, 'price_cents' => 9200, 'description' => 'Focused planning and advisory work.', 'agent_slugs' => ['alex-moore', 'jonas-lund'], 'location_slugs' => ['hq', 'remote-room']],
          ['slug' => 'implementation-review', 'name' => 'Implementation Review', 'category_slug' => 'support', 'duration_minutes' => 45, 'price_cents' => 7600, 'description' => 'Review progress and unblock delivery.', 'agent_slugs' => ['priya-shah', 'jonas-lund'], 'location_slugs' => ['hq']],
        ],
        'extras' => [
          ['name' => 'Summary Notes', 'service_slug' => 'discovery-call', 'price' => 10, 'duration_min' => 0, 'description' => 'Written recap after the session.'],
          ['name' => 'Action Plan Template', 'service_slug' => 'strategy-session', 'price' => 18, 'duration_min' => 0, 'description' => 'Editable plan and handoff document.'],
        ],
        'promo_codes' => [
          ['code' => 'PLAN15', 'type' => 'percent', 'amount' => 15, 'min_total' => 60],
          ['code' => 'KICKOFF30', 'type' => 'fixed', 'amount' => 30, 'min_total' => 100],
        ],
        'customers' => [
          ['first_name' => 'Isla', 'last_name' => 'Martin', 'email_local' => 'isla.martin'],
          ['first_name' => 'Benjamin', 'last_name' => 'White', 'email_local' => 'benjamin.white'],
          ['first_name' => 'Lily', 'last_name' => 'Evans', 'email_local' => 'lily.evans'],
          ['first_name' => 'Samuel', 'last_name' => 'Green', 'email_local' => 'samuel.green'],
          ['first_name' => 'Mila', 'last_name' => 'Scott', 'email_local' => 'mila.scott'],
        ],
        'booking_statuses' => ['confirmed', 'pending', 'completed', 'confirmed', 'cancelled'],
        'payment_methods' => ['stripe', 'paypal', 'cash'],
        'booking_notes' => ['Needs proposal follow-up.', 'Remote session only.', 'Wants recording shared after review.', 'Potential upsell to monthly support.'],
        'seeded_features' => ['Categories', 'Locations', 'Service extras', 'Promo codes', 'Mixed bookings'],
        'next_steps' => ['Open Services and Extras to review a professional-services catalog.', 'Inspect Bookings for pending, confirmed, completed, and cancelled examples.', 'Use the booking widget to test a clean neutral consultation journey.'],
        'pro_highlights' => ['Calendar sync for consultants', 'Meeting-link automation', 'CRM and Mailchimp follow-up', 'Payment links and recurring support plans'],
      ],
    ];
  }
}
