<?php
declare(strict_types=1);

/**
 * Predicted parameters for the Feedstock Assessment card.
 *
 * Right now every value is hard-coded. The point of this file is the SEAM:
 * the rest of the app (bin.php -> JSON -> the page) only depends on the array
 * shape returned below, never on where the numbers come from.
 *
 * To connect it to something real later, replace the body of this one function
 * and keep the same keys. For example:
 *   - read the latest lab result for the bin from a table,
 *   - compute yield from a formula using $bin['weight_kg'] and $bin['water_content_kg'],
 *   - or call a Python/ML script.
 * The page needs no changes as long as the keys stay the same.
 *
 * $bin gives you what is known about the bin right now:
 *   id, volume_l, weight_kg, fill_pct, moisture_pct, water_content_kg, temperature_c
 */
function get_predicted_parameters(array $bin): array
{
    $basisWeightKg = 20.0; // yields are quoted "per 20.0 kg of raw UCO"

    $placeholders = [
        'BIN-001' => ['initial_ffa_pct' => 2.1, 'post_ffa_pct' => 0.0251, 'fame_weight_kg' => 19.21, 'fame_volume_l' => 21.83],
        'BIN-002' => ['initial_ffa_pct' => 2.1, 'post_ffa_pct' => 0.0251, 'fame_weight_kg' => 18.82, 'fame_volume_l' => 21.39],
        'BIN-003' => ['initial_ffa_pct' => 1.9, 'post_ffa_pct' => 0.0228, 'fame_weight_kg' => 19.35, 'fame_volume_l' => 21.99],
    ];

    $values = $placeholders[$bin['id']] ?? $placeholders['BIN-001'];

    return [
        'basis_weight_kg' => $basisWeightKg,
        'initial_ffa_pct' => $values['initial_ffa_pct'],
        'post_ffa_pct'    => $values['post_ffa_pct'],
        'fame_weight_kg'  => $values['fame_weight_kg'],
        'fame_volume_l'   => $values['fame_volume_l'],
        'source'          => 'static', // later: 'lab' | 'model'
    ];
}
