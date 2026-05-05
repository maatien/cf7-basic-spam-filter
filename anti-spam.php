<?php
/**
 * Plugin Name: CF7 Basic Spam Filter
 * Plugin URI:  https://mamo.solutions
 * Description: Blocks random-string submissions in Contact Form 7.
 * Version:     1.0.0
 * Author:      mamo.solutions
 * Author URI:  https://mamo.solutions
 * License:     GPL-2.0-or-later
 * Text Domain: cf7-basic-spam-filter
 */

defined('ABSPATH') || exit;

// --- Defaults ---

define('CF7BSF_DEFAULTS', [
    'field_name'    => 'your-name',
    'field_subject' => 'your-subject',
    'field_message' => 'your-message',
]);

function cf7bsf_get_options(): array {
    return wp_parse_args(get_option('cf7bsf_options', []), CF7BSF_DEFAULTS);
}

// --- CF7 dependency check ---

add_action('plugins_loaded', 'cf7bsf_init');
add_action('admin_notices', 'cf7bsf_maybe_show_cf7_notice');

function cf7bsf_is_cf7_active(): bool {
    return class_exists('WPCF7');
}

function cf7bsf_maybe_show_cf7_notice(): void {
    if (!cf7bsf_is_cf7_active()) {
        printf(
            '<div class="notice notice-error"><p><strong>CF7 Basic Spam Filter</strong> requires %s to be installed and active.</p></div>',
            '<a href="https://wordpress.org/plugins/contact-form-7/">Contact Form 7</a>'
        );
    }
}

function cf7bsf_init(): void {
    if (!cf7bsf_is_cf7_active()) {
        return;
    }

    // --- Spam filter ---
    add_filter('wpcf7_validate', 'cf7bsf_validate', 20, 2);

    // --- Admin settings page ---
    add_action('admin_menu', 'cf7bsf_add_menu');
    add_action('admin_init', 'cf7bsf_register_settings');
}

function cf7bsf_validate($result, $tags) {
    $submission = WPCF7_Submission::get_instance();

    if (!$submission) {
        return $result;
    }

    $opts    = cf7bsf_get_options();
    $data    = $submission->get_posted_data();
    $name    = isset($data[$opts['field_name']])    ? trim((string) $data[$opts['field_name']])    : '';
    $subject = isset($data[$opts['field_subject']]) ? trim((string) $data[$opts['field_subject']]) : '';
    $message = isset($data[$opts['field_message']]) ? trim((string) $data[$opts['field_message']]) : '';

    $reason = cf7bsf_detect_spam($name, $subject, $message);

    if ($reason !== '') {
        $result->invalidate('', 'Ihre Nachricht konnte nicht gesendet werden.');
        error_log('CF7 spam blocked: ' . $reason . ' | Name: ' . $name . ' | Subject: ' . $subject . ' | Message: ' . $message);
    }

    return $result;
}

/**
 * Checks the form data for spam patterns and returns the reason.
 * An empty return value means no spam was detected.
 */
function cf7bsf_detect_spam(string $name, string $subject, string $message): string {
    // Block messages without any whitespace
    if ($message !== '' && !cf7bsf_has_space($message)) {
        return 'Message contains no whitespace.';
    }

    // Block messages shorter than 20 characters
    if ($message !== '' && mb_strlen($message) < 20) {
        return 'Message is too short.';
    }

    // Block submissions where name, subject, and message all look like random tokens
    if (cf7bsf_is_random_token($name) && cf7bsf_is_random_token($subject) && cf7bsf_is_random_token($message)) {
        return 'Name, subject, and message all appear to be random strings.';
    }

    return '';
}

/**
 * Returns true if the text contains at least one whitespace character.
 */
function cf7bsf_has_space(string $text): bool {
    return preg_match('/\s/u', $text) === 1;
}

/**
 * Returns true if the text looks like a random token:
 * - no whitespace
 * - only letters and digits
 * - at least 8 characters long
 */
function cf7bsf_is_random_token(string $text): bool {
    $text = trim($text);
    return $text !== ''
        && !preg_match('/\s/u', $text)
        && (bool) preg_match('/^[A-Za-z0-9]{8,}$/u', $text);
}

function cf7bsf_add_menu(): void {
    add_options_page(
        'CF7 Basic Spam Filter',
        'CF7 Spam Filter',
        'manage_options',
        'cf7-basic-spam-filter',
        'cf7bsf_render_settings_page'
    );
}

function cf7bsf_register_settings(): void {
    register_setting('cf7bsf_options_group', 'cf7bsf_options', [
        'sanitize_callback' => 'cf7bsf_sanitize_options',
    ]);

    add_settings_section(
        'cf7bsf_section_fields',
        'Form Field Names',
        fn() => print('<p>Enter the CF7 field names exactly as defined in your form editor.</p>'),
        'cf7-basic-spam-filter'
    );

    $fields = [
        'field_name'    => 'Name field',
        'field_subject' => 'Subject field',
        'field_message' => 'Message field',
    ];

    foreach ($fields as $key => $label) {
        add_settings_field(
            'cf7bsf_' . $key,
            $label,
            fn() => cf7bsf_render_text_field($key),
            'cf7-basic-spam-filter',
            'cf7bsf_section_fields'
        );
    }
}

function cf7bsf_sanitize_options(array $input): array {
    $clean = [];
    foreach (CF7BSF_DEFAULTS as $key => $default) {
        $value = isset($input[$key]) ? sanitize_text_field($input[$key]) : '';
        $clean[$key] = $value !== '' ? $value : $default;
    }
    return $clean;
}

function cf7bsf_render_text_field(string $key): void {
    $opts = cf7bsf_get_options();
    printf(
        '<input type="text" name="cf7bsf_options[%s]" value="%s" class="regular-text">',
        esc_attr($key),
        esc_attr($opts[$key])
    );
}

function cf7bsf_render_settings_page(): void {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap">
        <h1>CF7 Basic Spam Filter</h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('cf7bsf_options_group');
            do_settings_sections('cf7-basic-spam-filter');
            submit_button();
            ?>
        </form>
    </div>
    <?php
}
