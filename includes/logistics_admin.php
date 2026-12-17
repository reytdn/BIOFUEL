<?php
declare(strict_types=1);

/**
 * Admin > Logistics Operations. It reads and writes the same delivery_order and batch rows as the operator's
 * Logistics page, so an order made by either role shows up for both. The admin also gives the final batch release.
 */
require_once __DIR__ . '/operator.php';

function admin_logistics_state(): array
{
    $orders = array_map(fn ($d) => [
        'id'      => (int) $d['delivery_id'],
        'code'    => $d['delivery_code'],
        'type'    => $d['order_type'],
        'route'   => $d['route'],
        'ref'     => $d['ref'],
        'liters'  => (float) $d['liters'],
        'date'    => $d['scheduled_date'],
        'status'  => $d['status'],
        'in_transit_at' => $d['in_transit_at'],
        'delivered_at'  => $d['delivered_at'],
        'created_at'    => $d['created_at'],
        'created_by'    => trim((string) $d['creator_name']) . ($d['creator_role'] ? ' (' . ucfirst($d['creator_role']) . ')' : ''),
    ], orders_list());

    $month = date('Y-m-01 00:00:00');
    $count = fn (string $st) => count(array_filter($orders, fn ($o) => $o['status'] === $st));
    $sched = array_values(array_filter($orders, fn ($o) => $o['status'] === 'scheduled'));
    usort($sched, fn ($a, $b) => strcmp($a['date'], $b['date']));

    $qc = count(batch_stages()) - 2;
    $awaiting = array_values(array_filter(batches_list('active'), fn ($b) => $b['stage'] === $qc));

    return [
        'stats' => [
            'scheduled'  => $count('scheduled'),
            'next'       => $sched[0]['code'] ?? null,
            'next_date'  => $sched[0]['date'] ?? null,
            'in_transit' => $count('in_transit'),
            'delivered_month' => count(array_filter($orders, fn ($o) => $o['status'] === 'delivered' && $o['delivered_at'] >= $month)),
            'awaiting_release' => count($awaiting),
        ],
        'orders'    => $orders,
        'awaiting'  => array_map(fn ($b) => ['id' => $b['id'], 'code' => $b['code'], 'liters' => $b['liters'], 'bins' => $b['bins'], 'test' => $b['test_label']], $awaiting),
        'released'  => array_map(fn ($b) => ['code' => $b['code'], 'liters' => $b['liters']], batches_list('released')),
        'bins'      => array_map(fn ($b) => ['code' => $b['code'], 'location' => $b['location']], bins_overview()),
        'recipients' => recipients_list()['pilot'],
        'hub'       => recipients_list()['hub'],
        'today'     => date('Y-m-d'),
        'server_time' => now_sql(),
    ];
}
