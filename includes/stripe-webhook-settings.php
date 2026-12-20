<?php
defined('ABSPATH') || exit;

// Keep signing credentials outside options.php's API-key settings group.
function puzzlepath_webhook_config() {
    $test = (bool) get_option('puzzlepath_stripe_test_mode', true);
    $key = 'puzzlepath_webhook_' . ($test ? 'test' : 'live');
    $saved = get_option($key, []);
    return [
        'key' => $key, 'test' => $test,
        'secret' => $saved['secret'] ?? trim((string) get_option('puzzlepath_stripe_webhook_secret', '')),
        'since' => (int) ($saved['since'] ?? 0),
    ];
}

function puzzlepath_webhook_health($state) {
    $key = puzzlepath_webhook_config()['key'] . '_health';
    if (get_option($key) !== $state) {
        update_option($key, $state, false);
    }
}

add_action('admin_notices', function () {
    if (!current_user_can('manage_options')) return;
    $config = puzzlepath_webhook_config();
    $state = get_option($config['key'] . '_health');
    if (!$config['secret'] || $state === 'failed') {
        echo '<div class="notice notice-error"><p>PuzzlePath Stripe webhook '
            . (!$config['secret'] ? 'has no signing secret' : 'failed signature verification')
            . '. Check <a href="' . esc_url(admin_url('admin.php?page=puzzlepath-stripe-settings'))
            . '">Stripe Settings</a> and review unpaid bookings.</p></div>';
    }
});

function puzzlepath_save_webhook() {
    if (!current_user_can('manage_options')) wp_die('Insufficient permissions.');
    $config = puzzlepath_webhook_config();
    check_admin_referer($config['key']);
    $secret = $_POST['signing_secret'] ?? '';
    $secret = is_string($secret) ? trim(wp_unslash($secret)) : '';
    if (!preg_match('/^whsec_[A-Za-z0-9_=-]{16,}$/D', $secret)) {
        wp_die('Enter the webhook signing secret starting with whsec_. Existing settings are unchanged.');
    }
    $since = isset($_POST['hold_earlier']) ? time() : $config['since'];
    $value = ['secret' => $secret, 'since' => $since];
    if (get_option($config['key']) !== $value) {
        if (!update_option($config['key'], $value, false)) wp_die('Unable to save signing secret.');
        puzzlepath_webhook_health('awaiting');
    }
    wp_safe_redirect(admin_url('admin.php?page=puzzlepath-stripe-settings'));
    exit;
}
add_action('admin_post_puzzlepath_save_webhook', 'puzzlepath_save_webhook');

function puzzlepath_webhook_form() {
    $config = puzzlepath_webhook_config();
    ?>
    <hr>
    <h2>Stripe webhook (<?php echo $config['test'] ? 'TEST' : 'LIVE'; ?>)</h2>
    <p><code><?php echo esc_html(rest_url('puzzlepath/v1/stripe-webhook')); ?></code></p>
    <p>Signing secret <?php echo $config['secret'] ? 'configured' : 'missing'; ?>.
    Signature status <?php echo esc_html(get_option($config['key'] . '_health', 'unknown')); ?>.</p>
    <?php if ($config['since']) : ?>
    <p>Events created before <?php echo esc_html(gmdate('Y-m-d H:i:s', $config['since'])); ?> UTC require manual reconciliation.</p>
    <?php endif; ?>
    <form action="<?php echo esc_url(admin_url('admin-post.php')); ?>" method="post">
        <?php wp_nonce_field($config['key']); ?>
        <input type="hidden" name="action" value="puzzlepath_save_webhook">
        <label>New signing secret <input required type="password" autocomplete="new-password" name="signing_secret" placeholder="whsec_…"></label>
        <p><label><input type="checkbox" name="hold_earlier" value="1"> Leave events created before this save for manual reconciliation. Retries will be acknowledged without updating bookings or emailing customers.</label></p>
        <?php submit_button('Save webhook signing secret'); ?>
    </form>
    <?php
}
