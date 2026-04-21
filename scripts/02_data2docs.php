<?php

$baseDir = __DIR__ . '/../data';
$docsDir = __DIR__ . '/../docs';
if (!is_dir($docsDir)) {
    mkdir($docsDir, 0755, true);
}

$types = json_decode(file_get_contents($baseDir . '/route_types.json'), true);
$routes = json_decode(file_get_contents($baseDir . '/routes.json'), true);
$details = json_decode(file_get_contents($baseDir . '/route_details.json'), true);

$typeMap = [];
foreach ($types as $t) {
    if ($t['typeid'] === '0') {
        continue;
    }
    $typeMap[$t['typeid']] = $t['type'];
}

$stopsMap = [];
$docRoutes = [];
$docRouteStops = [];

foreach ($details as $route) {
    $routeId = (string) $route['id'];

    $typeName = '';
    foreach ($typeMap as $tid => $tname) {
        $ids = explode(',', $tid);
        if (in_array($route['typeid'], $ids, true)) {
            $typeName = $tname;
            break;
        }
    }

    $subRoutes = [];
    foreach ($route['pathAttrs'] as $attr) {
        $subRoutes[] = [
            'sub_route_id' => (string) $attr['id'],
            'sub_route_name' => $attr['name'],
        ];
    }

    $docRoutes[] = [
        'route_id' => $routeId,
        'route_name' => $route['name'],
        'type' => $typeName,
        'departure' => $route['Dept'],
        'destination' => $route['Dest'],
        'direction_type' => match ($route['GoAndBack']) {
            '0' => 'loop',
            '1' => 'one_way',
            default => 'round_trip',
        },
        'sub_routes' => $subRoutes,
    ];

    $stops = $route['stops'];
    $dirItems = is_array($stops) && array_is_list($stops)
        ? array_map(null, array_keys($stops), $stops)
        : array_map(null, array_keys($stops), array_values($stops));

    foreach ($dirItems as [$dirKey, $stopList]) {
        $direction = match ((string) $dirKey) {
            '0' => 'outbound',
            '1' => 'inbound',
            default => 'outbound',
        };

        foreach ($stopList as $stop) {
            $locationId = (string) $stop['locationId'];

            if (!isset($stopsMap[$locationId])) {
                $stopsMap[$locationId] = [
                    'stop_id' => $locationId,
                    'stop_name' => $stop['name'],
                    'latitude' => (float) $stop['lat'],
                    'longitude' => (float) $stop['lon'],
                ];
            }

            $docRouteStops[] = [
                'route_id' => $routeId,
                'direction' => $direction,
                'stop_sequence' => (int) $stop['stopSeq'],
                'stop_id' => $locationId,
                'stop_name' => $stop['name'],
            ];
        }
    }
}

usort($docRoutes, fn($a, $b) => $a['route_id'] <=> $b['route_id']);

$docStops = array_values($stopsMap);
usort($docStops, fn($a, $b) => $a['stop_id'] <=> $b['stop_id']);

usort($docRouteStops, fn($a, $b) =>
    $a['route_id'] <=> $b['route_id']
    ?: ($a['direction'] === 'outbound' ? 0 : 1) <=> ($b['direction'] === 'outbound' ? 0 : 1)
    ?: $a['stop_sequence'] <=> $b['stop_sequence']
);

$jsonFlags = JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT;
file_put_contents($docsDir . '/routes.json', json_encode($docRoutes, $jsonFlags));
file_put_contents($docsDir . '/stops.json', json_encode($docStops, $jsonFlags));
file_put_contents($docsDir . '/route_stops.json', json_encode($docRouteStops, $jsonFlags));

echo sprintf("routes.json: %d routes\n", count($docRoutes));
echo sprintf("stops.json: %d stops\n", count($docStops));
echo sprintf("route_stops.json: %d entries\n", count($docRouteStops));
