<?php

/**
 * Max upload size for validation (Laravel "max" on files = kilobytes).
 * Keep aligned with Nginx client_max_body_size and PHP upload_max_filesize / post_max_size.
 */
return [
    'max_file_kb' => (int) env('MAX_UPLOAD_FILE_KB', 61440), // 60 MB — under typical 64M stack limits
];
