<?php

return ['customer_tax' => filter_var(env('CUS_TAX', false), FILTER_VALIDATE_BOOLEAN), 'expiry' => (bool) env('EXPIRE', false), 'barcode' => (bool) env('BARCODE', false),
    'partners' => \Illuminate\Support\Env::getRepository()->get('PARTNER') === 'true',
    'register_cashier' => filter_var(env('REGISTER_CASHIER', false), FILTER_VALIDATE_BOOLEAN),
    'bamini' => filter_var(env('BAMINI', false), FILTER_VALIDATE_BOOLEAN),
    'camera_barcode' => filter_var(env('CAM_BARCODE', false), FILTER_VALIDATE_BOOLEAN),
    'cheque' => (bool) env('CHEQUE', false), 'unit' => (bool) env('UNIT', false), 'scode' => (bool) env('SCODE', false), 'colors' => (bool) env('COLORS', false), 'super_admin' => filter_var(env('SUPER_ADMIN', false), FILTER_VALIDATE_BOOLEAN)];
