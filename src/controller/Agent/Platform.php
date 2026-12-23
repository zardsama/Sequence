<?php

/**
 * 에이전트 OS별 처리 공통
 */

namespace app\Agent;

use InvalidArgumentException;

abstract class Platform {

    // FPM 기본값 (윈도우는 mod_fcgid 설정으로 변환)
    public const array FPM = [
        'pm' => 'dynamic',
        'pm.max_children' => 5,
        'pm.start_servers' => 2,
        'pm.min_spare_servers' => 1,
        'pm.max_spare_servers' => 3,
        'pm.max_requests' => 500
    ];

    public function __construct(protected object $server)
    {
    }

    /**
     * 시스템 계정 목록
     * @return array
     */
    abstract public function users() : array;

    /**
     * 문서 루트 절대 경로
     * @param object $vhost
     * @return string
     */
    abstract public function docroot(object $vhost) : string;

    /**
     * vhost 내 PHP 연결 구문
     * @param object $vhost
     * @param object $profile
     * @param array $php
     * @return string
     */
    abstract public function handler(object $vhost, object $profile, array $php) : string;

    /**
     * 프로필 설정 파일 (경로 => 내용)
     * @param object $vhost
     * @param object $profile
     * @param array $php
     * @return array
     */
    abstract public function profileFiles(object $vhost, object $profile, array $php) : array;

    /**
     * 현재 존재하는 관리 대상 프로필 파일
     * @param array $phps
     * @return array
     */
    abstract public function managed(array $phps) : array;

    /**
     * 가동 시간(초)과 메모리(바이트)
     * @return array
     */
    abstract public function system() : array;

    /**
     * FPM 설정 검사 또는 재시작, 실패 시 출력 반환
     * @param array $phps
     * @param array $paths 변경된 파일
     * @param bool $reload
     * @return string
     */
    public function fpm(array $phps, array $paths, bool $reload) : string
    {
        return '';
    }

    /**
     * 설치된 PHP 검색 (경로 => 정보)
     * @return array
     */
    public function scan() : array
    {
        $phps = [];
        // 구버전 호환 (5.3 짧은 배열 미지원, 시작 경고와 구분되도록 별도 줄 출력)
        $code = 'echo PHP_EOL, json_encode(array(PHP_VERSION, get_loaded_extensions(), ini_get(\'extension_dir\'))), PHP_EOL;';
        foreach ((array) $this->server->php_scan as $pattern) {
            foreach (glob($pattern, GLOB_ONLYDIR) ?: [] as $path) {
                $path = str_replace('\\', '/', $path);
                $bin = $this->fill($this->server->php_bin, $path);
                if (!is_file($bin)) {
                    continue;
                }

                $result = $this->exec(escapeshellarg($bin) . ' -r ' . escapeshellarg($code), $path);
                preg_match('/^\[".*]\r?$/m', $result['output'], $match);
                [$version, $loaded, $ext_dir] = json_decode($match[0] ?? '', true) ?: [null, [], ''];
                if (!$version) {
                    continue;
                }

                // 상대 경로 extension_dir 은 PHP 경로 기준
                if (!preg_match('#^([a-z]:)?[/\\\\]#i', $ext_dir)) {
                    $ext_dir = $path . '/' . $ext_dir;
                }
                $extensions = [];
                foreach (glob($ext_dir . '/*.{dll,so}', GLOB_BRACE) ?: [] as $file) {
                    $extensions[] = preg_replace('/^php_/', '', pathinfo($file, PATHINFO_FILENAME));
                }
                sort($extensions);

                $phps[$path] = [
                    'name' => 'PHP ' . implode('.', array_slice(explode('.', $version), 0, 2)),
                    'version' => $version,
                    'path' => $path,
                    'extensions' => $extensions,
                    'loaded' => array_values(array_intersect(
                        str_replace('zend ', '', array_map('strtolower', $loaded)),
                        $extensions
                    ))
                ];
            }
        }
        return $phps;
    }

    /**
     * 명령 실행
     * @param string $command
     * @param string|null $cwd
     * @return array
     */
    public function exec(string $command, ?string $cwd = null) : array
    {
        $process = proc_open($command . ' 2>&1', [1 => ['pipe', 'w']], $pipes, $cwd);
        if (!$process) {
            return ['code' => -1, 'output' => '명령을 실행할 수 없습니다. ' . $command];
        }
        $output = stream_get_contents($pipes[1]);
        fclose($pipes[1]);

        return ['code' => proc_close($process), 'output' => trim($output)];
    }

    /**
     * 설정 템플릿 치환
     * @param string $template
     * @param string $path PHP 경로
     * @param array $vars
     * @return string
     */
    protected function fill(string $template, string $path, array $vars = []) : string
    {
        return strtr($template, $vars + ['{path}' => $path, '{name}' => basename($path)]);
    }

    /**
     * 프로필의 php.ini 설정 목록
     * @param object $profile
     * @return array
     */
    protected function ini(object $profile) : array
    {
        $ini = [
            'display_errors' => $profile->display_errors ? 'On' : 'Off',
            'opcache.enable' => $profile->opcache ? '1' : '0'
        ];
        if ($profile->open_basedir !== '') {
            $ini['open_basedir'] = $profile->open_basedir;
        }
        $ini += json_decode($profile->ini, true) ?: [];

        foreach ($ini as $key => $value) {
            if (!preg_match('/^[a-z0-9_.]+$/i', $key) || preg_match('/["\r\n]/', (string) $value)) {
                throw new InvalidArgumentException('허용되지 않는 php.ini 설정입니다. ' . $key);
            }
        }
        return $ini;
    }

    /**
     * 프로필의 FPM 설정
     * @param object $profile
     * @return array
     */
    protected function fpmConfig(object $profile) : array
    {
        $fpm = array_intersect_key((json_decode($profile->fpm, true) ?: []) + self::FPM, self::FPM);
        if (!in_array($fpm['pm'], ['static', 'dynamic', 'ondemand'], true)) {
            throw new InvalidArgumentException('pm 값이 올바르지 않습니다.');
        }
        foreach ($fpm as $key => $value) {
            if ($key !== 'pm') {
                $fpm[$key] = max(0, (int) $value);
            }
        }
        return $fpm;
    }

    /**
     * 선택된 확장 중 설치된 확장
     * @param object $profile
     * @param array $php
     * @return array
     */
    protected function extensions(object $profile, array $php) : array
    {
        return array_intersect(json_decode($profile->extensions, true) ?: [], $php['extensions']);
    }

}