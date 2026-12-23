<?php

/**
 * router init
 */

use app\Router;

// 경로
const __ROOT_DIR__ = __DIR__ . '/..';

require __ROOT_DIR__ . '/vendor/autoload.php';
require __ROOT_DIR__ . '/init/errorHandler.php';

// 에러 응답 trace 에 함수 인자 제외
ini_set('zend.exception_ignore_args', '1');

// 라우터 실행
$router = new Router();
try {
    $router->route();
} catch (Throwable $e) {
    header('Content-type: application/json');
    exit(json_encode([
        'status' => 'error',
        'message' => $e->getMessage(),
        'code' => $e->getCode(),
        'trace' => $e->getTrace()
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}