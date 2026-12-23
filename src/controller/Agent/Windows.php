<?php

/**
 * 윈도우 처리 (mod_fcgid + php-cgi)
 */

namespace app\Agent;

class Windows extends Platform {

    /**
     * 윈도우는 계정 분리 없음
     * @return array
     */
    public function users() : array
    {
        return [];
    }

    /**
     * @param object $vhost
     * @return string
     */
    public function docroot(object $vhost) : string
    {
        return rtrim($this->server->web_root, '/') . '/' . $vhost->docroot;
    }

    /**
     * @param object $vhost
     * @param object $profile
     * @param array $php
     * @return string
     */
    public function handler(object $vhost, object $profile, array $php) : string
    {
        $fpm = $this->fpmConfig($profile);

        return implode("\n", [
            '    FcgidInitialEnv PHPRC "' . $this->server->profile_dir . '/sequence-' . $profile->id . '"',
            '    FcgidInitialEnv PHP_FCGI_MAX_REQUESTS ' . $fpm['pm.max_requests'],
            '    FcgidMaxRequestsPerProcess ' . $fpm['pm.max_requests'],
            '    FcgidMaxProcessesPerClass ' . $fpm['pm.max_children'],
            '    FcgidConnectTimeout ' . $vhost->connect_timeout,
            '    FcgidIOTimeout ' . max($vhost->send_timeout, $vhost->read_timeout),
            '    <Directory "' . $this->docroot($vhost) . '">',
            '        Options +ExecCGI',
            '        FcgidWrapper "' . $this->fill($this->server->php_cgi, $php['path']) . '" .php',
            '        <FilesMatch "\.php$">',
            '            SetHandler fcgid-script',
            '        </FilesMatch>',
            '    </Directory>'
        ]);
    }

    /**
     * 프로필별 php.ini (PHPRC 경로)
     * @param object $vhost
     * @param object $profile
     * @param array $php
     * @return array
     */
    public function profileFiles(object $vhost, object $profile, array $php) : array
    {
        $base = is_file($php['path'] . '/php.ini') ? $php['path'] . '/php.ini' : $php['path'] . '/php.ini-production';

        // 기본 확장 로드 구문은 주석 처리 후 프로필 확장으로 대체
        $ini = preg_replace('/^\s*((zend_)?extension\s*=)/mi', ';$1', (string) @file_get_contents($base));
        $lines = ['', '; Sequence profile: ' . $profile->id, 'extension_dir = "' . $php['path'] . '/ext"'];
        foreach ($this->extensions($profile, $php) as $ext) {
            // 7.2 미만은 짧은 이름 미지원으로 파일명 지정
            $file = version_compare($php['version'], '7.2', '<') ? 'php_' . $ext . '.dll' : $ext;
            $lines[] = (in_array($ext, ['opcache', 'xdebug']) ? 'zend_extension' : 'extension') . ' = ' . $file;
        }
        foreach ($this->ini($profile) as $key => $value) {
            $lines[] = $key . ' = "' . $value . '"';
        }

        return [
            $this->server->profile_dir . '/sequence-' . $profile->id . '/php.ini' => $ini . implode("\r\n", $lines) . "\r\n"
        ];
    }

    /**
     * @param array $phps
     * @return array
     */
    public function managed(array $phps) : array
    {
        return glob($this->server->profile_dir . '/sequence-*/php.ini') ?: [];
    }

    /**
     * Win32_OperatingSystem 기준 가동 시간과 메모리
     * @return array
     */
    public function system() : array
    {
        $result = $this->exec(
            'powershell -NoProfile -Command "Get-CimInstance Win32_OperatingSystem'
            . ' | Select-Object TotalVisibleMemorySize, FreePhysicalMemory,'
            . ' @{n=\'Uptime\';e={[int]((Get-Date) - $_.LastBootUpTime).TotalSeconds}} | ConvertTo-Json"'
        );
        $os = json_decode($result['output'], true) ?: [];

        return [
            'uptime' => (int) ($os['Uptime'] ?? 0),
            'memory_total' => ($os['TotalVisibleMemorySize'] ?? 0) * 1024,
            'memory_free' => ($os['FreePhysicalMemory'] ?? 0) * 1024
        ];
    }

}