<?php

/**
 * Sequence 루트 에이전트
 * 사용법: php agent.php [설정파일 경로]
 */

use app\Agent\Server;

// CLI 전용
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require __DIR__ . '/vendor/autoload.php';

try {
    new Server($argv[1] ?? __DIR__ . '/init/config.json')->run();
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}