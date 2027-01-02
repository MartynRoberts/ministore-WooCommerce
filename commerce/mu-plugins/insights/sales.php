<?php
namespace MiniInsights;
defined( 'ABSPATH' ) || exit;

const MONEY = ['Revenue','Average order value','Refunds','Gross product sales','Discounts','Net product sales','Shipping','Tax','Unallocated refunds','Fees'];
const ORDER_COUNTS = ['Orders','Paid orders','Completed','Cancelled','Failed','Refunded','Pending','On hold'];

function empty_day(): array {
    return array_fill_keys(array_merge(MONEY, ORDER_COUNTS, ['Items sold','Units returned']), 0);
}

function paid($order): bool {
    return $order && $order->get_date_paid() && ! $order->has_status(['pending','failed','cancelled','on-hold','checkout-draft'])
        && ('cod' !== $order->get_payment_method() || $order->has_status(['completed','refunded']));
}

// Separate creation cohorts from payment and refund flows. Refund lines carry negative amounts.
function record(array &$report, string $kind, $order, $parent = null): void {
    $refund = 'refund' === $kind;
    $sale = $refund ? $parent : $order;
    if ('created' !== $kind && !paid($sale)) {
        if ($refund) $report['excluded'] = true;
        return;
    }
    if ($sale->get_currency() !== get_woocommerce_currency()) {
        $report['excluded'] = true;
        return;
    }
    $date = 'payment' === $kind ? $order->get_date_paid() : $order->get_date_created();
    $key = wp_date('Y-m-d', $date->getTimestamp(), zone());
    if (!isset($report['daily'][$key])) return;
    $day = &$report['daily'][$key];
    if ('created' === $kind) {
        ++$day['Orders'];
        $status = wc_get_order_status_name($order->get_status());
        $report['status'][$status] = ($report['status'][$status] ?? 0) + 1;
        $label = ['completed'=>'Completed','failed'=>'Failed','cancelled'=>'Cancelled','refunded'=>'Refunded','pending'=>'Pending','on-hold'=>'On hold'][$order->get_status()] ?? '';
        if ($label) ++$day[$label];
        return;
    }
    $amount = $refund ? -abs((float)$order->get_amount()) : (float)$order->get_total();
    $day['Revenue'] += $amount;
    if ($refund) $day['Refunds'] -= $amount;
    else ++$day['Paid orders'];
    $method = sanitize_key($sale->get_payment_method()) ?: 'unknown';
    $report['methods'][$method] ??= [0,0,0];
    $report['methods'][$method][$refund ? 1 : 0]++;
    $report['methods'][$method][2] += $amount;
    $day['Shipping'] += $order->get_shipping_total();
    $day['Tax'] += $order->get_total_tax();
    $allocated = $order->get_shipping_total() + $order->get_total_tax();
    foreach ($order->get_items('fee') as $fee) {
        $allocated += $fee->get_total();
        $day['Fees'] += $fee->get_total();
    }
    foreach ($order->get_items() as $line) {
        $id = (int)$line->get_product_id();
        $units = abs((int)$line->get_quantity());
        $value = (float)$line->get_total();
        $allocated += $value;
        $report['products'][$id] ??= ['Units'=>0,'Sales'=>0,'Returned'=>0,'Refunded value'=>0];
        $product = &$report['products'][$id];
        $product['Sales'] += $value;
        $day['Net product sales'] += $value;
        if ($refund) {
            $day['Units returned'] += $units;
            $product['Returned'] += $units;
            $product['Refunded value'] -= $value;
        } else {
            $day['Items sold'] += $units;
            $product['Units'] += $units;
            $day['Gross product sales'] += $line->get_subtotal();
            $day['Discounts'] += $line->get_subtotal() - $value;
        }
    }
    if ($refund) $day['Unallocated refunds'] += round($allocated - $amount, wc_get_price_decimals());
}

function averages(array $m): array {
    $n = $m['Paid orders'];
    $m['Average order value'] = $n ? ($m['Revenue'] + $m['Refunds']) / $n : null;
    $m['Items per order'] = $n ? $m['Items sold'] / $n : null;
    return $m;
}

function sales(array $period): array {
    if (!function_exists('wc_get_orders')) throw new \RuntimeException('WooCommerce unavailable.');
    return cached('woo', $period, 600, static function () use ($period) {
        [$start,$end] = bounds($period);
        $report = ['daily'=>array_fill_keys(days($period), empty_day()), 'products'=>[], 'methods'=>[], 'status'=>[]];
        foreach (['created'=>'date_created','payment'=>'date_paid','refund'=>'date_created'] as $kind=>$field) {
            $refund = 'refund' === $kind;
            $args = ['type'=>$refund ? 'shop_order_refund' : 'shop_order', 'limit'=>100, 'orderby'=>'ID','order'=>'ASC',
                $field=>$start.'...'.$end, 'status'=>$refund ? 'any' : array_keys(wc_get_order_statuses())];
            if ($refund) unset($args['status']);
            if ('created' === $kind) $args['status'] = array_diff($args['status'], ['wc-checkout-draft','wc-auto-draft']);
            for ($page=1; ; ++$page) {
                $orders = wc_get_orders($args + ['page'=>$page]);
                if (!$orders) break;
                if ($page > 20) throw new \RuntimeException('More than 2,000 records in this interval. Select fewer days or use WooCommerce Analytics.');
                $parents = [];
                if ($refund) {
                    $ids = array_unique(array_filter(array_map(fn($r)=>$r->get_parent_id(), $orders)));
                    if ($ids) foreach (wc_get_orders(['type'=>'shop_order','include'=>$ids,'limit'=>100]) as $parent) $parents[$parent->get_id()] = $parent;
                }
                foreach ($orders as $order) record($report,$kind,$order,$refund ? ($parents[$order->get_parent_id()] ?? null) : null);
                if (count($orders)<100) break;
            }
        }
        $total = [];
        foreach (empty_day() as $name=>$_) $total[$name] = array_sum(array_column($report['daily'],$name));
        $report['metrics'] = averages($total);
        $report['daily'] = array_map(__NAMESPACE__.'\averages', $report['daily']);
        return $report;
    });
}

function catalogue(): array {
    return cached('catalogue', [], 900, static function () {
        $items = get_posts(['post_type'=>'product','post_status'=>'publish','numberposts'=>1001,'orderby'=>'ID','order'=>'ASC']);
        $result = ['items'=>[], 'limited'=>count($items)>1000];
        foreach (array_slice($items,0,1000) as $p) {
            $id = $p->ID;
            $terms = get_the_terms($id,'product_cat');
            $category = is_array($terms) ? $terms[0]->name : 'Unclassified';
            $stock = get_post_meta($id,'_stock_status',true);
            $qty = get_post_meta($id,'_stock',true);
            $threshold = get_post_meta($id,'_low_stock_amount',true);
            if ($threshold === '') $threshold = get_option('woocommerce_notify_low_stock_amount',2);
            if ($stock === 'instock' && is_numeric($qty) && $qty <= $threshold && 'yes' === get_post_meta($id,'_manage_stock',true)) $stock = 'low';
            $result['items'][$id] = [$p->post_title, get_post_meta($id,'_sku',true), $category, $stock, (int)get_post_meta($id,'_mini_source_id',true)];
        }
        return $result;
    });
}
