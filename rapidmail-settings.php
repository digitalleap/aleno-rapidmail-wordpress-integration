<?php
/**
 * Aleno + RapidMail — WordPress Settings Page
 *
 * Registers a settings page under Einstellungen in the WP admin.
 * Username and Password are encrypted before storage using dl_encrypt().
 */

require_once __DIR__ . '/dl-crypto.php';

add_action('admin_menu', 'dl_rapidmail_add_settings_page');
add_action('admin_init', 'dl_rapidmail_register_settings');

function dl_rapidmail_add_settings_page(): void {
    add_options_page(
        'Aleno + RapidMail',
        'Aleno + RapidMail',
        'manage_options',
        'dl-rapidmail-settings',
        'dl_rapidmail_render_settings_page'
    );
}

function dl_rapidmail_register_settings(): void {
    register_setting('dl_rapidmail_settings', 'rapidmail_username', [
        'sanitize_callback' => function ($v) {
            return dl_sanitize_secret($v, 'rapidmail_username');
        },
    ]);
    register_setting('dl_rapidmail_settings', 'rapidmail_password', [
        'sanitize_callback' => function ($v) {
            return dl_sanitize_secret($v, 'rapidmail_password');
        },
    ]);
    register_setting('dl_rapidmail_settings', 'rapidmail_recipient_list_id', [
        'sanitize_callback' => 'absint',
    ]);
    register_setting('dl_rapidmail_settings', 'rapidmail_aleno_recipient_list_id', [
        'sanitize_callback' => 'absint',
    ]);
    register_setting('dl_rapidmail_settings', 'rapidmail_send_activationmail', [
        'sanitize_callback' => function ($v) {
            return in_array($v, ['yes', 'no'], true) ? $v : 'yes';
        },
    ]);

    add_settings_section('dl_rapidmail_main', '', null, 'dl-rapidmail-settings');

    add_settings_field('rapidmail_username',                 'API Username',          'dl_rapidmail_field_username',        'dl-rapidmail-settings', 'dl_rapidmail_main');
    add_settings_field('rapidmail_password',                 'API Password',          'dl_rapidmail_field_password',        'dl-rapidmail-settings', 'dl_rapidmail_main');
    add_settings_field('rapidmail_recipient_list_id',        'Listen-ID (Fallback)',  'dl_rapidmail_field_list_id',         'dl-rapidmail-settings', 'dl_rapidmail_main');
    add_settings_field('rapidmail_aleno_recipient_list_id',  'Listen-ID (Aleno)',     'dl_rapidmail_field_aleno_list_id',   'dl-rapidmail-settings', 'dl_rapidmail_main');
    add_settings_field('rapidmail_send_activationmail',      'Aktivierungsmail',      'dl_rapidmail_field_activationmail',  'dl-rapidmail-settings', 'dl_rapidmail_main');
}

function dl_rapidmail_render_settings_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap">
        <h1>Aleno + RapidMail</h1>
        <p>Einstellungen für die Aleno–RapidMail Newsletter-Integration.</p>
        <form method="post" action="options.php">
            <?php
            settings_fields('dl_rapidmail_settings');
            do_settings_sections('dl-rapidmail-settings');
            submit_button('Speichern');
            ?>
        </form>
    </div>
    <?php
}

function dl_rapidmail_field_username(): void {
    $is_set = !empty(get_option('rapidmail_username'));
    echo '<input type="password" name="rapidmail_username" value="" class="regular-text" autocomplete="new-password">';
    if ($is_set) {
        echo ' <span style="color:#2e7d32;">&#10003; gespeichert</span>';
        echo '<p class="description">Nur ausfüllen um den Username zu ändern.</p>';
    } else {
        echo '<p class="description">RapidMail → Konto → API → Username</p>';
    }
}

function dl_rapidmail_field_password(): void {
    $is_set = !empty(get_option('rapidmail_password'));
    echo '<input type="password" name="rapidmail_password" value="" class="regular-text" autocomplete="new-password">';
    if ($is_set) {
        echo ' <span style="color:#2e7d32;">&#10003; gespeichert</span>';
        echo '<p class="description">Nur ausfüllen um das Passwort zu ändern.</p>';
    } else {
        echo '<p class="description">RapidMail → Konto → API → Password</p>';
    }
}

function dl_rapidmail_field_list_id(): void {
    $value = get_option('rapidmail_recipient_list_id', '');
    echo '<input type="number" name="rapidmail_recipient_list_id" value="' . esc_attr($value) . '" class="small-text" min="1">';
    echo '<p class="description">Wird verwendet wenn keine Aleno-spezifische Liste gesetzt ist.</p>';
}

function dl_rapidmail_field_aleno_list_id(): void {
    $value = get_option('rapidmail_aleno_recipient_list_id', '');
    echo '<input type="number" name="rapidmail_aleno_recipient_list_id" value="' . esc_attr($value) . '" class="small-text" min="1">';
    echo '<p class="description">Optional. Bevorzugte Liste für Aleno-Signups. RapidMail → Empfängerlisten → ID aus der URL.</p>';
}

function dl_rapidmail_field_activationmail(): void {
    $value = get_option('rapidmail_send_activationmail', 'yes');
    ?>
    <select name="rapidmail_send_activationmail">
        <option value="yes" <?php selected($value, 'yes'); ?>>Ja — Aktivierungsmail senden (empfohlen)</option>
        <option value="no"  <?php selected($value, 'no');  ?>>Nein — direkt aktivieren</option>
    </select>
    <p class="description">Bei "Ja" erhält der Empfänger eine DOI-Aktivierungsmail und muss bestätigen.</p>
    <?php
}
