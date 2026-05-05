<?php

return [
    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'modelo' => env('GEMINI_MODELO', 'gemini-3.1-flash-lite-preview'),
        'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
        'tts' => [
            'modelo' => env('GEMINI_TTS_MODELO', 'gemini-3.1-flash-tts-preview'),
            'voice' => env('GEMINI_TTS_VOICE', 'Kore'),
            'timeout' => (int) env('GEMINI_TTS_TIMEOUT', 20),
            'retries' => (int) env('GEMINI_TTS_RETRIES', 1),
        ],
    ],
];
