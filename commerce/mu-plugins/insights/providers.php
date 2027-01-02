<?php
namespace MiniInsights;
use WebsiteInsights\Reports;
defined('ABSPATH') || exit;

const EVENTS = ['hero_shop_select','category_select','category_promotion_select','product_search','search_suggestion_select','search_results_view_all','product_select','product_view','basket_add','basket_remove','basket_quantity','basket_view','checkout_begin','checkout_started','delivery_select','payment_initiated','order_placed','payment_confirmed','favourite_add','favourite_remove','favourites_clear'];
const DIMENSIONS = [
    'visitors'=>['device'=>'Devices','browser'=>'Browsers','os'=>'Operating systems','country'=>'Countries','screen'=>'Screen sizes'],
    'traffic'=>['referrer'=>'Referrers','channel'=>'Channels','utmSource'=>'Campaign sources','utmMedium'=>'Campaign mediums','utmCampaign'=>'Campaigns','entry'=>'Landing pages'],
    'pages'=>['path'=>'Page views','entry'=>'Landing pages','event'=>'Events'],
    'journey'=>['event'=>'Events'],
];

function clean_label(string $text): string {
    if (filter_var($text,FILTER_VALIDATE_IP)) return '[redacted]';
    $text = sanitize_text_field(rawurldecode($text));
    if (preg_match('~^https?://~i',$text)) $text = (string)wp_parse_url($text,PHP_URL_PATH);
    $text = preg_replace('~[?#].*$~','',$text);
    if (str_starts_with($text,'/')) return preg_match('~^/(?:help|products(?:/[1-9]\d{0,5})?|basket|checkout|favourites)?/?$~D',$text) ? (rtrim($text,'/') ?: '/') : '[private route]';
    if (preg_match('~@|(?:\d[ ().+-]*){7}|[/\\\\]~',$text) && !preg_match('/^20\d{6}$/D',$text)) return '[redacted]';
    return wp_html_excerpt($text,90);
}

function cached(string $source,array $params,int $ttl,callable $fetch): array {
    $cfg = config();
    $key = 'mini_wi_'.md5(wp_json_encode([$source,$params,$cfg['generation'],zone()->getName(),get_current_blog_id(),get_option('woocommerce_currency')]));
    $saved = get_transient($key);
    if ($saved && $saved['time'] + $ttl > time() && empty($GLOBALS['mini_refresh'])) return $saved + ['cached'=>true];
    if (!empty($GLOBALS['mini_readonly'])) {
        if ($saved) return $saved + ['stale'=>true];
        throw new \RuntimeException('Open the full report to refresh.');
    }
    try {
        if (get_transient($key.'_busy')) throw new \RuntimeException('Refresh pending.',429);
        set_transient($key.'_busy',1,60);
        try {
            $data = $fetch() + ['time'=>time()];
            set_transient($key,$data,$ttl + DAY_IN_SECONDS);
            return $data;
        } finally {
            delete_transient($key.'_busy');
        }
    } catch (\RuntimeException $e) {
        if ($saved && in_array($e->getCode(),[429,503],true)) return $saved + ['stale'=>true];
        throw $e;
    }
}

function decode_umami($response): array {
    $code = wp_remote_retrieve_response_code($response);
    if (in_array($code,[401,403],true)) throw new \RuntimeException('Umami access denied. Check the reporting key and site permissions.',403);
    if (429 === $code) throw new \RuntimeException('Umami rate limit reached. Try later.',429);
    if (200 !== $code) throw new \RuntimeException('Umami unavailable. Check the endpoint, website ID and API version.',503);
    $data = json_decode(wp_remote_retrieve_body($response),true);
    if (!is_array($data) || isset($data['error'])) throw new \RuntimeException('Invalid Umami response.',503);
    return $data;
}

function umami(string $path,array $period,array $query=[]): array {
    $cfg = config();
    $host = 'cloud' === $cfg['provider'] ? 'https://api.umami.is/v1' : (string)getenv('MINISTORE_UMAMI_API');
    $token = (string)getenv('cloud' === $cfg['provider'] ? 'MINISTORE_UMAMI_CLOUD_TOKEN' : 'MINISTORE_UMAMI_TOKEN');
    if (!preg_match('~^https://[a-z0-9.-]+/(?:api|v1)$~iD',$host) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/iD',$cfg['website']) || !$token) {
        throw new \RuntimeException('Configure the website UUID, approved API and server reporting key.');
    }
    if (restricted()) throw new \RuntimeException('External reporting is disabled on this installation.');
    [$from,$to] = bounds($period);
    $scope = md5($host.$cfg['website'].wp_hash($token));
    $pause = 'mini_pause_'.$scope;
    if (get_transient($pause) === 'denied') throw new \RuntimeException('Access denied. Check credentials.',403);
    $result = cached('umami',[$scope,$period,$path,$query],3600,static function () use ($pause,$host,$token,$cfg,$path,$from,$to,$query) {
        if (get_transient($pause)) throw new \RuntimeException('Umami temporarily paused.',429);
        $url = $host.'/websites/'.$cfg['website'].'/'.$path.'?'.http_build_query($query + ['startAt'=>$from*1000,'endAt'=>$to*1000+999,'timezone'=>zone()->getName()]);
        try {
            $body = decode_umami(wp_safe_remote_get($url,['timeout'=>4,'redirection'=>0,'limit_response_size'=>524288,'headers'=>['Authorization'=>'Bearer '.$token]]));
            $out = parse_umami($path,$body,$query,$cfg);
            update_option('mini_wi_success',time(),false);
            return ['data'=>$out];
        } catch (\RuntimeException $e) {
            set_transient($pause,403 === $e->getCode() ? 'denied' : 'pause',120);
            throw $e;
        }
    });
    return $result;
}

function parse_umami(string $path,array $body,array $query,array $cfg): array {
    $out = [];
    if ('stats' === $path) $out = visitor_metrics($body);
    elseif ('stats/series' === $path) {
        if (!is_array($body['series'] ?? null)) throw new \RuntimeException('Daily values unavailable.');
        foreach ($body['series'] as $point) {
            if (!is_string($point['x'] ?? null)) throw new \RuntimeException('Invalid date.');
            $date = substr($point['x'] ?? '',0,10);
            if (!preg_match('/^\d{4}-\d\d-\d\d$/D',$date)) throw new \RuntimeException('Invalid series date.');
            $out[$date] = visitor_metrics($point);
        }
    } else {
        if (!array_is_list($body)) throw new \RuntimeException('Invalid breakdown.');
        foreach ($body as $point) {
            $value = $point['x'] ?? $point['value'] ?? '';
            $count = $point['y'] ?? $point['total'] ?? null;
            if (!is_scalar($value) || !is_numeric($count) || $count<0) throw new \RuntimeException('Invalid breakdown values.');
            if (in_array($query['type'] ?? '',['entry','path'],true) && !str_starts_with((string)$value,'/')) continue;
            if ('referrer' === ($query['type'] ?? '') && preg_match('~^https?://~i',(string)$value)) $value = wp_parse_url($value,PHP_URL_HOST);
            if (filter_var($value,FILTER_VALIDATE_IP)) continue;
            if ('event-data/values' === $path && 'category' !== ($query['propertyName'] ?? '') && !preg_match('/^[1-9]\d{0,5}$/D',(string)$value)) continue;
            $label = clean_label((string)$value) ?: 'Unspecified';
            if ('[private route]' === $label || '[redacted]' === $label) continue;
            if ('event' === ($query['type'] ?? '') && !in_array($label,$cfg['events'],true)) continue;
            $out[$label] = ($out[$label] ?? 0) + (int)$count;
        }
    }
    return $out;
}

function visitor_metrics(array $raw): array {
    foreach (['visitors','visits','pageviews','bounces','totaltime'] as $field) {
        if (!is_numeric($raw[$field] ?? null) || !is_finite((float)$raw[$field]) || $raw[$field]<0) throw new \RuntimeException('Umami statistics incomplete.');
    }
    $n = $raw['visits'];
    return ['Visitors'=>$raw['visitors'],'Page views'=>$raw['pageviews'],'Visits'=>$n,'Views per visit'=>$n ? $raw['pageviews']/$n : null,
        'Seconds per visit'=>$n ? $raw['totaltime']/$n : null,'Bounce %'=>$n ? 100*$raw['bounces']/$n : null];
}

function analytics(array $period,string $tab): array {
    $cfg = config();
    $search = 'search' === $tab;
    if ('demo' === $cfg['provider'] && local_demo()) return demo($period,$search);
    if ($search || 'ga4' === $cfg['provider']) {
        if (!($search ? $cfg['site'] : $cfg['property'])) throw new \RuntimeException('Google property disconnected.');
        if (restricted()) throw new \RuntimeException('External Google reporting disabled locally.');
        $section = $search ? 'search' : (['traffic'=>'traffic','visitors'=>'traffic','pages'=>'content'][$tab] ?? 'overview');
        $google = $cfg + ['hours'=>12,'mode'=>'live','timezone'=>zone()->getName()];
        $raw = Reports::get($google,array_merge($period,$period),$section,!empty($GLOBALS['mini_refresh']),!empty($GLOBALS['mini_readonly']));
        $data = ['time'=>$raw['time'],'cached'=>true,'stale'=>isset($raw['stale']),'daily'=>[],'tables'=>[]];
        $labels = $search ? ['Clicks','Impressions','CTR %','Average position'] : ['Visitors','Page views','Visits'];
        $row = $search ? array_slice($raw['summary'][0] ?? [],1) : ($raw['current'][0] ?? []);
        $data['metrics'] = $row ? array_combine($labels,array_slice($row,0,count($labels))) : [];
        foreach ($raw['trend'] ?? [] as $r) {
            $date = $search ? $r[0] : substr($r[0],0,4).'-'.substr($r[0],4,2).'-'.substr($r[0],6);
            $data['daily'][$date] = [$labels[0]=>$r[1],$labels[1]=>$r[2]];
        }
        if ($search) {
            foreach (['queries','pages','devices'] as $k) $data['tables'][ucfirst($k)] = $raw[$k] ?? [];
        } else {
            foreach (Reports::GROUPS[$section] as $k) {
                $rows = $raw['events' === $k ? 'current_events' : $k] ?? [];
                if ($rows) $data['tables']['events' === $k ? 'Events' : Reports::TABLES[$k][0]] = array_column($rows,1,0);
            }
        }
        return $data;
    }
    if ('off' === $cfg['provider']) throw new \RuntimeException('Visitor reporting disconnected.');
    $stats = umami('stats',$period);
    $data = ['metrics'=>$stats['data'],'daily'=>[],'tables'=>[]] + $stats;
    try {
        if (in_array($tab,['overview','visitors','reports'],true)) {
            $series = umami('stats/series',$period,['unit'=>'day']);
            $data['daily'] = array_intersect_key($series['data'],array_flip(days($period)));
            if (count($data['daily']) < count(days($period))) $data['warning'] = 'Some dates are missing. Trends include reported dates only.';
            if (!empty($series['stale'])) $data['stale'] = true;
        }
        foreach (DIMENSIONS[$tab] ?? [] as $type=>$name) {
            $part = umami('metrics',$period,['type'=>$type,'limit'=>100]);
            $data['tables'][$name] = $part['data'];
            if (!empty($part['stale'])) $data['stale'] = true;
        }
        if ('pages' === $tab || 'products' === $tab) {
            $part = umami('event-data/values',$period,['event'=>$cfg['events']['category_select'],'propertyName'=>'category']);
            $data['tables']['Category selections'] = $part['data'];
        }
        if ('products' === $tab) {
            foreach (['product_view','basket_add','product_select'] as $event) {
                $part = umami('event-data/values',$period,['event'=>$cfg['events'][$event],'propertyName'=>'product_select' === $event ? 'product-id' : 'product_id']);
                $data['by_id'][$event] = $part['data'];
            }
        }
    } catch (\RuntimeException $e) {
        $data['warning'] = $e->getMessage();
    }
    return $data;
}
