<?php

return [

    // Largest discount (in percent) each role may give on a quote without approval.
    'discount_limits' => [
        'rep' => (float) env('CRM_DISCOUNT_LIMIT_REP', 10),
        'manager' => (float) env('CRM_DISCOUNT_LIMIT_MANAGER', 25),
        'admin' => 100,
    ],

    // Win rate and team results look back this many days.
    'report_days' => 90,

    // Won and lost deals stay on the board for this many days.
    'board_closed_days' => 30,

    // An admin can replace the discount limits, the currency and the seller on the Customize page (table "settings").
    'currency' => env('CRM_CURRENCY', 'USD'),

    // Printed at the top of quote PDFs.
    'seller' => [
        'name' => env('CRM_SELLER_NAME', 'Demo Trading Co.'),
        'details' => env('CRM_SELLER_DETAILS', '1 Example Street · sales@example.com'),
    ],

];
