<?php

/**
 * 루트 에이전트
 * - 웹에서 요청한 명령만 처리하며 conf 쓰기, 검사, 재시작을 담당
 */

namespace app\Agent;

use Illuminate\Database\Capsule\Manager as QB;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

class Server {

    private object $config;
    private Connection $qb;
    private Platform $platform;

    /**
     * @param string $config_file
     */
    public function __construct(private string $config_file)
    {
        $this->load();
    }

    /**
     * 설정파일 읽기 (listen 변경은 재시작 필요)
     * @return array
     */
    private function load() : array
    {
        $config = json_decode((string) @file_get_contents($this->config_file));
        if (!is_object($config)) {
            throw new RuntimeException('설정파일을 읽을 수 없습니다. ' . $this->config_file);
        }
        if (empty($config->agent->token)) {
            throw new RuntimeException('agent.token 설정이 필요합니다.');
        }
        $this->config = $config;
        $this->platform = PHP_OS_FAMILY === 'Windows' ? new Windows($config->server) : new Linux($config->server);

        $capsule = new QB;
        $capsule->addConnection((array) $config->database);
        $this->qb = $capsule->getConnection();
        return ['server' => $config->server];
    }

    /**
     * 소켓 대기
     * @return void
     */
    public function run() : void
    {
        $listen = $this->config->agent->listen;
        $socket_file = str_starts_with($listen, 'unix://') ? substr($listen, 7) : '';
        if ($socket_file && file_exists($socket_file)) {
            unlink($socket_file);
        }

        $server = stream_socket_server($listen, $errno, $errstr);
        if (!$server) {
            throw new RuntimeException($errstr, $errno);
        }
        // 웹 사용자 그룹만 소켓 접근
        if ($socket_file) {
            chmod($socket_file, 0660);
            if (!empty($this->config->agent->socket_group)) {
                chgrp($socket_file, $this->config->agent->socket_group);
            }
        }
        echo date('Y-m-d H:i:s') . ' listen ' . $listen . PHP_EOL;

        while (true) {
            $client = @stream_socket_accept($server, -1);
            if (!$client) {
                continue;
            }
            stream_set_timeout($client, 10);
            $request = json_decode((string) fgets($client), true);

            try {
                $response = ['status' => 'success', 'data' => $this->dispatch($request)];
            } catch (Throwable $e) {
                $response = ['status' => 'error', 'message' => $e->getMessage()];
            }
            echo date('Y-m-d H:i:s') . ' ' . ($request['command'] ?? '-') . ' ' . $response['status'] . PHP_EOL;

            fwrite($client, json_encode($response, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
            fclose($client);
        }
    }

    /**
     * @param mixed $request
     * @return array
     */
    private function dispatch(mixed $request) : array
    {
        if (!is_array($request) || !hash_equals($this->config->agent->token, (string) ($request['token'] ?? ''))) {
            throw new InvalidArgumentException('에이전트 인증에 실패하였습니다.');
        }

        return match ($request['command'] ?? '') {
            'status' => $this->status(),
            'reload' => $this->load(),
            'check' => $this->check(),
            'users' => $this->platform->users(),
            'scan' => array_values($this->platform->scan()),
            'dirs' => $this->dirs($request),
            'mkdir' => $this->mkdir($request),
            'apply' => $this->apply(),
            'certbot' => $this->certbot((int) ($request['id'] ?? 0)),
            'certbot_delete' => $this->certbotDelete((string) ($request['name'] ?? '')),
            default => throw new InvalidArgumentException('알 수 없는 명령입니다.')
        };
    }

    /**
     * 에이전트 및 Apache 상태
     * @return array
     */
    private function status() : array
    {
        return [
            'os' => PHP_OS_FAMILY,
            'php' => PHP_VERSION,
            'host' => gethostname(),
            'server' => $this->config->server,
            'apache' => $this->platform->exec($this->config->server->apache_test),
            // 웹 루트 디스크, 부하(리눅스만), 가동 시간과 메모리
            'disk' => [
                'total' => @disk_total_space($this->config->server->web_root),
                'free' => @disk_free_space($this->config->server->web_root)
            ],
            'load' => function_exists('sys_getloadavg') ? sys_getloadavg() : null,
            'system' => $this->platform->system()
        ];
    }

    /**
     * 설정 경로와 생성 대상 파일의 실제 존재 여부
     * @return array
     */
    private function check() : array
    {
        $server = $this->config->server;
        $phps = $this->platform->scan();

        $items = [];
        $dirs = [
            'apache_conf_dir' => $server->apache_conf_dir,
            'access_log' => dirname($server->access_log),
            'error_log' => dirname($server->error_log),
            'web_root' => $server->web_root,
            'profile_dir' => $server->profile_dir,
            'acme_webroot' => $server->acme_webroot
        ];
        foreach ($dirs as $key => $path) {
            $items[] = ['type' => 'dir', 'name' => $key, 'path' => $path, 'exists' => is_dir($path)];
        }
        foreach ($phps as $path => $php) {
            $items[] = ['type' => 'php', 'name' => $php['name'], 'path' => $path, 'exists' => true];
        }

        // DB 기준 생성될 파일과 실제 파일 비교
        [$files, $warnings] = $this->build($phps);
        foreach ($files as $path => $content) {
            $items[] = [
                'type' => 'file',
                'name' => basename($path),
                'path' => $path,
                'exists' => is_file($path),
                'synced' => is_file($path) && file_get_contents($path) === $content
            ];
        }
        return ['items' => $items, 'warnings' => $warnings];
    }

    /**
     * DB 기준으로 설정 파일 생성 후 검사, 실패 시 복원
     * @return array
     */
    private function apply() : array
    {
        $server = $this->config->server;
        $phps = $this->platform->scan();
        [$files, $warnings] = $this->build($phps);

        // 기존 관리 파일 백업 (sequence- 접두어 파일만 관리)
        $backup = [];
        $confs = glob($server->apache_conf_dir . '/sequence-*.conf') ?: [];
        $certs = glob($server->apache_conf_dir . '/sequence-ssl/*') ?: [];
        foreach (array_merge($confs, $certs, $this->platform->managed($phps)) as $path) {
            $backup[str_replace('\\', '/', $path)] = file_get_contents($path);
        }
        // 오류로 제외된 웹 서비스의 conf, 인증서와 공용 프로필 파일은 기존 파일 유지
        if ($warnings) {
            $dir = $server->apache_conf_dir;
            $names = $this->qb->table('vhosts')->where('enabled', 1)->pluck('name')->all();
            foreach (array_diff_key($backup, $files) as $path => $content) {
                $pattern = '#^' . preg_quote($dir, '#') . '/(sequence-ssl/([\w-]+)\.\w+|sequence-([\w-]+)\.conf)$#';
                $name = preg_replace($pattern, '$2$3', $path, -1, $count);
                if (!$count || in_array($name, $names) && !isset($files[$dir . '/sequence-' . $name . '.conf'])) {
                    $files[$path] = $content;
                }
            }
        }
        $changed = array_keys(array_diff_assoc($files, $backup) + array_diff_key($backup, $files));
        if (!$changed) {
            return ['changed' => 0, 'warnings' => $warnings];
        }

        $this->write($files, $backup);
        $result = $this->platform->exec($server->apache_test);
        $error = $result['code'] !== 0 ? $result['output'] : $this->platform->fpm($phps, $changed, false);
        if ($error !== '') {
            $this->write($backup, $files);
            throw new RuntimeException("설정 검사에 실패하여 이전 설정으로 복원하였습니다.\n" . $error);
        }

        $error = $this->platform->fpm($phps, $changed, true);
        if ($error !== '') {
            $warnings[] = 'PHP-FPM 재시작 실패: ' . $error;
        }
        $result = $this->platform->exec($server->apache_reload);
        if ($result['code'] !== 0) {
            $warnings[] = 'Apache 재시작 실패: ' . $result['output'];
        }
        return ['changed' => count($changed), 'warnings' => $warnings];
    }

    /**
     * Let's Encrypt 인증서 발급
     * @param int $id
     * @return array
     */
    private function certbot(int $id) : array
    {
        $server = $this->config->server;
        if (empty($server->certbot)) {
            throw new InvalidArgumentException('certbot 명령이 설정되지 않았습니다.');
        }
        $vhost = $this->qb->table('vhosts')->find($id) ?? throw new InvalidArgumentException('웹 서비스가 없습니다.');

        $domains = '';
        foreach ($this->domains($vhost) as $domain) {
            if (str_contains($domain, '*')) {
                throw new InvalidArgumentException('와일드카드 도메인은 자동 발급할 수 없습니다.');
            }
            $domains .= ' -d ' . escapeshellarg($domain);
        }

        $result = $this->platform->exec(strtr($server->certbot, [
            '{webroot}' => escapeshellarg($server->acme_webroot),
            '{domains}' => trim($domains),
            '{name}' => escapeshellarg($vhost->name),
            '{email}' => escapeshellarg($server->ssl_email)
        ]));
        if ($result['code'] !== 0) {
            throw new RuntimeException("인증서 발급에 실패하였습니다.\n" . $result['output']);
        }

        $this->qb->table('vhosts')->where('id', $id)->update(['ssl_ready' => 1]);
        return $this->apply();
    }

    /**
     * 삭제된 웹 서비스의 Let's Encrypt 인증서 삭제
     * @param string $name
     * @return array
     */
    private function certbotDelete(string $name) : array
    {
        $server = $this->config->server;
        if (empty($server->certbot_delete)) {
            return [];
        }
        // 사용 중인 웹 서비스의 인증서는 삭제 불가
        if ($name === '' || $this->qb->table('vhosts')->where('name', $name)->exists()) {
            throw new InvalidArgumentException('삭제할 수 없는 인증서입니다.');
        }

        $result = $this->platform->exec(strtr($server->certbot_delete, ['{name}' => escapeshellarg($name)]));
        if ($result['code'] !== 0) {
            throw new RuntimeException("인증서 삭제에 실패하였습니다.\n" . $result['output']);
        }
        return [];
    }

    /**
     * 문서 루트 찾아보기 (하위 폴더 목록)
     * @param array $request
     * @return array
     */
    private function dirs(array $request) : array
    {
        $path = trim((string) ($request['path'] ?? ''), '/ ');
        if (!preg_match('#^[\w./-]*$#u', $path) || preg_match('#(^|/)\.\.(/|$)#', $path)) {
            throw new InvalidArgumentException('문서 루트 형식이 올바르지 않습니다.');
        }

        $account = (string) ($request['account'] ?? '');
        $home = realpath($this->platform->docroot((object) ['account' => $account, 'docroot' => '']));
        $base = realpath($this->platform->docroot((object) ['account' => $account, 'docroot' => $path]));
        // 심볼릭 링크로 계정 홈 밖을 가리키는 위치는 제외
        if (!$home || !$base || !str_starts_with($base . DIRECTORY_SEPARATOR, $home . DIRECTORY_SEPARATOR)) {
            return [];
        }
        return array_map('basename', glob($base . '/*', GLOB_ONLYDIR) ?: []);
    }

    /**
     * 문서 루트 찾아보기 위치에 새 폴더 생성
     * @param array $request
     * @return array
     */
    private function mkdir(array $request) : array
    {
        $path = trim((string) ($request['path'] ?? ''), '/ ');
        $name = trim((string) ($request['name'] ?? ''));
        if (
            !preg_match('#^[\w./-]*$#u', $path) ||
            preg_match('#(^|/)\.\.(/|$)#', $path) ||
            !preg_match('#^[\w-][\w.-]*$#u', $name)
        ) {
            throw new InvalidArgumentException('폴더 이름이 올바르지 않습니다.');
        }

        $account = (string) ($request['account'] ?? '');
        $home = realpath($this->platform->docroot((object) ['account' => $account, 'docroot' => '']));
        $parent = realpath($this->platform->docroot((object) ['account' => $account, 'docroot' => $path]));
        // 심볼릭 링크로 계정 홈 밖을 가리키는 위치는 차단
        if (!$home || !$parent || !str_starts_with($parent . DIRECTORY_SEPARATOR, $home . DIRECTORY_SEPARATOR)) {
            throw new InvalidArgumentException('폴더를 생성할 수 없는 위치입니다.');
        }
        $dir = $parent . DIRECTORY_SEPARATOR . $name;
        if (file_exists($dir)) {
            throw new InvalidArgumentException('이미 존재하는 폴더입니다.');
        }
        if (!@mkdir($dir, 0755)) {
            throw new RuntimeException('폴더를 생성할 수 없습니다. ' . $dir);
        }
        // 계정 홈 하위는 해당 계정 소유로 변경
        if ($account !== '') {
            $this->platform->exec('chown ' . escapeshellarg($account . ':') . ' ' . escapeshellarg($dir));
        }
        return ['name' => $name];
    }

    /**
     * 활성 vhost 기준 생성할 파일 목록
     * @param array $phps
     * @return array [파일 => 내용, 경고]
     */
    private function build(array $phps) : array
    {
        $versions = $this->qb->table('php_versions')->get()->keyBy('id');
        $profiles = $this->qb->table('profiles')->get()->keyBy('id');

        $files = [];
        $warnings = [];
        foreach ($this->qb->table('vhosts')->where('enabled', 1)->orderBy('name')->get() as $vhost) {
            try {
                $profile = $profiles[$vhost->profile_id] ?? throw new InvalidArgumentException('프로필이 없습니다.');
                $php = $phps[$versions[$profile->php_version_id]->path ?? '']
                    ?? throw new InvalidArgumentException('PHP 설치 경로를 찾을 수 없습니다.');

                $conf = $this->vhostConf($vhost, $profile, $php);
                $files += $this->platform->profileFiles($vhost, $profile, $php);
                $files[$this->config->server->apache_conf_dir . '/sequence-' . $vhost->name . '.conf'] = $conf;

                // 직접 지정 인증서 파일
                if ($vhost->ssl == 2) {
                    $ssl_file = $this->config->server->apache_conf_dir . '/sequence-ssl/' . $vhost->name;
                    $files[$ssl_file . '.crt'] = $vhost->ssl_cert . "\n";
                    $files[$ssl_file . '.key'] = $vhost->ssl_key . "\n";
                    if ($vhost->ssl_chain !== '') {
                        $files[$ssl_file . '.chain'] = $vhost->ssl_chain . "\n";
                    }
                }
            } catch (InvalidArgumentException $e) {
                $warnings[] = $vhost->name . ': ' . $e->getMessage();
            }
        }
        return [$files, $warnings];
    }

    /**
     * Apache vhost conf
     * @param object $vhost
     * @param object $profile
     * @param array $php
     * @return string
     */
    private function vhostConf(object $vhost, object $profile, array $php) : string
    {
        $server = $this->config->server;
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,49}$/', $vhost->name)) {
            throw new InvalidArgumentException('이름 형식이 올바르지 않습니다.');
        }
        if (!preg_match('#^[\w./-]*$#u', $vhost->docroot) || preg_match('#(^|/)\.\.(/|$)#', $vhost->docroot)) {
            throw new InvalidArgumentException('문서 루트 형식이 올바르지 않습니다.');
        }

        $domains = $this->domains($vhost);
        $docroot = $this->platform->docroot($vhost);
        $body = array_filter([
            '    ServerName ' . $domains[0],
            count($domains) > 1 ? '    ServerAlias ' . implode(' ', array_slice($domains, 1)) : '',
            '    DocumentRoot "' . $docroot . '"',
            '    ErrorLog "' . strtr($server->error_log, ['{name}' => $vhost->name]) . '"',
            '    CustomLog "' . strtr($server->access_log, ['{name}' => $vhost->name]) . '" combined',
            // ACME 인증용 공용 디렉터리
            '    Alias /.well-known/acme-challenge/ "' . $server->acme_webroot . '/.well-known/acme-challenge/"',
            '    <Directory "' . $server->acme_webroot . '/.well-known/acme-challenge">',
            '        Require all granted',
            '    </Directory>',
            '    <Directory "' . $docroot . '">',
            '        Options FollowSymLinks',
            '        AllowOverride All',
            '        Require all granted',
            '    </Directory>',
            $this->platform->handler($vhost, $profile, $php)
        ]);

        $conf = ['# ' . $vhost->name . ' ' . preg_replace('/\s+/', ' ', $vhost->description), '<VirtualHost *:80>'];
        $conf = array_merge($conf, $body);
        if ($vhost->ssl_ready) {
            // 직접 지정 인증서 또는 Let's Encrypt 인증서 (인증서, 개인 키, 체인)
            $cert_dir = strtr($server->cert_dir, ['{name}' => $vhost->name]);
            $ssl_file = $server->apache_conf_dir . '/sequence-ssl/' . $vhost->name;
            $cert = $vhost->ssl == 2
                ? [$ssl_file . '.crt', $ssl_file . '.key', $vhost->ssl_chain !== '' ? $ssl_file . '.chain' : '']
                : [$cert_dir . '/fullchain.pem', $cert_dir . '/privkey.pem', ''];
            if (preg_match('/["\r\n]/', implode('', $cert))) {
                throw new InvalidArgumentException('인증서 경로 형식이 올바르지 않습니다.');
            }
            array_push(
                $conf,
                '    RewriteEngine On',
                '    RewriteCond %{REQUEST_URI} !^/\.well-known/acme-challenge/',
                '    RewriteRule ^ https://%{HTTP_HOST}%{REQUEST_URI} [R=301,L]',
                '</VirtualHost>',
                '<VirtualHost *:443>',
                ...$body
            );
            array_push(
                $conf,
                '    SSLEngine on',
                '    SSLCertificateFile "' . $cert[0] . '"',
                '    SSLCertificateKeyFile "' . $cert[1] . '"'
            );
            if ($cert[2]) {
                $conf[] = '    SSLCertificateChainFile "' . $cert[2] . '"';
            }
        }
        $conf[] = '</VirtualHost>';

        return implode("\n", $conf) . "\n";
    }

    /**
     * 도메인 목록 검증
     * @param object $vhost
     * @return array
     */
    private function domains(object $vhost) : array
    {
        $domains = preg_split('/[\s,]+/', trim($vhost->domains), -1, PREG_SPLIT_NO_EMPTY);
        if (!$domains) {
            throw new InvalidArgumentException('도메인이 없습니다.');
        }
        foreach ($domains as $domain) {
            if (!preg_match('/^(\*\.)?[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $domain)) {
                throw new InvalidArgumentException('도메인 형식이 올바르지 않습니다. ' . $domain);
            }
        }
        return $domains;
    }

    /**
     * 파일 쓰기 및 목록에 없는 기존 파일 삭제
     * @param array $files
     * @param array $old
     * @return void
     */
    private function write(array $files, array $old) : void
    {
        foreach (array_diff_key($old, $files) as $path => $content) {
            unlink($path);
        }
        foreach ($files as $path => $content) {
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0755, true);
            }
            // 개인 키는 내용을 쓰기 전 소유자만 읽기로 지정
            if (str_ends_with($path, '.key')) {
                touch($path);
                chmod($path, 0600);
            }
            file_put_contents($path, $content);
        }
    }

}