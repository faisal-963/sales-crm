<?php

// Everything the API itself says, apart from validation rules (validation.php).
// lang/ar/messages.php has exactly the same keys; tests/Feature/LocalizationTest.php checks that.

return [
    'auth' => [
        'failed' => 'The provided credentials are incorrect.',
        'deactivated' => 'This account has been deactivated.',
        'logged_out' => 'Logged out.',
    ],

    'companies' => [
        'import_no_name' => 'The file needs a column called “Name” in its first line.',
        'import_too_long' => 'The file has more than :max clients. Split it into smaller files.',
        'import_duplicate' => 'Already in your clients, or twice in the file.',
        'has_deals' => ':name has deals and cannot be deleted.',
        'owner' => 'You cannot assign this owner.',
    ],

    'deals' => [
        'lost_reason' => 'Please give the reason the deal was lost.',
        'closed_edit' => 'A closed deal cannot be edited. Reopen it first.',
        'closed_delete' => 'A closed deal cannot be deleted: it is part of the sales history.',
        'closed_reopen' => 'A closed deal can only be reopened to the stage “:stage”.',
        'has_quotes' => 'This deal has quotes and cannot be deleted. Mark it as lost instead.',
    ],

    'activities' => [
        'done' => 'This activity is already done. Reopen it to change it.',
    ],

    'quotes' => [
        'deal_closed_create' => 'Quotes can only be added to an open deal.',
        'deal_closed' => 'The deal is closed. Reopen it to work on its quotes.',
        'wrong_status' => 'This is not possible while the quote is :status.',
        // How the status reads inside "wrong_status".
        'status' => [
            'draft' => 'draft',
            'pending_approval' => 'pending approval',
            'approved' => 'approved',
            'sent' => 'sent',
            'accepted' => 'accepted',
            'declined' => 'declined',
        ],
    ],

    'users' => [
        'own_role' => 'You cannot change your own admin role.',
        'own_account' => 'You cannot deactivate your own account.',
        'owns_companies' => ':name still has clients. Assign them to someone else first.',
        'delete_self' => 'You cannot delete your own account.',
        'has_records' => ':name has clients or past work in the system. Deactivate the account instead, so that work keeps its name.',
        'has_team' => ':name still has a team. Give its members another manager first.',
    ],

    'setup' => [
        'fixed' => '“:name” is needed by the app. You can rename it, but not delete it.',
        'last_stage' => 'The pipeline needs at least one open stage.',
        'in_use' => '“:name” is in use. Choose what its records should get instead.',
    ],

    // The quote as a PDF: resources/views/pdf/quote.blade.php
    'pdf' => [
        'quote' => 'Quote',
        'draft' => 'DRAFT',
        'prepared_for' => 'Prepared for',
        'date' => 'Date',
        'valid_until' => 'Valid until',
        'contact' => 'Your contact',
        'description' => 'Description',
        'quantity' => 'Quantity',
        'unit_price' => 'Unit price',
        'amount' => 'Amount',
        'subtotal' => 'Subtotal',
        'discount' => 'Discount',
        'tax' => 'Tax',
        'total' => 'Total',
        'notes' => 'Notes',
        'page' => 'Page',
    ],
];
