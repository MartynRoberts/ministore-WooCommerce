<?php
/** Plugin Name: MiniStore Website Insights */
namespace MiniInsights;
defined('ABSPATH') || exit;
define('MINISTORE_INSIGHTS',true);
require_once __DIR__.'/insights/upstream/website-insights.php';
foreach (['calendar','providers','sales','report','settings','admin'] as $module) require_once __DIR__.'/insights/'.$module.'.php';

add_filter('user_has_cap',static function ($caps,$required) {
    if (in_array('view_website_insights',$required,true) && (!empty($caps['manage_options']) || !empty($caps['view_woocommerce_reports']))) $caps['view_website_insights'] = true;
    return $caps;
},10,2);

add_action('admin_menu',static function () {
    $hook = add_menu_page('Website Insights','Website Insights','view_website_insights','website-insights',__NAMESPACE__.'\page','dashicons-chart-area',3);
    if (!$hook) return;
    add_action('load-'.$hook,static function () {
        \WebsiteInsights\Dashboard::load();
        wp_enqueue_style('mini-insights',plugins_url('insights/admin.css',__FILE__),['wi-ui'],'1');
        wp_enqueue_script('mini-insights',plugins_url('insights/table.js',__FILE__),['wi-ui'],'1',true);
    });
});

add_action('sme_overview_insights',static function () {
    if (!current_user_can('view_website_insights')) return;
    $d = dates('30');
    $GLOBALS['mini_readonly'] = true;
    try {
        $r = report('overview',$d);
    } finally { unset($GLOBALS['mini_readonly']); }
    echo '<section class="sme-card sme-performance"><div class="sme-row"><h2>Website Insights</h2><a href="'.esc_url(url('overview')).'">View full report →</a></div><p>Last 30 completed days vs previous 30</p>';
    echo '<p>'.esc_html(implode(' · ',array_unique($r['notes']))).'</p>';
    $r['metrics'] = array_intersect_key($r['metrics'],array_flip(['Visitors','Paid orders','Revenue','Items sold']));
    cards($r,true);
    if ($r['series']) chart(array_key_first($r['series']),reset($r['series']),'day',true);
    echo '</section>';
});
