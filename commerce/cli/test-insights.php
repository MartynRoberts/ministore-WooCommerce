<?php
// Read-only order fixtures. No calls to save, checkout, gateways or refund creation.
if (!defined('WP_CLI') || !\MiniInsights\local_demo()) throw new RuntimeException('Local MiniStore only.');
function mi_check($condition,$label) {
    if (!$condition) throw new RuntimeException($label);
}
class MI_TestOrder {
    public function __construct(public $status='completed',public $method='stripe',public $refund=false,public $full=false) {}
    public function get_date_created(){ return new DateTimeImmutable('2026-03-29 12:00 UTC'); }
    public function get_date_paid(){ return $this->get_date_created(); }
    public function get_status(){ return $this->status; }
    public function has_status($values){ return in_array($this->status,$values,true); }
    public function get_payment_method(){ return $this->method; }
    public function get_currency(){ return 'GBP'; }
    public function get_shipping_total(){ return !$this->refund ? 4 : ($this->full ? -4 : 0); }
    public function get_total_tax(){ return !$this->refund ? 6 : ($this->full ? -6 : -2); }
    public function get_amount(){ return $this->full ? 40 : 12; }
    public function get_items($kind='line_item'){ return 'fee' === $kind ? [] : [new class($this->refund,$this->full) {
        public function __construct(public $refund,public $full) {}
        public function get_product_id(){ return 27; }
        public function get_variation_id(){ return 999; }
        public function get_quantity(){ return !$this->refund ? 3 : ($this->full ? -3 : -1); }
        public function get_subtotal(){ return 36; }
        public function get_total(){ return !$this->refund ? 30 : ($this->full ? -30 : -10); }
    }]; }
    public function get_total(){ return 40; }
}
foreach ([false,true] as $full) {
    $fixture = ['daily'=>['2026-03-29'=>\MiniInsights\empty_day()]];
    $order = new MI_TestOrder($full?'refunded':'completed');
    foreach (['created','payment'] as $kind) \MiniInsights\record($fixture,$kind,$order);
    foreach (['pending','failed','cancelled','on-hold'] as $status) \MiniInsights\record($fixture,'payment',new MI_TestOrder($status));
    \MiniInsights\record($fixture,'payment',new MI_TestOrder('processing','cod'));
    \MiniInsights\record($fixture,'refund',new MI_TestOrder('completed','stripe',true,$full),$order);
    $m = \MiniInsights\averages($fixture['daily']['2026-03-29']);
    foreach (['Revenue'=>$full?0:28,'Paid orders'=>1,'Orders'=>1,'Items sold'=>3,'Average order value'=>40,'Shipping'=>$full?0:4,
        'Gross product sales'=>36,'Discounts'=>6,'Refunds'=>$full?40:12,'Tax'=>$full?0:4,'Net product sales'=>$full?0:20,'Units returned'=>$full?3:1] as $key=>$expected) mi_check($expected == $m[$key],$key);
    mi_check(($full?0:20)==$fixture['products'][27]['Sales'],'Parent attribution');
}
foreach (['2026-03-29'=>23,'2026-10-25'=>25] as $day=>$hours) {
    [$a,$b] = \MiniInsights\bounds([$day,$day]);
    mi_check($b-$a+1 === 3600*$hours,'London DST');
}
mi_check(\MiniInsights\dates('custom','year','2024-02-29','2024-02-29')[2]==='2023-02-28','Leap comparison');
mi_check(\MiniInsights\safe_cell(' =cmd')==="' =cmd" && -4===\MiniInsights\safe_cell(-4),'CSV');
mi_check(\MiniInsights\clean_label('/orders/123')==='[private route]' && \MiniInsights\clean_label('/help?name=private')==='/help','Path privacy');
foreach ([401=>403,403=>403,429=>429,500=>503,200=>503] as $code=>$expected) {
    try { \MiniInsights\decode_umami(['response'=>['code'=>$code],'body'=>'invalid']); throw new Exception('Accepted malformed response'); }
    catch (RuntimeException $error) { mi_check($expected===$error->getCode(),'Status handling'); }
}
mi_check(null===\MiniInsights\visitor_metrics(['visitors'=>0,'visits'=>0,'pageviews'=>0,'bounces'=>0,'totaltime'=>0])['Bounce %'],'Empty analytics');
$cfg = \MiniInsights\config();
$sample = ['visitors'=>4,'pageviews'=>12,'visits'=>6,'bounces'=>3,'totaltime'=>60];
$raw = \MiniInsights\decode_umami(['response'=>['code'=>200],'body'=>wp_json_encode($sample)]);
$metrics = \MiniInsights\parse_umami('stats',$raw,[],$cfg);
mi_check($metrics['Views per visit']==2 && $metrics['Bounce %']==50 && $metrics['Seconds per visit']==10,'Synthetic API statistics');
$paths = \MiniInsights\parse_umami('metrics',[['x'=>'/products/1?secret=1','y'=>2],['x'=>'/products/1/','y'=>3],['x'=>'/orders/private','y'=>1]],['type'=>'path'],$cfg);
mi_check($paths===['/products/1'=>5],'Safe combined paths');
$events = \MiniInsights\parse_umami('event-data/values',[['value'=>'1','total'=>8],['value'=>'private','total'=>1]],['propertyName'=>'product_id'],$cfg);
mi_check($events===[1=>8],'Product IDs');
$test_id = wp_generate_uuid4();
$one = \MiniInsights\cached('test',[$test_id],30,fn()=>['value'=>5]);
$two = \MiniInsights\cached('test',[$test_id],30,fn()=>['value'=>7]);
$GLOBALS['mini_refresh'] = true;
$backup = \MiniInsights\cached('test',[$test_id],30,static function () {throw new RuntimeException('Rate limited',429);});
unset($GLOBALS['mini_refresh']);
mi_check(!empty($backup['stale']) && 5===$backup['value'],'Stale rate limit backup');
mi_check($one['value']===$two['value'] && $two['cached'],'Cache scope');
$admin = get_user_by('login','admin');
wp_set_current_user($admin->ID);
mi_check(isset(\MiniInsights\tabs()['settings']),'Admin');
$editor = get_user_by('login','store-editor');
wp_set_current_user($editor->ID);
mi_check(!current_user_can('view_website_insights'),'Editor');
$original = $GLOBALS['current_user'];
$manager = clone $original;
$manager->allcaps = get_role('shop_manager')->capabilities;
$GLOBALS['current_user'] = $manager;
mi_check(current_user_can('view_website_insights') && isset(\MiniInsights\tabs()['products']) && !isset(\MiniInsights\tabs()['search']),'Shop Manager');
$manager->allcaps = ['read'=>true,'view_website_insights'=>true];
mi_check(!isset(\MiniInsights\tabs()['ecommerce']) && !\MiniInsights\allow('export'),'Traffic only');
$GLOBALS['current_user'] = $original;
WP_CLI::success('Financial, dates, roles, CSV, privacy, provider and cache checks passed.');
