<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Human acceptance timeout
    |--------------------------------------------------------------------------
    |
    | When an administrator is marked Available, new patient concerns wait this
    | many seconds for an admin to accept before Claude AI may respond.
    |
    */
    'acceptance_timeout_seconds' => (int) env('SUPPORT_CHAT_ACCEPTANCE_TIMEOUT', 60),

    /*
    |--------------------------------------------------------------------------
    | Availability heartbeat
    |--------------------------------------------------------------------------
    |
    | An administrator remains "available" only while their heartbeat is newer
    | than this TTL. Login alone never implies chat availability.
    |
    */
    'heartbeat_ttl_seconds' => (int) env('SUPPORT_CHAT_HEARTBEAT_TTL', 120),

    'max_message_length' => (int) env('SUPPORT_CHAT_MAX_MESSAGE_LENGTH', 2000),

    'max_subject_length' => 120,

    'history_message_limit' => 40,

    /*
    | Patient chat polls this often. Keep it at or above 5 seconds so one
    | open tab stays under the support-poll rate limit.
    */
    'poll_interval_ms' => (int) env('SUPPORT_CHAT_POLL_INTERVAL_MS', 5000),

    /*
    | Closed and resolved conversations older than this may be purged only
    | when SUPPORT_CHAT_RETENTION_ENABLED is true and an operator passes
    | --execute. Open conversations are never eligible.
    */
    'retention_days' => (int) env('SUPPORT_CHAT_RETENTION_DAYS', 365),

    'retention_enabled' => filter_var(env('SUPPORT_CHAT_RETENTION_ENABLED', false), FILTER_VALIDATE_BOOL),

];
