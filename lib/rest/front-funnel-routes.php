<?php
defined('ABSPATH') || exit;

add_action('rest_api_init', function () {
  register_rest_route('pointly-booking/v1', '/front/funnel/event', [
    'methods' => 'POST',
    'callback' => 'pointlybooking_front_funnel_event',
    'permission_callback' => '__return_true',
  ]);

  register_rest_route('pointly-booking/v1', '/front/funnel/draft', [
    'methods' => 'GET',
    'callback' => 'pointlybooking_front_funnel_draft',
    'permission_callback' => '__return_true',
  ]);
});

function pointlybooking_front_funnel_event(WP_REST_Request $request) {
  $body = $request->get_json_params();
  if (!is_array($body)) {
    $body = [];
  }

  $event = sanitize_key((string)($body['event'] ?? ''));
  if ($event === '') {
    return new WP_Error('pointlybooking_funnel_event_missing', __('Missing event key.', 'pointly-booking'), ['status' => 400]);
  }

  $result = class_exists('POINTLYBOOKING_FunnelAnalytics_Helper')
    ? POINTLYBOOKING_FunnelAnalytics_Helper::record_event($event, $body)
    : [];

  return rest_ensure_response([
    'success' => true,
    'data' => is_array($result) ? $result : [],
  ]);
}

function pointlybooking_front_funnel_draft(WP_REST_Request $request) {
  $token = sanitize_text_field((string)($request->get_param('token') ?? ''));
  if ($token === '') {
    return new WP_Error('pointlybooking_funnel_token_missing', __('Missing resume token.', 'pointly-booking'), ['status' => 400]);
  }

  $draft = class_exists('POINTLYBOOKING_FunnelAnalytics_Helper')
    ? POINTLYBOOKING_FunnelAnalytics_Helper::get_draft($token)
    : null;

  if (!$draft) {
    return new WP_Error('pointlybooking_funnel_draft_missing', __('Resume draft not found or expired.', 'pointly-booking'), ['status' => 404]);
  }

  return rest_ensure_response([
    'success' => true,
    'data' => $draft,
  ]);
}
