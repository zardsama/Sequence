<?php

/**
 * 리눅스 처리 (버전별 php-fpm + 계정별 pool)
 */

namespace app\Agent;

use InvalidArgumentException;

class Linux extends Platform {

    /**
     * min_uid 이상 일반 계정
     * @return array
     */
    public function users() : array
    {
        $users = [];
        foreach (file('/etc/passwd', FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            [$name, , $uid, , , $home] = array_pad(explode(':', $line), 7, '');
            if ((int) $uid >= $this->server->min_uid && (int) $uid < 65534) {
                $users[] = ['name' => $name, 'home' => $home];
            }
        }
        return $users;
    }

    /**
     * 계정 홈 기준 문서 루트
     * @param object $vhost
     * @return string
     */
    public function docroot(object $vhost) : string
    {
        $home = array_column($this->users(), 'home', 'name')[$vhost->account] ?? null;
        if (!$home) {
            throw new InvalidArgumentException('사용할 수 없는 계정입니다. ' . $vhost->account);
        }
        return rtrim($home, '/') . '/' . $vhost->docroot;
    }

    /**
     * @param object $vhost
     * @param object $profile
     * @param array $php
     * @return string
     */
    public function handler(object $vhost, object $profile, array $php) : string
    {
        $proxy = 'unix:' . $this->socket($vhost, $profile, $php) . '|fcgi://' . $vhost->name;

        return implode("\n", [
            '    <FilesMatch "\.php$">',
            '        SetHandler "proxy:' . $proxy . '"',
            '    </FilesMatch>',
            '    <Proxy "' . $proxy . '">',
            '        ProxySet connectiontimeout=' . $vhost->connect_timeout .
                ' timeout=' . max($vhost->send_timeout, $vhost->read_timeout),
            '    </Proxy>'
        ]);
    }

    /**
     * 계정 + 프로필 단위 FPM pool
     * @param object $vhost
     * @param object $profile
     * @param array $php
     * @return array
     */
    public function profileFiles(object $vhost, object $profile, array $php) : array
    {
        $lines = [
            '[' . $this->pool($vhost, $profile) . ']',
            'user = ' . $vhost->account,
            'listen = ' . $this->socket($vhost, $profile, $php),
            'listen.owner = ' . $this->server->apache_user,
            'listen.group = ' . $this->server->apache_user,
            'listen.mode = 0660'
        ];
        foreach ($this->fpmConfig($profile) as $key => $value) {
            $lines[] = $key . ' = ' . $value;
        }
        // 전역으로 로드되지 않은 확장만 추가 로드 (pool 에서 zend_extension 은 로드 불가)
        foreach (array_diff($this->extensions($profile, $php), $php['loaded'], ['opcache', 'xdebug']) as $ext) {
            $lines[] = 'php_admin_value[extension] = ' . $ext . '.so';
        }
        foreach ($this->ini($profile) as $key => $value) {
            $lines[] = 'php_admin_value[' . $key . '] = ' . $value;
        }

        $path = $this->fill($this->server->fpm_pool_dir, $php['path']) . '/' . $this->pool($vhost, $profile) . '.conf';
        return [$path => implode("\n", $lines) . "\n"];
    }

    /**
     * @param array $phps
     * @return array
     */
    public function managed(array $phps) : array
    {
        $files = [];
        foreach ($phps as $path => $php) {
            $files = array_merge($files, glob($this->fill($this->server->fpm_pool_dir, $path) . '/sequence-*.conf') ?: []);
        }
        return $files;
    }

    /**
     * /proc 기준 가동 시간과 메모리
     * @return array
     */
    public function system() : array
    {
        preg_match_all('/^(MemTotal|MemAvailable):\s+(\d+)/m', (string) @file_get_contents('/proc/meminfo'), $m);
        $memory = array_combine($m[1], $m[2]);

        return [
            'uptime' => (int) @file_get_contents('/proc/uptime'),
            'memory_total' => ($memory['MemTotal'] ?? 0) * 1024,
            'memory_free' => ($memory['MemAvailable'] ?? 0) * 1024
        ];
    }

    /**
     * pool 파일이 바뀐 버전만 검사 또는 재시작
     * @param array $phps
     * @param array $paths
     * @param bool $reload
     * @return string
     */
    public function fpm(array $phps, array $paths, bool $reload) : string
    {
        foreach ($phps as $path => $php) {
            $pool_dir = $this->fill($this->server->fpm_pool_dir, $path);
            if (!preg_grep('#^' . preg_quote($pool_dir, '#') . '/#', $paths)) {
                continue;
            }

            $result = $this->exec($reload
                ? $this->fill($this->server->fpm_reload, $path)
                : escapeshellarg($this->fill($this->server->fpm_bin, $path)) . ' -t');
            if ($result['code'] !== 0) {
                return $result['output'];
            }
        }
        return '';
    }

    /**
     * @param object $vhost
     * @param object $profile
     * @return string
     */
    private function pool(object $vhost, object $profile) : string
    {
        return 'sequence-' . $vhost->account . '-' . $profile->id;
    }

    /**
     * @param object $vhost
     * @param object $profile
     * @param array $php
     * @return string
     */
    private function socket(object $vhost, object $profile, array $php) : string
    {
        return $this->fill($this->server->fpm_socket, $php['path'], ['{pool}' => $this->pool($vhost, $profile)]);
    }

}