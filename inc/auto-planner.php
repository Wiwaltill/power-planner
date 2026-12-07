<?php
/** Deterministic heuristic: respect capacity, avoid connector mixing, then balance individual loads. */
function auto_plan_groups(array $items): array {
    $groups = []; $count = 0;
    foreach ($items as $item) {
        $quantity = max(1, (int)$item['quantity']);
        $count += $quantity;
        if ($count > 10000) throw new InvalidArgumentException('Automatisch planen unterstützt bis zu 10.000 Einzelgeräte pro Stromkreis.');
        $data = [
            'device_id' => isset($item['device_id']) ? (int)$item['device_id'] : null,
            'name' => (string)$item['name'], 'brand' => (string)$item['brand'],
            'category' => (string)$item['category'], 'connector' => (string)($item['connector'] ?? ''),
            'power_w' => max(0, (int)$item['power_w']), 'voltage_v' => max(1, (int)$item['voltage_v']),
            'remarks' => (string)($item['remarks'] ?? ''),
        ];
        $key = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        if (!isset($groups[$key])) {
            $connector = trim($data['connector']);
            $groups[$key] = ['key' => $key, 'item' => $data, 'quantity' => 0, 'sources' => [],
                'amps' => $data['power_w'] / $data['voltage_v'],
                'connector' => function_exists('mb_strtolower') ? mb_strtolower($connector, 'UTF-8') : strtolower($connector)];
        }
        $groups[$key]['quantity'] += $quantity;
        $groups[$key]['sources'][] = $item;
    }
    ksort($groups);
    return array_values($groups);
}
function auto_plan_candidate(array $groups, array $order, float $limit, float $penalty, array $allowed = []): array {
    $loads = [0.0, 0.0, 0.0]; $connectors = [[], [], []]; $allocations = [];
    foreach ($order as $index) {
        $group = $groups[$index]; $key = $group['connector']; $allocations[$index] = [0, 0, 0];
        for ($unit = 0; $unit < $group['quantity']; $unit++) {
            $best = 0; $bestScore = null;
            for ($phase = 0; $phase < 3; $phase++) {
                if (isset($allowed[$key]) && !in_array($phase, $allowed[$key], true)) continue;
                $after = $loads[$phase] + $group['amps'];
                $newConnector = $key !== '' && !isset($connectors[$phase][$key]);
                $score = [max(0.0, $after - $limit), $after + ($newConnector ? $penalty : 0), $newConnector ? 1 : 0, $phase];
                if ($bestScore === null || $score < $bestScore) { $best = $phase; $bestScore = $score; }
            }
            $loads[$best] += $group['amps'];
            $allocations[$index][$best]++;
            if ($key !== '') $connectors[$best][$key] = true;
        }
    }
    $overload = array_sum(array_map(fn($a) => max(0.0, $a - $limit), $loads));
    return ['loads' => $loads, 'allocations' => $allocations, 'overload' => $overload,
        'peak' => max($loads), 'spread' => max($loads) - min($loads),
        'mix' => array_sum(array_map(fn($types) => max(0, count($types) - 1), $connectors)),
        'variance' => array_sum(array_map(fn($a) => $a * $a, $loads))];
}
function auto_plan(array $items, float $limit): array {
    if (!$items) throw new InvalidArgumentException('Der gewählte Stromkreis enthält keine Geräte.');
    if ($limit <= 0 || !is_finite($limit)) throw new InvalidArgumentException('Die Stromgrenze ist ungültig.');
    $groups = auto_plan_groups($items); $order = array_keys($groups); $connectorLoads = [];
    $largest = 0.0; $unknown = 0;
    foreach ($groups as $group) {
        $connectorLoads[$group['connector']] = ($connectorLoads[$group['connector']] ?? 0) + $group['amps'] * $group['quantity'];
        $largest = max($largest, $group['amps']);
        if ($group['connector'] === '') $unknown += $group['quantity'];
    }
    usort($order, fn($a, $b) => ($groups[$b]['amps'] <=> $groups[$a]['amps']) ?: strcmp($groups[$a]['key'], $groups[$b]['key']));
    $candidates = [auto_plan_candidate($groups, $order, $limit, 0)];
    foreach ([1, -1] as $direction) {
        $connectorOrder = $order;
        usort($connectorOrder, function ($a, $b) use ($groups, $connectorLoads, $direction) {
            $ca = $groups[$a]['connector']; $cb = $groups[$b]['connector'];
            if ($ca !== $cb) return ($direction * ($connectorLoads[$cb] <=> $connectorLoads[$ca])) ?: strcmp($ca, $cb);
            return ($groups[$b]['amps'] <=> $groups[$a]['amps']) ?: strcmp($groups[$a]['key'], $groups[$b]['key']);
        });
        foreach ([0, .25, .5, 1, 2, 4, 8] as $weight) $candidates[] = auto_plan_candidate($groups, $connectorOrder, $limit, $largest * $weight);
    }
    // Explicitly try separate phase sets for up to three known connector types.
    // This also permits one type to use two phases without counting that as mixing.
    $known = array_values(array_filter(array_keys($connectorLoads), fn($key) => $key !== ''));
    sort($known, SORT_STRING);
    $types = count($known);
    if ($types > 0 && $types <= 3) {
        for ($assignment = 0; $assignment < $types ** 3; $assignment++) {
            $allowed = []; $value = $assignment;
            for ($phase = 0; $phase < 3; $phase++) {
                $key = $known[$value % $types]; $value = intdiv($value, $types);
                $allowed[$key][] = $phase;
            }
            if (count($allowed) !== $types) continue;
            $candidates[] = auto_plan_candidate($groups, $order, $limit, 0, $allowed);
        }
    }
    // Capacity comes first. Among equally safe candidates, minimize mixed phase
    // types before balancing. Repeating one connector type on two phases is fine.
    $minimumOverload = min(array_column($candidates, 'overload'));
    $best = null;
    foreach ($candidates as $candidate) {
        if ($candidate['overload'] > $minimumOverload + 0.000001) continue;
        if ($best === null || [$candidate['mix'], $candidate['peak'], $candidate['variance']] < [$best['mix'], $best['peak'], $best['variance']]) $best = $candidate;
    }
    $rows = []; $summary = [];
    foreach (['L1', 'L2', 'L3'] as $phaseIndex => $phase) {
        $connectorCounts = []; $units = 0; $watts = 0;
        foreach ($groups as $index => $group) {
            $quantity = $best['allocations'][$index][$phaseIndex];
            if (!$quantity) continue;
            $rows[] = $group['item'] + ['group' => $index, 'phase' => $phase, 'quantity' => $quantity];
            $name = $group['item']['connector'] ?: 'Unbekannt';
            $connectorCounts[$name] = ($connectorCounts[$name] ?? 0) + $quantity;
            $units += $quantity; $watts += $quantity * $group['item']['power_w'];
        }
        $summary[] = ['phase' => $phase, 'amps' => $best['loads'][$phaseIndex], 'watts' => $watts, 'quantity' => $units, 'connectors' => $connectorCounts];
    }
    return ['groups' => $groups, 'rows' => $rows, 'summary' => $summary, 'unknown' => $unknown,
        'overloaded' => $best['peak'] > $limit + 0.000001];
}
function auto_plan_fingerprint(array $circuit, array $items): string {
    return hash('sha256', json_encode([$circuit, $items], JSON_THROW_ON_ERROR));
}
/** Caller holds the project lock. Keep matching rows where possible to avoid needless changes. */
function auto_plan_apply(PDO $pdo, int $projectId, int $circuitId, array $result): void {
    $available = array_map(fn($group) => $group['sources'], $result['groups']);
    $update = $pdo->prepare('UPDATE plan_items SET quantity = ?, phase = ? WHERE id = ? AND project_id = ? AND circuit_id = ?');
    $insert = $pdo->prepare('INSERT INTO plan_items (project_id, circuit_id, device_id, name, brand, category, connector, quantity, phase, power_w, voltage_v, remarks) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    foreach ($result['rows'] as $row) {
        $sources = &$available[$row['group']]; $chosen = null;
        foreach ($sources as $index => $source) if ($source['phase'] === $row['phase']) { $chosen = $index; break; }
        if ($chosen === null && $sources) $chosen = array_key_first($sources);
        if ($chosen !== null) {
            $source = $sources[$chosen]; unset($sources[$chosen]);
            $update->execute([$row['quantity'], $row['phase'], $source['id'], $projectId, $circuitId]);
        } else {
            $insert->execute([$projectId, $circuitId, $row['device_id'], $row['name'], $row['brand'], $row['category'], $row['connector'], $row['quantity'], $row['phase'], $row['power_w'], $row['voltage_v'], $row['remarks']]);
        }
        unset($sources);
    }
    $delete = $pdo->prepare('DELETE FROM plan_items WHERE id = ? AND project_id = ? AND circuit_id = ?');
    foreach ($available as $sources) foreach ($sources as $source) $delete->execute([$source['id'], $projectId, $circuitId]);
}
