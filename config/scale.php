<?php

return [
    'scale_shortcut' => ['Open scale shortcut', 'select', 'F8', 'required|in:F6,F7,F8,F9'],
    'scale_discounts' => ['Allow manual discounts in scale popup (also requires POS discount permission)', 'checkbox', true, 'required|boolean'],
    'scale_max_kg' => ['Maximum weight in kg (match the scale capacity)', 'number', 30, 'required|numeric|min:0.001|max:30'],
    'scale_baud' => ['Serial baud rate - obtain from supplier', 'select', '9600', 'required|in:1200,2400,4800,9600,19200,38400,57600,115200'],
    'scale_data_bits' => ['Serial data bits', 'select', '8', 'required|in:7,8'],
    'scale_parity' => ['Serial parity', 'select', 'none', 'required|in:none,even,odd'],
    'scale_stop_bits' => ['Serial stop bits', 'select', '1', 'required|in:1,2'],
    'scale_serial_format' => ['Serial line format', 'select', 'STATUS', 'required|in:STATUS,PLAIN'],
    'scale_setup_notes' => ['Connection details / supplier notes (no passwords)', 'textarea', '', 'nullable|string|max:2000'],
];
