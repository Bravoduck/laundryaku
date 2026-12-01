<?php

return [
    'temporary_file_upload' => [
        'rules' => ['required', 'file', 'max:65536'],
        'max_upload_time' => 10,
    ],
    'navigate' => [
        'show_progress_bar' => true,
        // Use the panel palette for the bar, spinner, and glow in both themes.
        'progress_bar_color' => 'rgb(var(--primary-500, 245 158 11))',
    ],
];
