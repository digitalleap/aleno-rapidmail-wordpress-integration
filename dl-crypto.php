<?php
/**
 * Encryption helpers for Digital Leap integrations.
 *
 * Values are encrypted with AES-256-GCM using WordPress security keys.
 * Note: if the WordPress security keys in wp-config.php are changed,
 * all stored encrypted values must be re-entered in the settings page.
 */

if (!function_exists('dl_encrypt')) {
    function dl_encrypt(string $value): string {
        if (empty($value)) {
            return '';
        }
        $key       = hash('sha256', AUTH_KEY . SECURE_AUTH_KEY, true);
        $iv        = random_bytes(12);
        $tag       = '';
        $encrypted = openssl_encrypt($value, 'AES-256-GCM', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        return base64_encode($iv . $tag . $encrypted);
    }
}

if (!function_exists('dl_decrypt')) {
    function dl_decrypt(string $value): string {
        if (empty($value)) {
            return '';
        }
        $key       = hash('sha256', AUTH_KEY . SECURE_AUTH_KEY, true);
        $raw       = base64_decode($value);
        $iv        = substr($raw, 0, 12);
        $tag       = substr($raw, 12, 16);
        $encrypted = substr($raw, 28);
        $decrypted = openssl_decrypt($encrypted, 'AES-256-GCM', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $decrypted !== false ? $decrypted : '';
    }
}

if (!function_exists('dl_sanitize_secret')) {
    /**
     * Sanitize callback for encrypted wp_options fields.
     * If the submitted value is empty, the existing stored value is preserved.
     */
    function dl_sanitize_secret(string $new_value, string $option_key): string {
        if (empty(trim($new_value))) {
            return (string) get_option($option_key, '');
        }
        return dl_encrypt(sanitize_text_field($new_value));
    }
}
