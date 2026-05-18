<?php
defined('ABSPATH') || exit;

final class POINTLYBOOKING_FunnelAnalytics_Helper {
  private const OPTION_KEY = 'pointlybooking_funnel_analytics_v1';
  private const MAX_DAYS = 45;
  private const MAX_DRAFTS = 40;
  private const MAX_ABANDONED = 40;
  private const DRAFT_TTL = 259200; // 72 hours
  private const EVENT_KEYS = [
    'session_started',
    'modal_closed',
    'step_viewed',
    'step_completed',
    'step_back',
    'payment_method_selected',
    'booking_submitted',
    'booking_confirmed',
    'resume_restored',
    'draft_discarded',
    'abandoned_captured',
  ];
  private const STEP_KEYS = [
    'location',
    'category',
    'service',
    'extras',
    'agent',
    'datetime',
    'customer',
    'review',
    'payment',
    'confirmation',
  ];
  private const PAYMENT_METHODS = ['cash', 'free', 'woocommerce', 'stripe', 'paypal'];

  private static function default_state(): array {
    return [
      'version' => 1,
      'days' => [],
      'drafts' => [],
      'abandoned' => [],
      'updated_at' => current_time('mysql'),
    ];
  }

  private static function now_ts(): int {
    return time();
  }

  private static function load_state(): array {
    $state = get_option(self::OPTION_KEY, []);
    if (!is_array($state)) {
      $state = [];
    }

    $state = wp_parse_args($state, self::default_state());
    $state['days'] = is_array($state['days']) ? $state['days'] : [];
    $state['drafts'] = is_array($state['drafts']) ? $state['drafts'] : [];
    $state['abandoned'] = is_array($state['abandoned']) ? $state['abandoned'] : [];

    self::prune_state($state);
    return $state;
  }

  private static function save_state(array $state): void {
    $state['updated_at'] = current_time('mysql');
    update_option(self::OPTION_KEY, $state, false);
  }

  private static function prune_state(array &$state): void {
    if (!is_array($state['days'] ?? null)) {
      $state['days'] = [];
    }
    if (!is_array($state['drafts'] ?? null)) {
      $state['drafts'] = [];
    }
    if (!is_array($state['abandoned'] ?? null)) {
      $state['abandoned'] = [];
    }

    krsort($state['days']);
    $state['days'] = array_slice($state['days'], 0, self::MAX_DAYS, true);
    ksort($state['days']);

    $now = self::now_ts();
    $drafts = [];
    foreach ($state['drafts'] as $token => $draft) {
      if (!is_array($draft)) {
        continue;
      }
      $expires_at = isset($draft['expires_at_ts']) ? (int)$draft['expires_at_ts'] : 0;
      if ($expires_at > 0 && $expires_at < $now) {
        continue;
      }
      $clean_token = self::sanitize_token((string)$token);
      if ($clean_token === '') {
        continue;
      }
      $drafts[$clean_token] = $draft;
      if (count($drafts) >= self::MAX_DRAFTS) {
        break;
      }
    }
    $state['drafts'] = $drafts;

    $abandoned = [];
    foreach ($state['abandoned'] as $entry) {
      if (!is_array($entry)) {
        continue;
      }
      $captured_ts = isset($entry['captured_at_ts']) ? (int)$entry['captured_at_ts'] : 0;
      if ($captured_ts > 0 && ($captured_ts + self::DRAFT_TTL) < $now) {
        continue;
      }
      $abandoned[] = $entry;
      if (count($abandoned) >= self::MAX_ABANDONED) {
        break;
      }
    }
    $state['abandoned'] = $abandoned;
  }

  private static function empty_day_bucket(): array {
    return [
      'sessions_started' => 0,
      'modal_closed' => 0,
      'booking_submitted' => 0,
      'booking_confirmed' => 0,
      'resume_restored' => 0,
      'draft_discarded' => 0,
      'abandoned_captured' => 0,
      'step_views' => [],
      'step_completions' => [],
      'step_backs' => [],
      'payment_methods' => [],
    ];
  }

  private static function &day_bucket(array &$state, string $day_key): array {
    if (!isset($state['days'][$day_key]) || !is_array($state['days'][$day_key])) {
      $state['days'][$day_key] = self::empty_day_bucket();
    }

    foreach (self::empty_day_bucket() as $key => $default) {
      if (!array_key_exists($key, $state['days'][$day_key])) {
        $state['days'][$day_key][$key] = $default;
      }
    }

    return $state['days'][$day_key];
  }

  private static function sanitize_event(string $event): string {
    $key = sanitize_key($event);
    return in_array($key, self::EVENT_KEYS, true) ? $key : '';
  }

  private static function sanitize_step(string $step): string {
    $key = sanitize_key($step);
    return in_array($key, self::STEP_KEYS, true) ? $key : '';
  }

  private static function sanitize_payment_method(string $method): string {
    $key = sanitize_key($method);
    return in_array($key, self::PAYMENT_METHODS, true) ? $key : '';
  }

  private static function sanitize_token(string $token): string {
    $clean = preg_replace('/[^A-Za-z0-9]/', '', $token);
    return is_string($clean) ? substr($clean, 0, 48) : '';
  }

  private static function sanitize_text($value, int $max = 255): string {
    $text = sanitize_text_field((string)$value);
    return mb_substr($text, 0, $max);
  }

  private static function sanitize_textarea($value, int $max = 1000): string {
    $text = sanitize_textarea_field((string)$value);
    return mb_substr($text, 0, $max);
  }

  private static function sanitize_numeric($value): ?float {
    if ($value === null || $value === '') {
      return null;
    }
    if (!is_numeric($value)) {
      return null;
    }
    return (float)$value;
  }

  private static function sanitize_boolean($value): bool {
    return !empty($value);
  }

  private static function sanitize_answers($value, int $depth = 0) {
    if ($depth > 4) {
      return null;
    }

    if (is_bool($value)) {
      return $value;
    }
    if (is_int($value) || is_float($value)) {
      return $value;
    }
    if (is_string($value)) {
      return self::sanitize_textarea($value, 2000);
    }
    if (is_array($value)) {
      $out = [];
      $count = 0;
      foreach ($value as $key => $item) {
        if ($count >= 50) {
          break;
        }
        if (is_string($key) && strncmp($key, '__', 2) === 0) {
          continue;
        }
        $clean_item = self::sanitize_answers($item, $depth + 1);
        if ($clean_item === null) {
          continue;
        }
        $safe_key = is_int($key) ? $key : self::sanitize_text((string)$key, 80);
        $out[$safe_key] = $clean_item;
        $count++;
      }
      return $out;
    }

    return null;
  }

  private static function sanitize_id_list($value): array {
    if (!is_array($value)) {
      return [];
    }
    $out = [];
    foreach ($value as $item) {
      $id = absint($item);
      if ($id > 0) {
        $out[] = $id;
      }
      if (count($out) >= 20) {
        break;
      }
    }
    return array_values(array_unique($out));
  }

  private static function sanitize_url(string $value): string {
    $url = esc_url_raw($value);
    return $url ?: '';
  }

  private static function sanitize_resume_step(string $value): string {
    $step = self::sanitize_step($value);
    if ($step === 'payment' || $step === 'confirmation') {
      return 'review';
    }
    return $step;
  }

  private static function sanitize_draft_snapshot(array $payload): array {
    $draft = is_array($payload['draft'] ?? null) ? $payload['draft'] : [];
    $answers = self::sanitize_answers($draft['answers'] ?? []);
    $customer_name = trim(self::sanitize_text(($draft['customer_first_name'] ?? '') . ' ' . ($draft['customer_last_name'] ?? ''), 120));
    if ($customer_name === '') {
      $customer_name = self::sanitize_text($draft['customer_name'] ?? '', 120);
    }

    return [
      'step_key' => self::sanitize_resume_step((string)($draft['step_key'] ?? '')),
      'location_id' => absint($draft['location_id'] ?? 0),
      'category_ids' => self::sanitize_id_list($draft['category_ids'] ?? []),
      'service_id' => absint($draft['service_id'] ?? 0),
      'extra_ids' => self::sanitize_id_list($draft['extra_ids'] ?? []),
      'agent_id' => absint($draft['agent_id'] ?? 0),
      'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($draft['date'] ?? '')) ? (string)$draft['date'] : '',
      'slot' => [
        'start_time' => preg_match('/^\d{2}:\d{2}$/', (string)($draft['slot']['start_time'] ?? '')) ? (string)$draft['slot']['start_time'] : '',
        'end_time' => preg_match('/^\d{2}:\d{2}$/', (string)($draft['slot']['end_time'] ?? '')) ? (string)$draft['slot']['end_time'] : '',
      ],
      'payment_method' => self::sanitize_payment_method((string)($draft['payment_method'] ?? '')),
      'answers' => is_array($answers) ? $answers : [],
      'customer_email' => sanitize_email($draft['customer_email'] ?? ''),
      'customer_phone' => self::sanitize_text($draft['customer_phone'] ?? '', 80),
      'customer_name' => $customer_name,
      'customer_first_name' => self::sanitize_text($draft['customer_first_name'] ?? '', 80),
      'customer_last_name' => self::sanitize_text($draft['customer_last_name'] ?? '', 80),
      'service_name' => self::sanitize_text($draft['service_name'] ?? '', 120),
      'agent_name' => self::sanitize_text($draft['agent_name'] ?? '', 120),
      'total_label' => self::sanitize_text($draft['total_label'] ?? '', 80),
      'total_value' => self::sanitize_numeric($draft['total_value'] ?? null),
      'source_url' => self::sanitize_url((string)($payload['source_url'] ?? ($draft['source_url'] ?? ''))),
      'saved_at_ts' => self::now_ts(),
    ];
  }

  private static function build_resume_url(string $source_url, string $token): string {
    $fallback = home_url('/');
    $base = $source_url !== '' ? wp_validate_redirect($source_url, $fallback) : $fallback;
    $base = remove_query_arg([
      'pointlybooking_payment',
      'booking_id',
      'token',
      'key',
      'pointlybooking_resume',
    ], $base);
    return add_query_arg(['pointlybooking_resume' => $token], $base);
  }

  private static function find_existing_draft_token(array $state, array $snapshot, string $session_id): string {
    $email = sanitize_email($snapshot['customer_email'] ?? '');
    $service_id = absint($snapshot['service_id'] ?? 0);
    $now = self::now_ts();
    foreach ($state['drafts'] as $token => $draft) {
      if (!is_array($draft)) {
        continue;
      }
      $matches_session = $session_id !== '' && (($draft['session_id'] ?? '') === $session_id);
      $matches_email = $email !== '' && sanitize_email($draft['customer_email'] ?? '') === $email;
      $recent = isset($draft['saved_at_ts']) ? ((int)$draft['saved_at_ts'] + 21600 > $now) : false;
      $same_service = $service_id > 0 && absint($draft['service_id'] ?? 0) === $service_id;
      if ($matches_session || ($matches_email && ($same_service || $recent))) {
        return self::sanitize_token((string)$token);
      }
    }
    return '';
  }

  private static function capture_abandoned_draft(array &$state, array $payload): array {
    $snapshot = self::sanitize_draft_snapshot($payload);
    $email = sanitize_email($snapshot['customer_email'] ?? '');
    if ($email === '') {
      return [];
    }

    $session_id = self::sanitize_text($payload['session_id'] ?? '', 80);
    $token = self::sanitize_token((string)($payload['resume_token'] ?? ''));
    if ($token === '') {
      $token = self::find_existing_draft_token($state, $snapshot, $session_id);
    }
    if ($token === '') {
      $token = self::sanitize_token(wp_generate_password(24, false, false));
    }

    $resume_url = self::build_resume_url((string)($snapshot['source_url'] ?? ''), $token);
    $now_ts = self::now_ts();
    $captured_at = current_time('mysql');

    $draft = array_merge($snapshot, [
      'token' => $token,
      'session_id' => $session_id,
      'resume_url' => $resume_url,
      'abandonment_stage' => $snapshot['step_key'] ?: self::sanitize_step((string)($payload['step_key'] ?? '')),
      'captured_at' => $captured_at,
      'captured_at_ts' => $now_ts,
      'expires_at' => gmdate('c', $now_ts + self::DRAFT_TTL),
      'expires_at_ts' => $now_ts + self::DRAFT_TTL,
    ]);

    $state['drafts'][$token] = $draft;

    $summary = [
      'token' => $token,
      'resume_url' => $resume_url,
      'customer_name' => $draft['customer_name'] ?? '',
      'customer_email' => $email,
      'customer_phone' => $draft['customer_phone'] ?? '',
      'service_name' => $draft['service_name'] ?? '',
      'agent_name' => $draft['agent_name'] ?? '',
      'step_key' => $draft['abandonment_stage'] ?? '',
      'total_label' => $draft['total_label'] ?? '',
      'source_url' => $draft['source_url'] ?? '',
      'captured_at' => $captured_at,
      'captured_at_ts' => $now_ts,
    ];

    $abandoned = [];
    $abandoned[] = $summary;
    foreach ($state['abandoned'] as $entry) {
      if (!is_array($entry)) {
        continue;
      }
      if (($entry['token'] ?? '') === $token) {
        continue;
      }
      $abandoned[] = $entry;
      if (count($abandoned) >= self::MAX_ABANDONED) {
        break;
      }
    }
    $state['abandoned'] = $abandoned;

    if (class_exists('POINTLYBOOKING_AuditHelper')) {
      POINTLYBOOKING_AuditHelper::log('booking_abandoned', [
        'actor_type' => 'customer',
        'meta' => [
          'customer_email' => $email,
          'service_name' => $draft['service_name'] ?? '',
          'step_key' => $draft['abandonment_stage'] ?? '',
          'resume_url' => $resume_url,
        ],
      ]);
    }

    self::run_recovery_workflows($draft);

    return [
      'resume_token' => $token,
      'resume_url' => $resume_url,
    ];
  }

  private static function run_recovery_workflows(array $draft): void {
    if (!function_exists('pointlybooking_run_workflows')) {
      return;
    }

    $customer_name = trim((string)($draft['customer_name'] ?? ''));
    $parts = preg_split('/\s+/', $customer_name);
    $first_name = (string)($draft['customer_first_name'] ?? ($parts[0] ?? ''));
    $last_name = (string)($draft['customer_last_name'] ?? (count($parts) > 1 ? trim(implode(' ', array_slice($parts, 1))) : ''));

    $total = $draft['total_value'];
    if ($total === null && ($draft['total_label'] ?? '') !== '') {
      $total = self::sanitize_numeric(preg_replace('/[^0-9.,-]/', '', (string)$draft['total_label']));
    }

    pointlybooking_run_workflows('booking_abandoned', [
      'event_key' => 'booking_abandoned',
      'entity_type' => 'booking_abandonment',
      'entity_id' => 0,
      'customer' => [
        'first_name' => $first_name,
        'last_name' => $last_name,
        'name' => $customer_name,
        'email' => (string)($draft['customer_email'] ?? ''),
        'phone' => (string)($draft['customer_phone'] ?? ''),
      ],
      'service' => [
        'name' => (string)($draft['service_name'] ?? ''),
      ],
      'agent' => [
        'name' => (string)($draft['agent_name'] ?? ''),
      ],
      'pricing' => [
        'total' => $total !== null ? (string)$total : (string)($draft['total_label'] ?? ''),
      ],
      'links' => [
        'resume_url' => (string)($draft['resume_url'] ?? ''),
        'source_url' => (string)($draft['source_url'] ?? ''),
      ],
      'recovery' => [
        'resume_token' => (string)($draft['token'] ?? ''),
        'abandonment_stage' => (string)($draft['abandonment_stage'] ?? ''),
        'abandoned_at' => (string)($draft['captured_at'] ?? current_time('mysql')),
        'resume_url' => (string)($draft['resume_url'] ?? ''),
        'source_url' => (string)($draft['source_url'] ?? ''),
        'total_label' => (string)($draft['total_label'] ?? ''),
      ],
    ]);
  }

  public static function remove_draft(string $token): void {
    $clean_token = self::sanitize_token($token);
    if ($clean_token === '') {
      return;
    }

    $state = self::load_state();
    unset($state['drafts'][$clean_token]);
    $state['abandoned'] = array_values(array_filter($state['abandoned'], static function($entry) use ($clean_token) {
      return !is_array($entry) || (($entry['token'] ?? '') !== $clean_token);
    }));
    self::save_state($state);
  }

  public static function get_draft(string $token): ?array {
    $clean_token = self::sanitize_token($token);
    if ($clean_token === '') {
      return null;
    }

    $state = self::load_state();
    $draft = $state['drafts'][$clean_token] ?? null;
    if (!is_array($draft)) {
      return null;
    }

    return [
      'token' => $clean_token,
      'step_key' => self::sanitize_resume_step((string)($draft['step_key'] ?? '')),
      'location_id' => absint($draft['location_id'] ?? 0),
      'category_ids' => self::sanitize_id_list($draft['category_ids'] ?? []),
      'service_id' => absint($draft['service_id'] ?? 0),
      'extra_ids' => self::sanitize_id_list($draft['extra_ids'] ?? []),
      'agent_id' => absint($draft['agent_id'] ?? 0),
      'date' => (string)($draft['date'] ?? ''),
      'slot' => [
        'start_time' => (string)($draft['slot']['start_time'] ?? ''),
        'end_time' => (string)($draft['slot']['end_time'] ?? ''),
      ],
      'payment_method' => self::sanitize_payment_method((string)($draft['payment_method'] ?? '')),
      'answers' => is_array($draft['answers'] ?? null) ? $draft['answers'] : [],
      'customer_email' => sanitize_email($draft['customer_email'] ?? ''),
      'customer_phone' => (string)($draft['customer_phone'] ?? ''),
      'customer_name' => (string)($draft['customer_name'] ?? ''),
      'customer_first_name' => (string)($draft['customer_first_name'] ?? ''),
      'customer_last_name' => (string)($draft['customer_last_name'] ?? ''),
      'service_name' => (string)($draft['service_name'] ?? ''),
      'agent_name' => (string)($draft['agent_name'] ?? ''),
      'total_label' => (string)($draft['total_label'] ?? ''),
      'source_url' => (string)($draft['source_url'] ?? ''),
      'resume_url' => (string)($draft['resume_url'] ?? ''),
      'saved_at_ts' => isset($draft['saved_at_ts']) ? (int)$draft['saved_at_ts'] : 0,
      'captured_at' => (string)($draft['captured_at'] ?? ''),
    ];
  }

  public static function record_event(string $event, array $payload = []): array {
    $event_key = self::sanitize_event($event);
    if ($event_key === '') {
      return [];
    }

    $state = self::load_state();
    $day_key = current_time('Y-m-d');
    $day = &self::day_bucket($state, $day_key);
    $result = [];

    switch ($event_key) {
      case 'session_started':
      case 'modal_closed':
      case 'booking_submitted':
      case 'booking_confirmed':
      case 'resume_restored':
      case 'draft_discarded':
      case 'abandoned_captured':
        $day[$event_key] = (int)($day[$event_key] ?? 0) + 1;
        break;
    }

    if ($event_key === 'step_viewed') {
      $step = self::sanitize_step((string)($payload['step_key'] ?? ''));
      if ($step !== '') {
        $day['step_views'][$step] = (int)($day['step_views'][$step] ?? 0) + 1;
      }
    }

    if ($event_key === 'step_completed') {
      $step = self::sanitize_step((string)($payload['step_key'] ?? ''));
      if ($step !== '') {
        $day['step_completions'][$step] = (int)($day['step_completions'][$step] ?? 0) + 1;
      }
    }

    if ($event_key === 'step_back') {
      $step = self::sanitize_step((string)($payload['step_key'] ?? ''));
      if ($step !== '') {
        $day['step_backs'][$step] = (int)($day['step_backs'][$step] ?? 0) + 1;
      }
    }

    if ($event_key === 'payment_method_selected' || $event_key === 'booking_submitted' || $event_key === 'booking_confirmed') {
      $method = self::sanitize_payment_method((string)($payload['payment_method'] ?? ''));
      if ($method !== '') {
        $day['payment_methods'][$method] = (int)($day['payment_methods'][$method] ?? 0) + 1;
      }
    }

    if ($event_key === 'abandoned_captured') {
      $result = self::capture_abandoned_draft($state, $payload);
    }

    if (in_array($event_key, ['booking_submitted', 'booking_confirmed', 'draft_discarded'], true)) {
      $resume_token = self::sanitize_token((string)($payload['resume_token'] ?? ''));
      if ($resume_token !== '') {
        unset($state['drafts'][$resume_token]);
        $state['abandoned'] = array_values(array_filter($state['abandoned'], static function($entry) use ($resume_token) {
          return !is_array($entry) || (($entry['token'] ?? '') !== $resume_token);
        }));
      }
    }

    self::save_state($state);
    return $result;
  }

  public static function dashboard_snapshot(int $days = 30): array {
    $days = max(1, min(self::MAX_DAYS, $days));
    $state = self::load_state();
    $day_keys = array_keys($state['days']);
    rsort($day_keys);
    $day_keys = array_slice($day_keys, 0, $days);

    $summary = [
      'sessions_started' => 0,
      'modal_closed' => 0,
      'booking_submitted' => 0,
      'booking_confirmed' => 0,
      'resume_restored' => 0,
      'draft_discarded' => 0,
      'abandoned_captured' => 0,
      'conversion_rate' => 0,
      'resume_recovery_rate' => 0,
      'steps' => [],
      'payment_methods' => [],
      'recent_abandoned' => array_slice($state['abandoned'], 0, 5),
    ];

    foreach ($day_keys as $day_key) {
      $day = is_array($state['days'][$day_key] ?? null) ? $state['days'][$day_key] : self::empty_day_bucket();
      foreach (['sessions_started', 'modal_closed', 'booking_submitted', 'booking_confirmed', 'resume_restored', 'draft_discarded', 'abandoned_captured'] as $metric) {
        $summary[$metric] += (int)($day[$metric] ?? 0);
      }

      foreach ((array)($day['payment_methods'] ?? []) as $method => $count) {
        $clean_method = self::sanitize_payment_method((string)$method);
        if ($clean_method === '') {
          continue;
        }
        $summary['payment_methods'][$clean_method] = (int)($summary['payment_methods'][$clean_method] ?? 0) + (int)$count;
      }

      foreach (self::STEP_KEYS as $step_key) {
        $views = (int)(($day['step_views'][$step_key] ?? 0));
        $completed = (int)(($day['step_completions'][$step_key] ?? 0));
        $backs = (int)(($day['step_backs'][$step_key] ?? 0));
        if (!isset($summary['steps'][$step_key])) {
          $summary['steps'][$step_key] = [
            'key' => $step_key,
            'views' => 0,
            'completed' => 0,
            'backs' => 0,
            'drop_off' => 0,
          ];
        }
        $summary['steps'][$step_key]['views'] += $views;
        $summary['steps'][$step_key]['completed'] += $completed;
        $summary['steps'][$step_key]['backs'] += $backs;
      }
    }

    foreach ($summary['steps'] as $step_key => $step) {
      $summary['steps'][$step_key]['drop_off'] = max(0, (int)$step['views'] - (int)$step['completed']);
    }

    if ($summary['sessions_started'] > 0) {
      $summary['conversion_rate'] = round(($summary['booking_submitted'] / $summary['sessions_started']) * 100, 1);
    }
    if ($summary['abandoned_captured'] > 0) {
      $summary['resume_recovery_rate'] = round(($summary['resume_restored'] / $summary['abandoned_captured']) * 100, 1);
    }

    $summary['steps'] = array_values($summary['steps']);
    usort($summary['recent_abandoned'], static function($a, $b) {
      return (int)($b['captured_at_ts'] ?? 0) <=> (int)($a['captured_at_ts'] ?? 0);
    });
    arsort($summary['payment_methods']);

    return $summary;
  }
}

add_filter('pointlybooking_workflow_events', static function($events) {
  if (!is_array($events)) {
    $events = [];
  }
  $events[] = 'booking_abandoned';
  return array_values(array_unique(array_map('sanitize_key', $events)));
});

add_filter('pointlybooking_workflow_context', static function($context, $payload) {
  if (($payload['event_key'] ?? '') !== 'booking_abandoned') {
    return $context;
  }

  if (!is_array($context)) {
    $context = [];
  }

  $recovery = is_array($payload['recovery'] ?? null) ? $payload['recovery'] : [];
  $links = is_array($payload['links'] ?? null) ? $payload['links'] : [];
  $service = is_array($payload['service'] ?? null) ? $payload['service'] : [];
  $agent = is_array($payload['agent'] ?? null) ? $payload['agent'] : [];

  $context['booking_status'] = 'abandoned';
  $context['resume_url'] = (string)($links['resume_url'] ?? ($recovery['resume_url'] ?? ''));
  $context['source_url'] = (string)($links['source_url'] ?? ($recovery['source_url'] ?? ''));
  $context['abandonment_stage'] = (string)($recovery['abandonment_stage'] ?? '');
  $context['abandoned_at'] = (string)($recovery['abandoned_at'] ?? '');
  $context['service_name'] = (string)($service['name'] ?? ($context['service_name'] ?? ''));
  $context['agent_name'] = (string)($agent['name'] ?? ($context['agent_name'] ?? ''));
  $context['resume_token'] = (string)($recovery['resume_token'] ?? '');

  return $context;
}, 10, 2);

add_filter('pointlybooking_workflow_smart_variables', static function($groups, $event_key) {
  if ($event_key !== 'booking_abandoned') {
    return $groups;
  }

  if (!is_array($groups)) {
    $groups = [];
  }

  $groups[] = [
    'label' => __('Recovery', 'pointly-booking'),
    'variables' => [
      ['key' => 'resume_url', 'label' => __('Resume URL', 'pointly-booking')],
      ['key' => 'source_url', 'label' => __('Original page URL', 'pointly-booking')],
      ['key' => 'abandonment_stage', 'label' => __('Abandonment stage', 'pointly-booking')],
      ['key' => 'abandoned_at', 'label' => __('Abandoned at', 'pointly-booking')],
      ['key' => 'resume_token', 'label' => __('Resume token', 'pointly-booking')],
    ],
  ];

  return $groups;
}, 10, 2);
