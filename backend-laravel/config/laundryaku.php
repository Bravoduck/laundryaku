<?php

return [
    'bridge_token' => env('LAUNDRYAKU_BRIDGE_TOKEN', ''),
    'fastapi_token' => env('LAUNDRYAKU_FASTAPI_TOKEN', ''),
    'fastapi_connect_timeout_seconds' => 1,
    'fastapi_url' => env('LAUNDRYAKU_FASTAPI_URL', 'http://127.0.0.1:8001/cosine-similarity'),
    'fastapi_timeout_seconds' => (float) env('LAUNDRYAKU_FASTAPI_TIMEOUT_SECONDS', 3),
    'fastapi_sync_url' => env('LAUNDRYAKU_FASTAPI_SYNC_URL', 'http://127.0.0.1:8001/knowledge-base/sync'),
    'fastapi_sync_timeout_seconds' => (float) env('LAUNDRYAKU_FASTAPI_SYNC_TIMEOUT_SECONDS', 15),
    'fastapi_status_url' => env('LAUNDRYAKU_FASTAPI_STATUS_URL', 'http://127.0.0.1:8001/knowledge-base/status'),
    'fastapi_stale_after_seconds' => (int) env('LAUNDRYAKU_FASTAPI_STALE_AFTER_SECONDS', 86400),
    'chatbot_threshold' => (float) env('LAUNDRYAKU_CHATBOT_THRESHOLD', 0.24),
    'chatbot_timing_log' => (bool) env('LAUNDRYAKU_CHATBOT_TIMING_LOG', false),
    'chat_context_ttl_minutes' => (int) env('LAUNDRYAKU_CHAT_CONTEXT_TTL_MINUTES', 15),
    'order_confirmation_ttl_minutes' => (int) env('LAUNDRYAKU_ORDER_CONFIRMATION_TTL_MINUTES', 30),
    'business_name' => env('LAUNDRYAKU_BUSINESS_NAME', 'Laundryaku'),
    'address' => env('LAUNDRYAKU_ADDRESS', 'Jl. Raya Bogor Km 12 No. 45, Cimanggis, Depok'),
    'pickup_radius_km' => (int) env('LAUNDRYAKU_PICKUP_RADIUS_KM', 5),
    'operating_hours' => [
        'weekday' => env('LAUNDRYAKU_OPERATING_HOURS_WEEKDAY', '08:00 - 20:00'),
        'weekend' => env('LAUNDRYAKU_OPERATING_HOURS_WEEKEND', '08:00 - 18:00'),
    ],
    'payment_methods' => array_values(array_filter(array_map(
        'trim',
        explode(',', env('LAUNDRYAKU_PAYMENT_METHODS', 'Cash,Transfer Bank,QRIS'))
    ))),
    'queue' => [
        'regular_estimated_hours' => (int) env('LAUNDRYAKU_REGULAR_ESTIMATED_HOURS', 24),
        'express_estimated_hours' => (int) env('LAUNDRYAKU_EXPRESS_ESTIMATED_HOURS', 6),
        'ironing_estimated_hours' => (int) env('LAUNDRYAKU_IRONING_ESTIMATED_HOURS', 8),
        'item_estimated_hours' => (int) env('LAUNDRYAKU_ITEM_ESTIMATED_HOURS', 12),
    ],
    'workflow' => [
        'default_washing_minutes' => (int) env('LAUNDRYAKU_DEFAULT_WASHING_MINUTES', 45),
        'default_drying_minutes' => (int) env('LAUNDRYAKU_DEFAULT_DRYING_MINUTES', 35),
    ],
    'whatsapp_outbound' => [
        'url' => env('LAUNDRYAKU_WHATSAPP_OUTBOUND_URL', 'http://127.0.0.1:3001/send-message'),
        'token' => env('LAUNDRYAKU_WHATSAPP_OUTBOUND_TOKEN', ''),
        'timeout_seconds' => (float) env('LAUNDRYAKU_WHATSAPP_OUTBOUND_TIMEOUT_SECONDS', 5),
    ],
    'whatsapp_inbox' => [
        'enabled' => (bool) env('LAUNDRYAKU_WHATSAPP_INBOX_ENABLED', true),
        'realtime_enabled' => (bool) env('LAUNDRYAKU_WHATSAPP_INBOX_REALTIME_ENABLED', true),
        'stream_url' => env('LAUNDRYAKU_WHATSAPP_INBOX_STREAM_URL'),
    ],
    'whatsapp_device' => [
        'autostart' => (bool) env('LAUNDRYAKU_WHATSAPP_AUTOSTART', true),
        'node_binary' => env('LAUNDRYAKU_WHATSAPP_NODE_BINARY', 'node'),
    ],
    'vulgar_keywords' => [
        'anjing',
        'bangsat',
        'bajingan',
        'goblok',
        'tolol',
        'bego',
        'idiot',
        'kampret',
        'kontol',
        'memek',
        'ngentot',
        'fuck',
        'shit',
        'tai',
        'asu',
    ],
    'evolution' => [
        'url' => env('EVOLUTION_API_URL', 'http://127.0.0.1:8080'),
        'instance_name' => env('EVOLUTION_INSTANCE_NAME', 'laundryaku-bot'),
        'api_key' => env('EVOLUTION_API_KEY'),
    ],
];
