<?php

/**
 * Catch Fatal Error
 */

/**
 * @return void
 */
function shutdownHandler() : void
{
    $error = error_get_last();
    if ($error) {
        $error['file'] = str_replace(DIRECTORY_SEPARATOR, '/', $error['file']);

        $error_type = getErrorName($error['type']);
        $error_message = $error['message'];

        $error = [
            'status' => 'error',
            'message' => $error_message,
            'detail' => [
                'exception' => $error_type,
                'trace' => [
                    ['line' => $error['line'], 'file' => $error['file']]
                ]
            ]
        ];

        header('Content-type: application/json');
        exit(json_encode($error, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }
}

/**
 * @param $code
 * @return string
 */
function getErrorName($code) : string
{
    static $error_names = [
        E_ERROR => 'E_ERROR',
        E_WARNING => 'E_WARNING',
        E_PARSE => 'E_PARSE',
        E_NOTICE => 'E_NOTICE',
        E_CORE_ERROR => 'E_CORE_ERROR',
        E_CORE_WARNING => 'E_CORE_WARNING',
        E_COMPILE_ERROR => 'E_COMPILE_ERROR',
        E_COMPILE_WARNING => 'E_COMPILE_WARNING',
        E_USER_ERROR => 'E_USER_ERROR',
        E_USER_WARNING => 'E_USER_WARNING',
        E_USER_NOTICE => 'E_USER_NOTICE',
        E_RECOVERABLE_ERROR => 'E_RECOVERABLE_ERROR',
        E_DEPRECATED => 'E_DEPRECATED',
        E_USER_DEPRECATED => 'E_USER_DEPRECATED',
    ];
    return $error_names[$code] ?? '';
}

error_reporting(0);
register_shutdown_function('shutdownHandler');