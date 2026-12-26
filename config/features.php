<?php

use Illuminate\Support\Env;

return ['customer_tax' => filter_var(env('CUS_TAX', false), FILTER_VALIDATE_BOOLEAN), 'expiry' => (bool) env('EXPIRE', false), 'barcode' => (bool) env('BARCODE', false),
    'scale' => Env::getRepository()->get('SCALE') === 'true',
    'partners' => Env::getRepository()->get('PARTNER') === 'true',
    'agents' => Env::getRepository()->get('AGENT_MANAGEMENT_ENABLED') === 'true',
    'qr_billing' => Env::getRepository()->get('QR_BILLING') === 'true',
    'bill_languages' => Env::getRepository()->get('ARABIC_ENGLISH_BILLING_ENABLED') === 'true',
    'register_cashier' => filter_var(env('REGISTER_CASHIER', false), FILTER_VALIDATE_BOOLEAN),
    'bamini' => filter_var(env('BAMINI', false), FILTER_VALIDATE_BOOLEAN),
    'camera_barcode' => filter_var(env('CAM_BARCODE', false), FILTER_VALIDATE_BOOLEAN),
    'cheque' => (bool) env('CHEQUE', false), 'unit' => (bool) env('UNIT', false), 'scode' => (bool) env('SCODE', false), 'colors' => (bool) env('COLORS', false), 'super_admin' => filter_var(env('SUPER_ADMIN', false), FILTER_VALIDATE_BOOLEAN)];
