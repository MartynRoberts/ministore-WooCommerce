<?php
namespace MiniInsights;
use WebsiteInsights\Dashboard;
use WebsiteInsights\Reports;
defined('ABSPATH') || exit;

function input($key,$default=''): string {
    $v = $_POST[$key] ?? $_GET[$key] ?? $default;
    return is_string($v) ? sanitize_text_field(wp_unslash($v)) : $default;
}

function url(string $tab,array $args=[]): string {
    return add_query_arg(['page'=>'website-insights','tab'=>$tab]+$args,admin_url('admin.php'));
}

function select_field($name,$title,$options,$value): void {
    echo '<label>'.esc_html($title).'<select name="'.esc_attr($name).'">';
    foreach ($options as $key=>$label) echo '<option value="'.esc_attr($key).'" '.selected($value,$key,false).'>'.esc_html($label).'</option>';
    echo '</select></label>';
}

function number($key,$n): string {
    if (null === $n) return '—';
    if (in_array($key,MONEY,true)) return html_entity_decode(get_woocommerce_currency_symbol()).number_format_i18n($n,wc_get_price_decimals());
    return number_format_i18n($n,$n == round($n) ? 0 : 2).(str_contains($key,'%') ? '%' : '');
}

function cards(array $r,bool $compact=false): void {
    $help = ['Visitors'=>'Distinct measured visitors','Visits'=>'Sessions recorded by the provider','Page views'=>'Includes repeat views','Orders'=>'Created during the period','Paid orders'=>'Eligible payment dates','Revenue'=>'Payments less refunds, including tax and shipping','Items sold'=>'Paid units before returns','Refunds'=>'Paid orders, by refund date','Average order value'=>'Payments before refunds ÷ paid orders','Gross product sales'=>'Before coupons, excluding tax','Net product sales'=>'After discounts and item refunds','Bounce %'=>'Bounces per 100 visits'];
    echo $compact ? '<div class="sme-stats" style="grid-template-columns:repeat(auto-fit,minmax(min(154px,100%),1fr));row-gap:18px">' : '<div class="wi-grid">';
    foreach ($r['metrics'] as $key=>$n) {
        $old = $r['old'][$key] ?? null;
        $diff = null !== $n && null !== $old ? $n-$old : null;
        $percent = $old>0 && null !== $diff ? ($diff>0 ? '+' : '').number_format_i18n(100*$diff/$old,1).'%' : '';
        echo ($compact ? '<div>' : '<div class="sme-card">').'<'.($compact?'small':'h2').'>'.esc_html($key).'</'.($compact?'small':'h2').'>'.($compact ? '<b>' : '<strong>').esc_html(number($key,$n)).($compact ? '</b> ' : '</strong> ');
        if ($percent && $diff != 0) echo '<span class="'.($compact ? ($diff<0?'sme-loss':'sme-gain') : ($diff<0?'down':'up')).'">'.esc_html($percent).'</span>';
        echo '<small>Previous '.esc_html(number($key,$old)).(null !== $diff ? ' · '.($diff>0?'+':'').esc_html(number($key,$diff)) : '').'</small>';
        if (!$compact && isset($help[$key])) echo '<small>'.esc_html($help[$key]).'</small>';
        echo '</div>';
    }
    echo '</div>';
}

function table(string $title,array $headers,array $rows,bool $bars=false): void {
    $products = 'Product performance' === $title;
    if (!$rows) { echo '<p>No recorded activity in this period.</p>'; return; }
    if ($products) echo '<label>Filter products, categories or stock <input type="search" id="mi-filter"></label>';
    echo '<div class="wi-table mi-scroll" tabindex="0" role="region" aria-label="'.esc_attr($title).'"><table class="widefat striped"><thead><tr>';
    foreach ($headers as $h) echo '<th scope="col">'.esc_html($h).'</th>';
    echo '</tr></thead><tbody>';
    $max = $bars ? max(1,...array_column($rows,1)) : 1;
    foreach ($rows as $row) {
        echo '<tr>';
        foreach ($row as $i=>$v) {
            $value = is_float($v) ? round($v,2) : $v;
            echo '<td data-value="'.esc_attr($value ?? '').'">';
            $link = $products && !$i && end($row) && current_user_can('edit_post',end($row));
            if ($products && !$i && end($row)) echo get_the_post_thumbnail(end($row),[32,32],['alt'=>'','loading'=>'lazy']);
            if ($link) echo '<a href="'.esc_url(admin_url('post.php?action=edit&post='.end($row))).'">';
            echo esc_html($value ?? '—');
            if ($link) echo '</a>';
            if ($bars && 1 === $i && $v>0) echo '<i aria-hidden="true" style="width:'.(int)(100*$v/$max).'%"></i>';
            echo '</td>';
        }
        echo '</tr>';
    }
    echo '</tbody></table></div>';
    if ($products) echo '<div id="mi-pages"></div>';
}

function grouped(array $daily,string $group): array {
    ksort($daily);
    if ('day' === $group) return $daily;
    $rows = [];
    foreach ($daily as $date=>$values) {
        $start = (new \DateTimeImmutable($date))->modify('week' === $group ? 'monday this week' : 'first day of this month')->format('Y-m-d');
        foreach ($values as $label=>$value) {
            if (in_array($label,['Visitors','Views per visit','Seconds per visit','Bounce %','Items per order','Average order value'],true)) continue;
            $rows[$start][$label] = ($rows[$start][$label] ?? 0) + $value;
        }
    }
    foreach ($rows as &$values) if (isset($values['Paid orders'],$values['Revenue'])) $values = averages($values);
    return $rows;
}

function chart($title,$set,$group='day',$compact=false): void {
    if (empty($set['metrics'])) return;
    $data = grouped($set['metrics'],$group);
    $old = grouped($set['old'] ?? [],$group);
    $labels = array_keys(reset($data));
    if ($compact) $labels = array_slice($labels,0,2);
    $rows = $numeric = [];
    foreach ($data as $date=>$values) {
        $rows[] = [$date,...array_values(array_intersect_key($values,array_flip($labels)))];
        foreach ($values as $key=>$value) if (null === $value) $numeric[$key] = false;
    }
    $lines = array_values(array_diff($labels,array_keys($numeric)));
    $points = [];
    foreach ($data as $date=>$values) $points[] = [$date,...array_values(array_intersect_key($values,array_flip($lines)))];
    echo '<section class="wi-chart"><h2>'.esc_html($title.' · '.$group.' starting').'</h2>';
    $previous = [];
    if (count($old) === count($data) && $old) {
        foreach ($old as $date=>$values) $previous[] = [$date,...array_map(fn($key)=>$values[$key] ?? null,$lines)];
    }
    if ($previous) echo '<p>Solid line &middot; selected period &nbsp; Dashed line &middot; previous period where available</p>';
    if ($lines) Dashboard::trend($points,'overview',$lines,$previous);
    echo '<details><summary>View figures and comparison</summary>';
    table('Current '.$title,['Date',...$labels],$rows);
    if ($old) {
        echo '<h3>Previous period</h3>';
        $rows = [];
        foreach ($old as $date=>$values) $rows[] = [$date,...array_values($values)];
        table('Previous '.$title,['Date',...array_keys(reset($old))],$rows);
    }
    echo '</details></section>';
}

function page(): void {
    $tab = input('tab','overview');
    $tabs = tabs();
    if (!current_user_can('view_website_insights') || !isset($tabs[$tab])) wp_die('Access denied','',403);
    $range = input('range','30');
    $group = input('group','day');
    $compare = input('compare','previous');
    $args = ['range'=>$range,'group'=>$group,'compare'=>$compare,'from'=>input('from'),'to'=>input('to')];
    echo '<div class="wrap wi sme-admin"><header class="sme-heading"><div><small class="sme-site">MiniStore</small><h1>Website Insights</h1></div>';
    if ('demo' === config()['provider']) echo '<b class="wi-demo">Simulated traffic &amp; search · Local WooCommerce records</b>';
    echo '</header><nav class="sme-nav" aria-label="Insights">';
    foreach ($tabs as $key=>$label) echo '<a '.($key===$tab?'aria-current="page"':'').' href="'.esc_url(url($key,$args)).'">'.esc_html($label).'</a>';
    echo '</nav><h2>'.esc_html($tabs[$tab]).'</h2>';
    if ('settings' === $tab) { settings(); echo '</div>'; return; }
    try {
        $d = dates($range,$compare,$args['from'],$args['to']);
    } catch (\RuntimeException $e) { echo '<p role="alert">'.esc_html($e->getMessage()).' <a href="'.esc_url(url($tab)).'">Reset dates</a></p></div>'; return; }
    echo '<form class="wi-range"><input type="hidden" name="page" value="website-insights"><input type="hidden" name="tab" value="'.esc_attr($tab).'">';
    select_field('range','Period',Reports::RANGES+['28'=>'Last 28 days','week'=>'This week','year'=>'This year'],$range);
    echo '<label>From<input type="date" name="from" value="'.$d[0].'"></label><label>To<input type="date" name="to" value="'.$d[1].'"></label>';
    select_field('compare','Compare with',['previous'=>'Previous period','year'=>'Previous year'],$compare);
    select_field('group','Group by',['day'=>'Day','week'=>'Week','month'=>'Month'],$group);
    echo '<button class="button button-primary">Apply</button></form>';
    $args['tab'] = $tab;
    echo '<div class="wi-meta"><b>'.esc_html("$d[0] – $d[1]").'</b> vs '.esc_html("$d[2] – $d[3] · ".zone()->getName().' · '.get_option('woocommerce_currency'));
    if (allow('export')) echo '<a class="wi-export" href="'.esc_url(wp_nonce_url(add_query_arg(['action'=>'mini_csv']+$args,admin_url('admin-post.php')),'mini_csv')).'">Download CSV</a>';
    if (current_user_can('manage_options')) {
        echo '<form method="post">';
        wp_nonce_field('mini_refresh');
        echo '<button name="refresh" value="1" class="button">Refresh</button></form>';
        if (isset($_POST['refresh'])) {
            check_admin_referer('mini_refresh');
            if (!get_transient('mini_refresh_guard')) {
                set_transient('mini_refresh_guard',1,60);
                $GLOBALS['mini_refresh'] = true;
            } else echo 'Refresh paused for one minute.';
        }
    }
    echo '</div>';
    if ($d[1] === wp_date('Y-m-d')) echo '<p>Today is incomplete. Comparison includes full days.</p>';
    if (count(days($d)) !== count(days(array_slice($d,2)))) echo '<p>Calendar periods differ in length.</p>';
    $r = report($tab,$d);
    if ('day' !== $group && isset($r['series']['Website'])) echo '<p>Grouped views and visits are totals. Choose Day for unique visitor trends. Boundary weeks and months may be partial.</p>';
    echo '<p role="status">'.esc_html(implode(' · ',array_unique($r['notes']))).'</p>';
    if ('search' === $tab) {
        echo '<p>Google uses Pacific dates. Final results may lag by several days and omit rare queries.</p>';
        if (current_user_can('manage_options')) echo '<p><a href="admin.php?page=ministore-seo">Storefront SEO</a> · <a href="edit.php?post_type=product">Product SEO</a> · <a href="edit-tags.php?taxonomy=product_cat&amp;post_type=product">Category SEO</a></p>';
    }
    if ('journey' === $tab) echo '<p>Independent event counts, including repeats. Visits, browser actions and WooCommerce payments cannot be linked into a verified funnel. Checkout begin measures a click.</p>';
    if ('traffic' === $tab) echo '<p>Provider classifications only. Missing referrers do not establish direct traffic. Campaign parameters may be excluded.</p>';
    if ('products' === $tab) echo '<p>Sales exclude tax and include item refunds. Stock is current parent stock. One category per product. Views and adds are browser events.</p>';
    if ('ecommerce' === $tab) echo '<p>Current status of orders placed in this period. Revenue follows payment and refund dates. Cash on delivery requires completion or refund and a paid date. Gross sales exclude tax and costs.</p>';
    cards($r);
    foreach ($r['series'] as $name=>$series) chart($name,$series,$group);
    foreach ($r['tables'] as $title=>[$headers,$rows]) {
        echo '<section><h2>'.esc_html($title).'</h2>';
        table($title,$headers,$rows,!in_array($title,['Product performance','Payment methods'],true));
        echo '</section>';
    }
    echo '<p>— means unavailable or undefined. Ranked results can omit small counts. Tracking choices and reporting delays affect comparisons.</p>';
    if ('reports' === $tab) schedule_form($r,$d);
    echo '</div>';
}
