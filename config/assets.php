<?php

/*
 * Asset categories and written-down-value depreciation rates (% a year), as per the Income-tax Act blocks.
 * Change here; each depreciation run records the rate it used.
 */
return [
    'categories' => [
        'machinery' => ['label' => 'Machinery', 'rate' => 15, 'maintenance_days' => 90],
        'factory_equipment' => ['label' => 'Factory equipment', 'rate' => 15, 'maintenance_days' => 60],
        'tools' => ['label' => 'Tools', 'rate' => 15, 'maintenance_days' => 180],
        'site_equipment' => ['label' => 'Site equipment', 'rate' => 15, 'maintenance_days' => 90],
        'vehicles' => ['label' => 'Vehicles', 'rate' => 15, 'maintenance_days' => 120],
        'computers' => ['label' => 'Computers & software', 'rate' => 40, 'maintenance_days' => 365],
        'furniture' => ['label' => 'Furniture & fittings', 'rate' => 10, 'maintenance_days' => null],
    ],
];
