<?php

/**
 * Router
 * @noinspection PhpUnusedPrivateMethodInspection
 * @noinspection PhpUnused
 */

namespace app;

use Exception;
use InvalidArgumentException;
use JsonException;
use ReflectionClass;
use ReflectionException;

Class Router extends Common {

    private string $path;
    private string $route;
    private string $controller;
    private string $method;
    private array  $params;
    private array  $query;
    protected object $config;
    protected string $project_name;

    /**
     * @throws Exception
     */
    public function __construct()
    {
        $url = parse_url($_SERVER['REQUEST_URI']);
        $script_name = $_SERVER['SCRIPT_NAME']; // /router.php 또는 /sub/router.php
        $base_path = dirname($script_name);
        if ($base_path === DIRECTORY_SEPARATOR || $base_path === '.') {
            $base_path = '';
        }
        $base_path = str_replace('\\', '/', $base_path);

        $path = $url['path'];
        if ($base_path && str_starts_with($path, $base_path)) {
            $path = substr($path, strlen($base_path));
        }

        $params = explode('/', trim($path, '/'));
        parse_str($url['query'] ?? '', $query);

        $this->path = $path;
        $this->route = $params[0] ?? '';
        $this->controller = $params[1] ??'';
        $this->method = $params[2] ?? '';
        $this->params = array_slice($params, 3);
        $this->query = $query;

        if (!file_exists(__ROOT_DIR__ . '/init/config.json')) {
            throw new Exception('config.json not found');
        }
        $this->config = json_decode(file_get_contents(__ROOT_DIR__ . '/init/config.json'));
        $this->project_name = preg_replace('/.*\//', '', $this->config->{'project-name'});
    }

    /**
     * @return void
     */
    public function route(): void
    {
        if (empty($this->route) || !method_exists($this, $this->route)) {
            http_response_code(404);
            throw new InvalidArgumentException('Invalid route parameters.', -1);
        }
        $this->{$this->route}();
    }

    /**
     * @return void
     * @throws JsonException
     * @throws ReflectionException
     */
    public function api(): void
    {
        if (empty($this->controller) || empty($this->method)) {
            http_response_code(404);
            throw new InvalidArgumentException('Invalid api parameters.');
        }

        $controller_name = 'app\\' . ucfirst($this->controller);
        if (!ctype_alpha($this->controller) || !class_exists($controller_name)) {
            http_response_code(404);
            throw new InvalidArgumentException('Controller class "' . $controller_name . '" does not exist.');
        }

        // 로그인 체크 (같은 도메인 하위 사이트의 PHPSESSID와 겹치지 않도록 세션명 분리)
        session_start(['name' => 'SEQUENCESID', 'cookie_httponly' => true, 'cookie_samesite' => 'Strict']);
        // 삭제된 관리자 세션 해제
        if (
            !empty($_SESSION['admin']) &&
            !$this->dbCon()->table('admins')->where('username', $_SESSION['admin'])->exists()
        ) {
            unset($_SESSION['admin']);
        }
        if ($controller_name !== Auth::class && empty($_SESSION['admin'])) {
            throw new InvalidArgumentException('로그인이 필요합니다.', 9999);
        }

        $controller = new $controller_name($this->params, $this->query);
        if (!method_exists($controller, $this->method)) {
            http_response_code(404);
            throw new InvalidArgumentException('API ' . $this->method . ' does not exist.');
        }

        // 권한 체크
        $reflection = new ReflectionClass($controller_name);
        $method = $reflection->getMethod($this->method);
        if (!$method->isPublic()) {
            throw new InvalidArgumentException('접근 불가능한 API입니다.');
        }

        $controller->{$this->method}();
    }

    /**
     * js 로드
     * @return void
     */
    private function js() : void
    {
        $ext = pathinfo($this->path, PATHINFO_EXTENSION);

        if ($ext != 'js' && $ext != 'map') {
            throw new InvalidArgumentException('허용되지 않은 형식입니다.' . PHP_EOL . $this->path);
        }

        header('Content-type: text/javascript;');
        $this->include();
    }

    /**
     * json 로드
     * @return void
     */
    private function json() : void
    {
        $ext = pathinfo($this->path, PATHINFO_EXTENSION);

        if ($ext != 'json') {
            throw new InvalidArgumentException('허용되지 않은 형식입니다.' . PHP_EOL . $this->path);
        }

        header('Content-type: application/json;');
        $this->include();
    }

    /**
     * stylesheet 로드
     * @return void
     */
    private function styles() : void
    {
        $ext = pathinfo($this->path, PATHINFO_EXTENSION);

        if ($ext != 'css') {
            http_response_code(415);
            throw new InvalidArgumentException('허용되지 않은 형식입니다.' . PHP_EOL . $this->path);
        }

        header('Content-type: text/css;');
        $this->include();
    }

    /**
     * 이미지 로드
     * @return void
     */
    private function images() : void
    {
        $ext = pathinfo($this->path, PATHINFO_EXTENSION);
        switch ($ext) {
            case 'png' :
                header('Content-type: image/png;');
                break;
            case 'webp' :
                header('Content-type: image/webp;');
                break;
            case 'svg' :
                header('Content-type: image/svg+xml;');
                break;
            default :
                http_response_code(415);
                throw new InvalidArgumentException('허용되지 않은 형식입니다.' . PHP_EOL . $this->path);
        }
        $this->include();
    }

    /**
     * 폰트 로드
     * @return void
     */
    private function fonts() : void
    {
        $ext = pathinfo($this->path, PATHINFO_EXTENSION);
        switch ($ext) {
            case 'woff' :
                header('Content-type: application/font-woff');
                break;
            case 'woff2' :
                header('Content-type: font/woff2');
                break;
            default :
                http_response_code(403);
                throw new InvalidArgumentException('허용되지 않는 포맷입니다.');
        }
        $this->include();
    }

    /**
     * vue component 로드
     * @return void
     */
    private function components() : void
    {
        $ext = pathinfo($this->path, PATHINFO_EXTENSION);
        if ($ext != 'vue') {
            throw new InvalidArgumentException('허용되지 않은 형식입니다.');
        }

        header('Content-type: text/html;');
        $this->include();
    }

    /**
     * @return void
     */
    private function include(): void
    {
        $path = __ROOT_DIR__ . '/src' . $this->path;
        if (file_exists($path)) {
            // 파일 수정 시각 기준 캐시 검증
            $etag = '"' . md5($path . filemtime($path)) . '"';
            header('Cache-Control: no-cache');
            header('ETag: ' . $etag);
            if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
                http_response_code(304);
                exit;
            }
            exit(file_get_contents($path));
        } else {
            http_response_code(404);
            $this->out([
                'status' => 'error',
                'message' => '파일이 존재하지 않습니다.'
            ]);
        }
    }

}