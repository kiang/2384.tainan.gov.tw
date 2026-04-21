<?php

require __DIR__ . '/../vendor/autoload.php';

use GuzzleHttp\Client;

$client = new Client([
    'base_uri' => 'https://2384.tainan.gov.tw/',
    'timeout' => 30,
    'headers' => [
        'User-Agent' => 'Mozilla/5.0',
        'Referer' => 'https://2384.tainan.gov.tw/NewTNBusWeb/gisInfo.html?Lang=cht',
    ],
]);

$baseDir = __DIR__ . '/../data';
if (!is_dir($baseDir)) {
    mkdir($baseDir, 0755, true);
}

$typeList = postJson($client, 'IMP/jsp/rwd_api/ajax_ParamInfo.jsp', [
    'paramType' => 'GetPathTypeList',
    'Lang' => 'cht',
    'prj' => 'tn',
]);

file_put_contents($baseDir . '/route_types.json', json_encode($typeList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "Saved " . count($typeList) . " route types\n";

$allTypeIds = array_column($typeList, 'typeid');
$routeList = postJson($client, 'IMP/jsp/rwd_api/ajax_ParamInfo.jsp', [
    'paramType' => 'GetPathList',
    'TypeId' => implode(',', $allTypeIds),
    'Lang' => 'cht',
    'prj' => 'tn',
]);

file_put_contents($baseDir . '/routes.json', json_encode($routeList, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "Saved " . count($routeList) . " routes\n";

$routeDetails = [];
foreach ($routeList as $i => $route) {
    $id = $route['id'];
    echo sprintf("[%d/%d] Fetching route %s (%s)...\n", $i + 1, count($routeList), $id, $route['name']);

    $pathInfo = postJson($client, 'IMP/jsp/rwd_api/ajax_ParamInfo.jsp', [
        'paramType' => 'GetPathInfo',
        'RouteId' => $id,
        'Lang' => 'cht',
        'prj' => 'tn',
    ]);

    $goback = $pathInfo['GoAndBack'] ?? '2';

    $stops = [];
    $directions = ($goback === '2') ? [0, 1] : [intval($goback)];
    foreach ($directions as $dir) {
        $info = postJson($client, 'IMP/jsp/rwd_api/ajax_routeinfo.jsp', [
            'id' => $id,
            'goback' => $dir,
            'lang' => 'cht',
            'prj' => 'tn',
        ]);
        $stops[$dir] = $info['data'] ?? [];
    }

    $routeDetails[$id] = [
        'id' => $id,
        'name' => $route['name'],
        'type' => $route['type'] ?? '',
        'typeid' => $route['typeid'] ?? '',
        'Dept' => $route['Dept'] ?? $pathInfo['Dept'] ?? '',
        'Dest' => $route['Dest'] ?? $pathInfo['Dest'] ?? '',
        'GoAndBack' => $goback,
        'pathAttrs' => $info['pathAttrs'] ?? [],
        'stops' => $stops,
    ];

    usleep(200000);
}

file_put_contents($baseDir . '/route_details.json', json_encode($routeDetails, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
echo "Saved details for " . count($routeDetails) . " routes to data/route_details.json\n";

function postJson(Client $client, string $uri, array $params): array
{
    $response = $client->post($uri, ['form_params' => $params]);
    $body = (string) $response->getBody();
    return json_decode($body, true) ?? [];
}
