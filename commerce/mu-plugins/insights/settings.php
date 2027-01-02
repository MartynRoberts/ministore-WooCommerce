<?php
namespace MiniInsights;
defined('ABSPATH') || exit;

function restricted(): bool {
    return 'local' === wp_get_environment_type() || (defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL);
}

function local_demo(): bool {
    return 'local' === wp_get_environment_type() && defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL
        && in_array(untrailingslashit(get_option('home')),['https://ministore.local','http://localhost:8898'],true);
}

function providers(): array {
    return ['off'=>'Disconnected','cloud'=>'Umami Cloud','self'=>'Umami self-hosted','ga4'=>'Google Analytics 4'] + (local_demo() ? ['demo'=>'Local simulation'] : []);
}

const SCENARIOS = ['normal'=>'Normal','growth'=>'Increasing','decline'=>'Declining','empty'=>'No traffic','partial'=>'Processing delay','missing'=>'Missing data','failure'=>'API failure'];

function config(): array {
    $cfg = get_option('mini_wi',[]) + ['provider'=>local_demo() ? 'demo' : 'off','scenario'=>'normal','website'=>'','property'=>'','site'=>'','generation'=>'initial','events'=>array_combine(EVENTS,EVENTS)];
    if (!isset(providers()[$cfg['provider']])) $cfg['provider'] = 'off';
    return $cfg;
}

function settings(): void {
    $c = config();
    echo '<form method="post" action="admin-post.php"><input type="hidden" name="action" value="mini_settings">';
    wp_nonce_field('mini_settings');
    echo '<section><h2>Reporting connections</h2><p role="status">'.esc_html(get_option('mini_wi_message','No live connection tested.')).'</p>';
    if ($last=get_option('mini_wi_success')) echo '<p>Last Umami success '.esc_html(wp_date('j M Y H:i',$last)).'</p>';
    echo '<p>Reporting timezone follows WordPress · '.esc_html(zone()->getName()).'. Set private keys on the server. The public website ID alone cannot read reports.</p><div class="wi-settings">';
    select_field('provider','Visitor provider',providers(),$c['provider']);
    if (local_demo()) select_field('scenario','Simulation',SCENARIOS,$c['scenario']);
    foreach (['website'=>'Umami website UUID','property'=>'GA4 property ID','site'=>'Search Console storefront property'] as $key=>$label) echo '<label>'.esc_html($label).'<input name="'.$key.'" value="'.esc_attr($c[$key]).'"></label>';
    echo '</div><details><summary>Event mappings</summary><div class="wi-settings">';
    foreach ($c['events'] as $name=>$value) echo '<label>'.esc_html($name).'<input name="event_'.esc_attr($name).'" value="'.esc_attr($value).'" required pattern="[a-zA-Z0-9_]{1,40}"></label>';
    echo '</div></details><p><button class="button button-primary">Save and test</button> <button name="disconnect" value="1" class="button" formnovalidate>Disconnect all</button></p></section></form>';
}

add_action('admin_post_mini_settings',static function () {
    if (!current_user_can('manage_options')) wp_die('Forbidden','',403);
    check_admin_referer('mini_settings');
    $c = config();
    $c['generation'] = wp_generate_uuid4();
    $disconnect = isset($_POST['disconnect']);
    $c['provider'] = !$disconnect && isset(providers()[input('provider')]) ? input('provider') : 'off';
    $c['scenario'] = isset(SCENARIOS[input('scenario')]) ? input('scenario') : 'normal';
    foreach (['website','property','site'] as $key) $c[$key] = $disconnect ? '' : input($key);
    if ($c['website'] && !preg_match('/^[a-f0-9-]{36}$/iD',$c['website'])) wp_die('Use a website UUID.');
    if ($c['property'] && !preg_match('/^\d{1,20}$/D',$c['property'])) wp_die('Use a numeric property ID.');
    if ($c['site'] && !preg_match('~^(?:sc-domain:[a-z0-9.-]+|https://[a-z0-9.-]+/)$~iD',$c['site'])) wp_die('Use a verified storefront domain or HTTPS origin.');
    foreach (EVENTS as $key) {
        $value = input('event_'.$key);
        $c['events'][$key] = preg_match('/^[a-zA-Z0-9_]{1,40}$/D',$value) ? $value : $key;
    }
    update_option('mini_wi',$c,false);
    delete_option('mini_wi_success');
    if ($disconnect || 'demo' === $c['provider']) {
        delete_option('mini_wi_mail');
        wp_clear_scheduled_hook('mini_insights_hourly');
    }
    $messages = [];
    foreach (['overview','search'] as $tab) {
        if ('search' === $tab && !$c['site']) continue;
        try {
            analytics(array_slice(dates('yesterday'),0,2),$tab);
            $messages[] = 'demo' === $c['provider'] ? 'Simulation enabled. No external requests.' : ucfirst($tab).' connected.';
        } catch (\RuntimeException $e) { $messages[] = $e->getMessage(); }
    }
    update_option('mini_wi_message',implode(' ',$messages),false);
    wp_safe_redirect(url('settings'));
    exit;
});

function safe_cell($v) {
    return is_string($v) && preg_match('/^[\s\x00-\x20]*[=+@-]/u',$v) ? "'".$v : $v;
}

add_action('admin_post_mini_csv',static function () {
    $tab = input('tab');
    if (!current_user_can('view_website_insights') || !allow('export') || !isset(tabs()[$tab]) || 'settings' === $tab) wp_die('Forbidden','',403);
    check_admin_referer('mini_csv');
    try {
        $d = dates(input('range'),input('compare'),input('from'),input('to'));
        $r = report($tab,$d);
    } catch (\Throwable $e) { wp_die('Report unavailable.'); }
    nocache_headers();
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="insights-'.$tab.'.csv"');
    $stream = fopen('php://output','w');
    $write = fn($row)=>fputcsv($stream,array_map(__NAMESPACE__.'\safe_cell',$row),',','"','');
    $write([$tab,...$d,zone()->getName(),get_option('woocommerce_currency'),...$r['notes']]);
    $write(['Metric','Current','Previous']);
    foreach ($r['metrics'] as $name=>$value) $write([$name,$value,$r['old'][$name] ?? null]);
    foreach ($r['series'] as $name=>$set) foreach ($set as $slot=>$daily) {
        $write([$name.' '.$slot,...array_keys(reset($daily))]);
        foreach ($daily as $date=>$row) $write([$date,...array_values($row)]);
    }
    foreach ($r['tables'] as $title=>[$headers,$rows]) {
        $write([$title]);
        $write($headers);
        foreach ($rows as $row) $write($row);
    }
    exit;
});

function message(array $r,array $d): string {
    $body = "MiniStore · $d[0] – $d[1] vs $d[2] – $d[3]\n".implode("\n",$r['notes'])."\n";
    foreach ($r['metrics'] as $name=>$v) $body .= $name.' '.number($name,$v).' (previous '.number($name,$r['old'][$name] ?? null).")\n";
    foreach (array_slice($r['tables']['Product performance'][1] ?? [],0,3) as $row) if ($row[6]) $body .= "$row[0] · $row[6] units\n";
    return $body.url('overview');
}

function schedule_form($r,$d): void {
    echo '<section><h2>Delivery preview</h2><pre>'.esc_html(message($r,$d)).'</pre>';
    if (restricted() || 'demo' === config()['provider']) {
        echo '<p>Delivery disabled on local and simulated sites.</p></section>';
        return;
    }
    echo '<p>'.esc_html(get_option('mini_wi_delivery','No scheduled attempts yet.')).'</p>';
    $mail = get_option('mini_wi_mail',[]);
    echo '<form method="post" action="admin-post.php" class="wi-range"><input type="hidden" name="action" value="mini_schedule">';
    wp_nonce_field('mini_schedule');
    select_field('frequency','Schedule',['off'=>'Disabled','weekly'=>'Monday · previous 7 days','monthly'=>'First day · previous month'],$mail['frequency'] ?? 'off');
    echo '<label>Authorised recipient<input type="email" name="recipient" value="'.esc_attr($mail['recipient'] ?? '').'"></label><button class="button">Save schedule</button></form></section>';
}

add_action('admin_post_mini_schedule',static function () {
    if (!current_user_can('view_website_insights') || !allow('schedule') || restricted() || 'demo' === config()['provider']) wp_die('Forbidden','',403);
    check_admin_referer('mini_schedule');
    $frequency = input('frequency');
    $recipient = input('recipient');
    if ('off' === $frequency) delete_option('mini_wi_mail');
    elseif (is_email($recipient) && in_array($frequency,['weekly','monthly'],true)) update_option('mini_wi_mail',compact('recipient','frequency')+['owner'=>get_current_user_id()],false);
    else wp_die('Check recipient and frequency.');
    if ('off' === $frequency) wp_clear_scheduled_hook('mini_insights_hourly');
    elseif (!wp_next_scheduled('mini_insights_hourly')) wp_schedule_event(time()+300,'hourly','mini_insights_hourly');
    wp_safe_redirect(url('reports'));
    exit;
});

add_action('mini_insights_hourly',static function () {
    $mail = get_option('mini_wi_mail');
    if (!$mail || restricted() || 'demo' === config()['provider']) return;
    $monthly = 'monthly' === $mail['frequency'];
    if (1 !== (int)wp_date($monthly ? 'j' : 'N')) return;
    $id = get_current_user_id();
    wp_set_current_user($mail['owner']);
    try {
        if (!current_user_can('view_website_insights') || !allow('schedule')) return;
        $d = dates($monthly ? 'last' : '7');
        $key = $d[0].'-'.$d[1];
        if (get_option('mini_wi_sent') === $key) return;
        $body = message(report('reports',$d),$d);
        if (update_option('mini_wi_sent',$key,false)) {
            $ok = wp_mail($mail['recipient'],'MiniStore business performance',$body);
            update_option('mini_wi_delivery',($ok ? 'Accepted by mail handler ' : 'Mail failed ').wp_date('Y-m-d H:i'),false);
        }
    } finally { wp_set_current_user($id); }
});
