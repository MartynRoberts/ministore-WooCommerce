<?php
namespace MiniInsights;
defined('ABSPATH') || exit;

function allow(string $area): bool {
    return current_user_can('manage_options') || current_user_can('mini_insights_'.$area)
        || (in_array($area,['orders','revenue','products','export'],true) && current_user_can('view_woocommerce_reports'));
}

function tabs(): array {
    $tabs = ['overview'=>'Overview','visitors'=>'Visitors','traffic'=>'Traffic sources','pages'=>'Pages'];
    if (allow('orders') || allow('revenue')) $tabs['ecommerce'] = 'Ecommerce';
    if (allow('products')) $tabs['products'] = 'Products';
    $tabs['journey'] = 'Customer journey';
    if (allow('search')) $tabs['search'] = 'Search performance';
    if (allow('schedule')) $tabs['reports'] = 'Reports';
    if (current_user_can('manage_options')) $tabs['settings'] = 'Settings';
    return $tabs;
}

function source(array &$out,string $name,callable $get): array {
    try {
        $data = $get();
        $state = !empty($data['stale']) ? 'Stale backup' : (!empty($data['cached']) ? 'Cached' : 'Updated');
        $out['notes'][] = $name.' · '.$state.' '.wp_date('j M H:i',$data['time']);
        if (!empty($data['warning'])) $out['notes'][] = $data['warning'];
        if (!empty($data['excluded'])) $out['notes'][] = 'Excluded other currencies or refunds without an eligible payment.';
        return $data;
    } catch (\Throwable $e) {
        $out['notes'][] = $name.' · '.($e instanceof \RuntimeException ? $e->getMessage() : 'Report unavailable.');
        return [];
    }
}

function product_tables(array &$out,array $woo,array $previous,array $web): void {
    $cat = catalogue();
    if ($cat['limited']) $out['notes'][] = 'Stock limited to the first 1,000 published products.';
    $rows = $groups = [];
    $posts = array_keys($cat['items']);
    if ($posts) {
        _prime_post_caches($posts,false,true);
        $images = array_filter(array_map('get_post_thumbnail_id',$posts));
        if ($images) _prime_post_caches(array_unique($images),false,true);
    }
    $ids = array_count_values(array_column($cat['items'],4));
    foreach ($cat['items'] + $woo['products'] + ($previous['products'] ?? []) as $id=>$_) {
        [$name,$sku,$category,$stock,$source] = $cat['items'][$id] ?? ['Archived #'.$id,'','Unclassified','—',0];
        $p = $woo['products'][$id] ?? [];
        $units = $p['Units'] ?? 0;
        $sales = round($p['Sales'] ?? 0,2);
        $groups[$category] ??= [$category,0,0,0];
        $groups[$category][1] += $units;
        $groups[$category][2] += $sales;
        $groups[$category][3] += $p['Returned'] ?? 0;
        $event = fn($key)=>$source && 1 === $ids[$source] ? ($web['by_id'][$key][$source] ?? null) : null;
        $rows[] = [$name,$sku,$category,$event('product_view'),$event('product_select'),$event('basket_add'),$units,$sales,$p['Returned'] ?? 0,
            $p['Refunded value'] ?? 0,$stock,$previous ? $units-($previous['products'][$id]['Units'] ?? 0) : null,$id];
    }
    usort($rows,fn($a,$b)=>$b[6]<=>$a[6] ?: $b[7]<=>$a[7]);
    usort($groups,fn($a,$b)=>$b[2]<=>$a[2]);
    $out['tables']['Product performance'] = [['Product','SKU','Category','Views','Selections','Adds','Units','Sales','Returns','Refund value','Stock','Unit change','Woo ID'],$rows];
    $out['tables']['Categories'] = [['Category','Units','Sales','Returns'],$groups];
}

function report(string $tab,array $dates): array {
    $out = ['metrics'=>[],'old'=>[],'series'=>[],'tables'=>[],'notes'=>[]];
    $cfg = config();
    $search = 'search' === $tab;
    $provider = 'demo' === $cfg['provider'] ? 'Simulated '.($search ? 'search' : 'traffic') : ($search ? 'Search Console' : ($cfg['provider']==='ga4' ? 'GA4' : 'Umami'));
    $trade = in_array($tab,['ecommerce','products','overview','journey','reports'],true) && (allow('orders') || allow('revenue') || ('products' === $tab && allow('products')));
    $webs = $sales = [];
    foreach (['metrics','old'] as $i=>$slot) {
        $period = array_slice($dates,2*$i,2);
        $web = $woo = [];
        $suffix = $i ? ' (previous)' : '';
        if ('ecommerce' !== $tab && !($i && 'products' === $tab)) {
            $web = source($out,$provider.$suffix,fn()=>analytics($period,$tab));
            $m = $web['metrics'] ?? [];
            if (!$m && $web) $out['notes'][] = 'No processed figures'.$suffix.'.';
            $out[$slot] = match ($tab) {
                'products'=>[],
                'journey'=>array_intersect_key($m,['Visits'=>1]),
                'visitors','search'=>$m,
                default=>array_slice($m,0,3)
            };
            if (!empty($web['daily']) && in_array($tab,['visitors','overview','search'],true)) $out['series']['Website'][$slot] = $web['daily'];
        }
        if ($trade) {
            $woo = source($out,'WooCommerce'.$suffix,fn()=>sales($period));
            $keys = [];
            if (allow('orders')) $keys = ORDER_COUNTS;
            if (allow('revenue')) $keys = array_merge($keys,MONEY,['Items sold','Items per order','Units returned']);
            if ('ecommerce' !== $tab) $keys = array_intersect(['Orders','Paid orders','Revenue','Average order value','Items sold','Refunds'],$keys);
            if ('journey' === $tab) $keys = array_intersect($keys,['Orders','Paid orders']);
            $allowed = array_flip($keys);
            $out[$slot] += array_intersect_key($woo['metrics'] ?? [],$allowed);
            if ('products' === $tab) $out[$slot] = [];
            if ($woo && $keys && !in_array($tab,['journey','products'],true)) {
                $out['series']['Store'][$slot] = array_map(fn($r)=>array_intersect_key($r,$allowed),$woo['daily']);
            }
        }
        $webs[] = $web;
        $sales[] = $woo;
    }
    [$web,$before] = $webs;
    [$woo,$previous] = $sales;
    if ($woo && 'ecommerce' === $tab) {
        if (allow('orders')) $out['tables']['Order status'] = [['Status','Orders'],array_map(null,array_keys($woo['status']),array_values($woo['status']))];
        if (allow('revenue') && allow('orders')) {
            $rows = [];
            foreach ($woo['methods'] as $method=>$nums) $rows[] = [$method,...$nums];
            $out['tables']['Payment methods'] = [['Method','Paid','Refund transactions','Revenue'],$rows];
        }
    }
    if ($woo && allow('products') && in_array($tab,['products','reports'],true)) product_tables($out,$woo,$previous,$web);
    if ($search) {
        foreach ($web['tables'] ?? [] as $title=>$rows) {
            $out['tables'][$title] = [[$title,'Clicks','Impressions','CTR %','Position'],$rows];
        }
    }
    $names = [];
    if (in_array($tab,['pages','search'],true)) {
        foreach (catalogue()['items'] as $p) if ($p[4]) $names['/products/'.$p[4]] = $p[0];
        foreach ($out['tables']['Pages'][1] ?? [] as $i=>$row) $out['tables']['Pages'][1][$i][0] = $names[$row[0]] ?? $row[0];
    }
    $titles = 'ga4' === $cfg['provider'] && in_array($tab,['pages','traffic','visitors'],true) ? array_keys($web['tables'] ?? []) : DIMENSIONS[$tab] ?? [];
    if (in_array($tab,['products','pages'],true) && isset($web['tables']['Category selections'])) $titles[] = 'Category selections';
    foreach ($titles as $title) {
        if (!isset($web['tables'][$title])) continue;
        if ('Category selections' === $title) {
            $terms = get_terms(['taxonomy'=>'product_cat','hide_empty'=>false,'number'=>200]);
            if (is_array($terms)) foreach ($terms as $term) $names[$term->slug] = $term->name;
        }
        $rows = [];
        $pages = in_array($title,['Page views','Most viewed pages'],true);
        $total = $web['metrics']['Page views'] ?? 0;
        foreach ($web['tables'][$title] as $label=>$count) {
            $r = [$names[$label] ?? ($label==='/' ? 'Homepage' : $label),$count,$before['tables'][$title][$label] ?? null];
            if ($pages) $r[] = $total ? round(100*$count/$total,2) : null;
            $rows[] = $r;
        }
        $out['tables'][$title] = [$pages ? ['Page','Views','Previous','Share %'] : ['Name','Count','Previous'],$rows];
    }
    if ('journey' === $tab && isset($web['tables']['Events'])) {
        $rows = [];
        foreach (['product_view','basket_add','basket_view','checkout_started','payment_initiated','order_placed','payment_confirmed'] as $event) {
            $name = $cfg['events'][$event];
            $rows[] = [ucfirst(str_replace('_',' ',$event)),$web['tables']['Events'][$name] ?? null,$before['tables']['Events'][$name] ?? null];
        }
        $out['tables'] = ['Engagement'=>[['Action','Events','Previous'],$rows]] + $out['tables'];
    }
    if ('reports' === $tab && allow('search') && ($cfg['site'] || 'demo' === $cfg['provider'])) {
        foreach (['metrics','old'] as $i=>$slot) {
            $organic = source($out,'Organic search',fn()=>analytics(array_slice($dates,$i*2,2),'search'));
            $out[$slot] += $organic['metrics'] ?? [];
        }
    }
    return $out;
}
