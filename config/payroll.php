<?php

/*
 * Payroll rules (blueprint: "do not hard-code tax rules"). Change rates and slabs here when the law changes;
 * payslips store the workings so past months keep the rules they were run with.
 */
return [
    // Provident fund: 12% of basic, on basic up to the wage ceiling (when capped)
    'pf' => ['employee_rate' => 12, 'employer_rate' => 12, 'wage_ceiling' => 15000, 'cap_at_ceiling' => true],

    // ESI: applies when monthly gross is at or below the threshold
    'esi' => ['threshold' => 21000, 'employee_rate' => 0.75, 'employer_rate' => 3.25],

    // Professional tax - West Bengal monthly slabs on gross salary [up to, tax]
    'professional_tax' => ['state' => 'WB', 'slabs' => [[10000, 0], [15000, 110], [25000, 130], [40000, 150], [PHP_INT_MAX, 200]]],

    // Income tax on salary (section 192), new regime, FY 2026-27
    'income_tax' => [
        'standard_deduction' => 75000,
        'slabs' => [[400000, 0], [800000, 5], [1200000, 10], [1600000, 15], [2000000, 20], [2400000, 25], [PHP_INT_MAX, 30]],
        'rebate_limit' => 1200000,        // section 87A: no tax up to this taxable income (with marginal relief above it)
        'cess' => 4,
    ],

    // Days counted as weekly off
    'weekly_off' => ['Sunday'],

    // Salary is paid by this day of the next month; statutory due dates
    'due' => ['salary' => 7, 'pf' => 15, 'esi' => 15, 'pt' => 21, 'tds' => 7],
];
