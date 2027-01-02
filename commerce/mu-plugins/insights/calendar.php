<?php
namespace MiniInsights;
use WebsiteInsights\Reports;
defined('ABSPATH') || exit;

function zone(): \DateTimeZone { return wp_timezone(); }

function bounds(array $period): array {
    $start = new \DateTimeImmutable($period[0],zone());
    $end = new \DateTimeImmutable($period[1],zone());
    return [$start->getTimestamp(),min(time(),$end->modify('+1 day')->getTimestamp()-1)];
}

function days(array $period): array {
    $keys = [];
    for ($date = new \DateTimeImmutable($period[0],zone()); $date->format('Y-m-d') <= $period[1]; $date=$date->modify('+1 day')) $keys[] = $date->format('Y-m-d');
    return $keys;
}

function dates(string $range,string $comparison='',string $from='',string $to=''): array {
    $now = new \DateTimeImmutable('today',zone());
    if (in_array($range,['28','week','year'],true)) {
        $from = $now->modify(['28'=>'-28 days','week'=>'monday this week','year'=>'first day of january'][$range])->format('Y-m-d');
        $to = ('28' === $range ? $now->modify('-1 day') : $now)->format('Y-m-d');
        $range = 'custom';
    }
    $d = Reports::dates(zone()->getName(),$range,$from,$to);
    if ('year' === $comparison) {
        foreach ([0,1] as $i) {
            $day = new \DateTimeImmutable($d[$i],zone());
            $prev = $day->modify('first day of this month')->modify('-1 year');
            $d[$i+2] = $prev->format('Y-m-').sprintf('%02d',min((int)$prev->format('t'),(int)$day->format('d')));
        }
    }
    return $d;
}

function demo(array $period,bool $search): array {
    if (!local_demo()) throw new \RuntimeException('Simulation unavailable.');
    $mode = config()['scenario'];
    if ('failure' === $mode) throw new \RuntimeException('Simulated API failure.');
    if ('missing' === $mode) throw new \RuntimeException('Simulated data unavailable.');
    $daily = [];
    $keys = days($period);
    foreach ($keys as $i=>$day) {
        if ('partial' === $mode && $i >= count($keys)-2) continue;
        $t = (int)(strtotime($day)/86400);
        $factor = match ($mode) {
            'growth'=>exp(($t-floor(time()/86400))/80),
            'decline'=>2-exp(($t-floor(time()/86400))/80),
            'empty'=>0, default=>1
        };
        $n = round((130+sin($t*0.91)*22+sin($t*.33)*28+cos($t*.127)*21)*$factor);
        $daily[$day] = $search ? ['Clicks'=>round($n*.27),'Impressions'=>round($n*4.3)] :
            ['Visitors'=>$n,'Page views'=>round($n*(2.7+sin($t)*.4)),'Visits'=>round($n*1.16)];
    }
    $tables = $by_id = $metrics = [];
    if ($daily) {
        $sum = fn($k)=>array_sum(array_column($daily,$k));
        if ($search) {
            $n = $sum('Clicks');
            $imps = $sum('Impressions');
            $metrics = ['Clicks'=>$n,'Impressions'=>$imps,'CTR %'=>$imps ? 100*$n/$imps : null,'Average position'=>$n ? 8.4 : null];
            if ($n) foreach (['Queries'=>['ministore','beauty essentials','home accessories'],'Pages'=>['/','/products','/products/1'],'Devices'=>['Mobile','Desktop','Tablet']] as $title=>$labels) {
                foreach ($labels as $i=>$label) {
                    $share = [.54,.32,.14][$i];
                    $tables[$title][] = [$label,round($n*$share),round($imps*$share),round(100*$n/$imps,2),[6,10,14][$i]];
                }
            }
        } else {
            $n = $sum('Visits');
            $metrics = visitor_metrics(['visitors'=>round($sum('Visitors')*(count($daily)>1 ? .92 : 1)),'pageviews'=>$sum('Page views'),'visits'=>$n,'bounces'=>round($n*.34),'totaltime'=>$n*108]);
            if ($n) {
                foreach (['Devices'=>['Mobile','Desktop','Tablet'],'Browsers'=>['Chrome','Safari','Firefox'],'Countries'=>['UK','France','Ireland'],
                    'Operating systems'=>['iOS','Windows','Android'],'Screen sizes'=>['375 × 812','1440 × 900','390 × 844'],
                    'Referrers'=>['google.com','instagram.com','bing.com'],'Channels'=>['Organic search','Direct','Social'],
                    'Campaign sources'=>['newsletter','instagram','partner'],'Campaign mediums'=>['email','social','referral'],'Campaigns'=>['Winter','New arrivals','Gift guide'],
                    'Landing pages'=>['/','/products','/products/1']] as $title=>$labels) {
                    foreach ($labels as $i=>$label) $tables[$title][$label] = round($n*[.51,.32,.17][$i]);
                }
                foreach (['/','/products','/products/1','/products/3','/help','/basket','/checkout'] as $i=>$label) $tables['Page views'][$label] = round($metrics['Page views']*[.31,.28,.14,.1,.08,.06,.03][$i]);
                $tables['Category selections'] = ['beauty'=>round($n*.11),'fragrances'=>round($n*.08),'furniture'=>round($n*.04)];
                foreach (EVENTS as $i=>$event) $tables['Events'][config()['events'][$event]] = round($n*[.18,.23,.04,.35,.08,.04,.68,.85,.26,.04,.03,.21,.16,.14,.1,.09,.07,.06,.12,.04,.01][$i]);
                foreach (['product_view'=>.85,'basket_add'=>.26,'product_select'=>.68] as $event=>$rate) {
                    for ($id=1;$id<=12;$id++) $by_id[$event][$id] = round($n*$rate*(13-$id)/78);
                }
            }
        }
    }
    return compact('metrics','daily','tables','by_id') + ['time'=>time(),'warning'=>'partial' === $mode ? 'Latest two dates awaiting processing.' : ''];
}
