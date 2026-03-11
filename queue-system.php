<?php
if (!defined('ABSPATH')) {
    exit;
}
require_once plugin_dir_path(__FILE__) . 'index.php';
define('AI_QUEUE_HANDLER_API_BASE_URL', 'https://boardingai.wpengine.com/?rest_route=/boardingai/v1/queue');
function ai_alt_tags__log_error($message) {
    if (WP_DEBUG === true){
        if (is_array($message) || is_object($message)){
            error_log(print_r($message, true));
        } else {
            error_log($message);
        }
    }
}
function ai_alt_tags__send_post_request($action, $user_id, $images_processed) {
    ai_alt_tags__log_error("Sending count of processed images to queue: $images_processed");
    $response = wp_remote_post(AI_QUEUE_HANDLER_API_BASE_URL, array(
        'body' => array(
            'action' => $action,
            'user_id' => $user_id,
            'images_processed' => $images_processed,
        ),
    ));
    if (is_wp_error($response)) {
        ai_alt_tags__log_error($response->get_error_message());
        return false;
    }
    if (wp_remote_retrieve_response_code($response) !== 200) {
        ai_alt_tags__log_error('Unexpected response code: ' . wp_remote_retrieve_response_code($response));
        return false;
    }
    return $response;
}
function ai_alt_tags__check_queue_status($user_id)
{
    $response = ai_alt_tags__send_post_request('check_queue_status', $user_id, 0);
    if (!$response) {
        return false;
    }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (wp_remote_retrieve_response_code($response) === 200 && isset($body['queue_status']) && isset($body['position'])) {
        return array(
            'queue_status' => $body['queue_status'],
            'position' => $body['position'],
        );
    }
    if (wp_remote_retrieve_response_code($response) === 204) {
        return array(
            'queue_status' => 'empty',
            'position' => 0,
        );
    }
    ai_alt_tags__log_error('Unexpected response body: ' . wp_remote_retrieve_body($response));
    return false;
}
function ai_alt_tags__add_to_queue($user_id) {
    $images_processed = get_option('ai_alt_tags_processed_images_count', 0);
    $response = ai_alt_tags__send_post_request('add_to_queue', $user_id, $images_processed);
    if (!$response) {
        return false;
    }
    $body = json_decode(wp_remote_retrieve_body($response), true);
    if (isset($body['position'])) {
        return $body['position'];
    }
    ai_alt_tags__log_error('Unexpected response body: ' . wp_remote_retrieve_body($response));
    return false;
}
function ai_alt_tags__remove_from_queue($user_id) {
    $images_processed = get_option('ai_alt_tags_processed_images_count', 0);
    $response = ai_alt_tags__send_post_request('remove_from_queue', $user_id, $images_processed);
    if (!$response) {
        return false;
    }
    return true;
}
?>