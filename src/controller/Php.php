<?php

/**
 * PHP 버전 및 프로필
 * @noinspection PhpUnused
 */

namespace app;

use app\Agent\Platform;
use InvalidArgumentException;
use JsonException;

Class Php extends Common {

    /**
     * 등록된 PHP 버전 (OS별 확장 처리 구분용 os 포함)
     * @return void
     * @throws JsonException
     */
    public function versions() : void
    {
        $this->dbCon();
        $this->out([
            'status' => 'success',
            'data' => [
                'os' => PHP_OS_FAMILY,
                'versions' => $this->qb->table('php_versions')->orderBy('name')->get()
            ]
        ]);
    }

    /**
     * 설치된 PHP 검색
     * @return void
     * @throws JsonException
     */
    public function scan() : void
    {
        $this->dbCon();
        $registered = $this->qb->table('php_versions')->pluck('id', 'path');

        $phps = $this->agent('scan');
        foreach ($phps as $k => $php) {
            $phps[$k]['registered'] = isset($registered[$php['path']]);

            // 등록된 버전은 현재 설치 정보로 갱신 (PHP 업데이트 반영)
            if ($phps[$k]['registered']) {
                $this->qb->table('php_versions')->where('path', $php['path'])->update([
                    'name' => $php['name'],
                    'version' => $php['version'],
                    'extensions' => json_encode($php['extensions']),
                    'loaded' => json_encode($php['loaded'])
                ]);
            }
        }
        $this->out(['status' => 'success', 'data' => $phps]);
    }

    /**
     * PHP 버전 등록 (등록된 경우 확장 목록 갱신)
     * @return void
     * @throws JsonException
     */
    public function register() : void
    {
        $path = $_POST['path'] ?? '';
        $php = array_column($this->agent('scan'), null, 'path')[$path] ?? null;
        if (!$php) {
            throw new InvalidArgumentException('설치된 PHP 경로가 아닙니다.');
        }

        $this->dbCon();
        $this->qb->table('php_versions')->updateOrInsert(['path' => $path], [
            'name' => $php['name'],
            'version' => $php['version'],
            'extensions' => json_encode($php['extensions']),
            'loaded' => json_encode($php['loaded'])
        ]);
        $this->out(['status' => 'success']);
    }

    /**
     * @return void
     * @throws JsonException
     */
    public function removeVersion() : void
    {
        $id = (int) ($_POST['id'] ?? 0);

        $this->dbCon();
        if ($this->qb->table('profiles')->where('php_version_id', $id)->exists()) {
            throw new InvalidArgumentException('사용 중인 프로필이 있어 삭제할 수 없습니다.');
        }
        $this->qb->table('php_versions')->delete($id);
        $this->out(['status' => 'success']);
    }

    /**
     * 프로필 목록
     * @return void
     * @throws JsonException
     */
    public function profiles() : void
    {
        $this->dbCon();
        $vhosts = $this->qb->table('vhosts')
            ->selectRaw('count(*)')
            ->whereColumn('profile_id', 'p.id');

        $this->out([
            'status' => 'success',
            'data' => $this->qb->table('profiles as p')
                ->join('php_versions as v', 'v.id', '=', 'p.php_version_id')
                ->select('p.id', 'p.name', 'p.description', 'v.name as php', 'v.version')
                ->selectSub($vhosts, 'vhosts')
                ->orderBy('p.name')
                ->get()
        ]);
    }

    /**
     * 프로필 상세 (신규는 기본값)
     * @return void
     * @throws JsonException
     */
    public function profile() : void
    {
        $this->dbCon();
        $profile = $this->qb->table('profiles')->find((int) ($_GET['id'] ?? 0)) ?? (object) [
            'id' => 0,
            'name' => '',
            'description' => '',
            'php_version_id' => '',
            'display_errors' => 0,
            'opcache' => 1,
            'open_basedir' => '',
            'extensions' => json_encode([
                'bcmath', 'curl', 'dom', 'fileinfo', 'ftp', 'gd', 'hash', 'iconv', 'imagick', 'json', 'libxml',
                'mbstring', 'mcrypt', 'openssl', 'pdo', 'pdo_mysql', 'redis', 'simplexml', 'sockets', 'xml', 'zip'
            ]),
            'fpm' => '[]',
            'ini' => json_encode([
                'memory_limit' => '256M',
                'upload_max_filesize' => '64M',
                'post_max_size' => '64M',
                'max_execution_time' => '300',
                'date.timezone' => 'Asia/Seoul'
            ])
        ];
        $profile->extensions = json_decode($profile->extensions, true);
        $profile->fpm = json_decode($profile->fpm, true) + Platform::FPM;
        $profile->ini = (object) json_decode($profile->ini, true);

        $this->out(['status' => 'success', 'data' => $profile]);
    }

    /**
     * 프로필 저장 후 반영
     * @return void
     * @throws JsonException
     */
    public function saveProfile() : void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $data = [
            'name' => trim($_POST['name'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'php_version_id' => (int) ($_POST['php_version_id'] ?? 0),
            'display_errors' => (int) !empty($_POST['display_errors']),
            'opcache' => (int) !empty($_POST['opcache']),
            'open_basedir' => trim($_POST['open_basedir'] ?? ''),
            'extensions' => json_encode(array_values((array) ($_POST['extensions'] ?? []))),
            'fpm' => json_encode(array_intersect_key((array) ($_POST['fpm'] ?? []), Platform::FPM)),
            'ini' => json_encode((object) ($_POST['ini'] ?? []))
        ];
        if ($data['name'] === '') {
            throw new InvalidArgumentException('프로필 이름을 입력해주세요.');
        }

        $this->dbCon();
        if (!$this->qb->table('php_versions')->where('id', $data['php_version_id'])->exists()) {
            throw new InvalidArgumentException('PHP 버전을 선택해주세요.');
        }

        $before = $this->qb->table('profiles')->find($id);
        if ($before) {
            $this->qb->table('profiles')->where('id', $id)->update($data);
        } else {
            $id = $this->qb->table('profiles')->insertGetId($data);
        }

        $this->out(['status' => 'success', 'data' => $this->applyOrRevert('profiles', $id, $before)]);
    }

    /**
     * @return void
     * @throws JsonException
     */
    public function removeProfile() : void
    {
        $id = (int) ($_POST['id'] ?? 0);

        $this->dbCon();
        if ($this->qb->table('vhosts')->where('profile_id', $id)->exists()) {
            throw new InvalidArgumentException('사용 중인 웹 서비스가 있어 삭제할 수 없습니다.');
        }
        $this->qb->table('profiles')->delete($id);
        $this->out(['status' => 'success']);
    }

}