<?php
return [
    // Days earnings stay pending before becoming available (refund window).
    'refund_window_days' => (int) env('MARKETPLACE_REFUND_WINDOW_DAYS', 7),
    // Minimum teacher payout request (NPR).
    'payout_minimum' => (float) env('MARKETPLACE_PAYOUT_MINIMUM', 500),
];
