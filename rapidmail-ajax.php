<?php
/**
 * RapidMail AJAX integration (WordPress)
 *
 * Purpose:
 * - Receive Aleno booking payload from frontend.
 * - Look up existing recipient by email, then update or create.
 * - Trigger activation mail (double opt-in) on new recipients.
 *
 * Uses the RapidMail REST API directly — no Composer SDK required.
 */

if (!defined('DL_RAPIDMAIL_API_BASE')) {
    define('DL_RAPIDMAIL_API_BASE', 'https://api.rapidmail.com');
}

require_once __DIR__ . '/dl-crypto.php';

// Logged-in users.
add_action('wp_ajax_dl_ajax_rapidmail', 'dl_ajax_rapidmail_handler');
// Public visitors.
add_action('wp_ajax_nopriv_dl_ajax_rapidmail', 'dl_ajax_rapidmail_handler');

/**
 * WordPress AJAX entrypoint.
 */
function dl_ajax_rapidmail_handler() {
    if (!check_ajax_referer('dl_rapidmail_nonce', 'nonce', false)) {
        wp_die('', '', ['response' => 403]);
    }
    dl_webhook_rapidmail($_POST);
    wp_die();
}

/**
 * Core integration: look up recipient by email, then update or create.
 *
 * @param array $posted_data Event payload from Aleno booking success event.
 */
function dl_webhook_rapidmail($posted_data) {
    try {
        $email      = isset($posted_data['email'])     ? sanitize_email($posted_data['email'])           : '';
        $first_name = isset($posted_data['firstName']) ? sanitize_text_field($posted_data['firstName']) : '';
        $last_name  = isset($posted_data['lastName'])  ? sanitize_text_field($posted_data['lastName'])  : '';

        if (empty($email) || !is_email($email)) {
            throw new Exception('RapidMail: missing or invalid email.');
        }

        if (empty($posted_data['newsletterConfirmed'])) {
            error_log('RapidMail: skipped — newsletterConfirmed is false.');
            return;
        }

        $username            = dl_decrypt(get_option('rapidmail_username', ''));
        $password            = dl_decrypt(get_option('rapidmail_password', ''));
        $list_id             = (int)    get_option('rapidmail_aleno_recipient_list_id', 0);
        $send_activationmail = (string) get_option('rapidmail_send_activationmail', 'yes');

        if ($list_id <= 0) {
            $list_id = (int) get_option('rapidmail_recipient_list_id', 0);
        }

        if (empty($username) || empty($password)) {
            throw new Exception('RapidMail: credentials missing in wp_options.');
        }
        if ($list_id <= 0) {
            throw new Exception('RapidMail: recipient list id missing or invalid.');
        }

        $recipient_id = dl_rapidmail_find_recipient_id($list_id, $email, $username, $password);

        if ($recipient_id) {
            dl_rapidmail_update_recipient($recipient_id, $list_id, $email, $first_name, $last_name, $username, $password);
        } else {
            dl_rapidmail_create_recipient($list_id, $email, $first_name, $last_name, $send_activationmail, $username, $password);
        }

        error_log('RapidMail: flow completed.');
    } catch (Exception $ex) {
        error_log('RapidMail Error: ' . $ex->getMessage());
    }
}

/**
 * Returns an existing recipient ID by looking up the email in the given list.
 * Returns null if no match is found.
 *
 * @param int    $list_id
 * @param string $email
 * @param string $username
 * @param string $password
 * @return int|null
 * @throws Exception
 */
function dl_rapidmail_find_recipient_id($list_id, $email, $username, $password) {
    $url = DL_RAPIDMAIL_API_BASE . '/recipients?' . http_build_query(array(
        'recipientlist_id' => $list_id,
        'email'            => $email,
    ));

    $response = wp_remote_get($url, array(
        'headers' => dl_rapidmail_headers($username, $password),
        'timeout' => 30,
    ));

    if (is_wp_error($response)) {
        throw new Exception('RapidMail lookup failed: ' . $response->get_error_message());
    }

    $status = wp_remote_retrieve_response_code($response);
    if ($status < 200 || $status >= 300) {
        throw new Exception('RapidMail lookup HTTP ' . $status . ': ' . wp_remote_retrieve_body($response));
    }

    $body  = json_decode(wp_remote_retrieve_body($response), true);
    $items = isset($body['_embedded']['data']) ? $body['_embedded']['data'] : (isset($body[0]) ? $body : array());

    return !empty($items[0]['id']) ? (int) $items[0]['id'] : null;
}

/**
 * Updates an existing recipient.
 *
 * @param int    $recipient_id
 * @param int    $list_id
 * @param string $email
 * @param string $first_name
 * @param string $last_name
 * @param string $username
 * @param string $password
 * @throws Exception
 */
function dl_rapidmail_update_recipient($recipient_id, $list_id, $email, $first_name, $last_name, $username, $password) {
    $url = DL_RAPIDMAIL_API_BASE . '/recipients/' . $recipient_id;

    $response = wp_remote_request($url, array(
        'method'  => 'PUT',
        'headers' => dl_rapidmail_headers($username, $password, true),
        'body'    => wp_json_encode(array(
            'recipientlist_id' => $list_id,
            'email'            => $email,
            'firstname'        => $first_name,
            'lastname'         => $last_name,
        )),
        'timeout' => 30,
    ));

    if (is_wp_error($response)) {
        throw new Exception('RapidMail update failed: ' . $response->get_error_message());
    }

    $status = wp_remote_retrieve_response_code($response);
    if ($status < 200 || $status >= 300) {
        throw new Exception('RapidMail update HTTP ' . $status . ': ' . wp_remote_retrieve_body($response));
    }

    error_log('RapidMail: recipient updated (id=' . $recipient_id . ')');
}

/**
 * Creates a new recipient and triggers the activation mail.
 *
 * @param int    $list_id
 * @param string $email
 * @param string $first_name
 * @param string $last_name
 * @param string $send_activationmail  'yes' or 'no'
 * @param string $username
 * @param string $password
 * @throws Exception
 */
function dl_rapidmail_create_recipient($list_id, $email, $first_name, $last_name, $send_activationmail, $username, $password) {
    $url = DL_RAPIDMAIL_API_BASE . '/recipients?' . http_build_query(array(
        'send_activationmail' => $send_activationmail,
    ));

    $response = wp_remote_post($url, array(
        'headers' => dl_rapidmail_headers($username, $password, true),
        'body'    => wp_json_encode(array(
            'recipientlist_id' => $list_id,
            'email'            => $email,
            'firstname'        => $first_name,
            'lastname'         => $last_name,
        )),
        'timeout' => 30,
    ));

    if (is_wp_error($response)) {
        throw new Exception('RapidMail create failed: ' . $response->get_error_message());
    }

    $status = wp_remote_retrieve_response_code($response);
    if ($status < 200 || $status >= 300) {
        throw new Exception('RapidMail create HTTP ' . $status . ': ' . wp_remote_retrieve_body($response));
    }

    $body = json_decode(wp_remote_retrieve_body($response), true);
    error_log('RapidMail: recipient created (id=' . (!empty($body['id']) ? $body['id'] : 'unknown') . ')');
}

/**
 * Returns common request headers for RapidMail API calls.
 *
 * @param string $username
 * @param string $password
 * @param bool   $with_content_type  Include Content-Type for POST/PUT requests.
 * @return array
 */
function dl_rapidmail_headers($username, $password, $with_content_type = false) {
    $headers = array(
        'Authorization' => 'Basic ' . base64_encode($username . ':' . $password),
        'Accept'        => 'application/json',
    );
    if ($with_content_type) {
        $headers['Content-Type'] = 'application/json';
    }
    return $headers;
}
