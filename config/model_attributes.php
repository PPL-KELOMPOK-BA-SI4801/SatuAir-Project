<?php

return [
    'payment' => [
        'fillable' => [
            'water_bill_id',
            'user_id',
            'amount',
            'payment_method',
            'payment_proof',
            'transaction_id',
            'reference_number',
            'status',
            'verified_by',
            'verified_at',
            'notes',
            'paid_at',
        ],
        'casts' => [
            'amount' => 'decimal:2',
            'verified_at' => 'datetime',
            'paid_at' => 'datetime',
        ],
    ],
    'water_bill' => [
        'fillable' => [
            'user_id',
            'water_meter_id',
            'billing_period',
            'previous_reading',
            'current_reading',
            'usage_m3',
            'rate_per_m3',
            'admin_fee',
            'total_amount',
            'due_date',
            'status',
            'year',
            'created_by',
        ],
        'casts' => [
            'due_date' => 'date',
            'previous_reading' => 'decimal:2',
            'current_reading' => 'decimal:2',
            'usage_m3' => 'decimal:2',
            'rate_per_m3' => 'decimal:2',
            'admin_fee' => 'decimal:2',
            'total_amount' => 'decimal:2',
        ],
    ],
];
