<?php

/**
 * 웹 서비스 (vhost)
 * @noinspection PhpUnused
 */

namespace app;

use InvalidArgumentException;
use JsonException;
use RuntimeException;

Class Vhost extends Common {

    /**
     * 웹 서비스 목록
     * @return void
     * @throws JsonException
     */
    public function index() : void
    {
        $this->dbCon();
        $this->out([
            'status' => 'success',
            'data' => $this->qb->table('vhosts as h')
                ->leftJoin('profiles as p', 'p.id', '=', 'h.profile_id')
                ->leftJoin('php_versions as v', 'v.id', '=', 'p.php_version_id')
                ->select(
                    'h.id', 'h.name', 'h.description', 'h.account', 'h.domains', 'h.docroot', 'h.enabled',
                    'h.ssl', 'h.ssl_ready', 'p.name as profile', 'v.name as php'
                )
                ->orderBy('h.name')
                ->get()
        ]);
    }

    /**
     * 웹 서비스 상세 (신규는 기본값)
     * @return void
     * @throws JsonException
     */
    public function get() : void
    {
        $this->dbCon();
        $vhost = $this->qb->table('vhosts')->find((int) ($_GET['id'] ?? 0)) ?? [
            'id' => 0,
            'name' => '',
            'description' => '',
            'account' => '',
            'domains' => '',
            'docroot' => '',
            'profile_id' => '',
            'enabled' => 1,
            'ssl' => 0,
            'ssl_ready' => 0,
            'ssl_cert' => '',
            'ssl_key' => '',
            'ssl_chain' => '',
            'connect_timeout' => 300,
            'send_timeout' => 300,
            'read_timeout' => 300
        ];
        $this->out(['status' => 'success', 'data' => $vhost]);
    }

    /**
     * 시스템 계정 목록 (윈도우는 빈 목록)
     * @return void
     * @throws JsonException
     */
    public function users() : void
    {
        $this->out(['status' => 'success', 'data' => $this->agent('users')]);
    }

    /**
     * 문서 루트 찾아보기 (web_root 또는 계정 홈 기준 하위 폴더)
     * @return void
     * @throws JsonException
     */
    public function dirs() : void
    {
        $this->out(['status' => 'success', 'data' => $this->agent('dirs', [
            'account' => $_GET['account'] ?? '',
            'path' => $_GET['path'] ?? ''
        ])]);
    }

    /**
     * 문서 루트 찾아보기 위치에 새 폴더 생성
     * @return void
     * @throws JsonException
     */
    public function mkdir() : void
    {
        $this->out(['status' => 'success', 'data' => $this->agent('mkdir', [
            'account' => $_POST['account'] ?? '',
            'path' => $_POST['path'] ?? '',
            'name' => $_POST['name'] ?? ''
        ])]);
    }

    /**
     * 저장 후 반영, SSL 사용 시 인증서 발급
     * @return void
     * @throws JsonException
     */
    public function save() : void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $data = [
            'name' => strtolower(trim($_POST['name'] ?? '')),
            'description' => trim($_POST['description'] ?? ''),
            'account' => trim($_POST['account'] ?? ''),
            'domains' => trim(preg_replace('/[\s,]+/', ' ', $_POST['domains'] ?? '')),
            'docroot' => trim($_POST['docroot'] ?? '', '/ '),
            'profile_id' => (int) ($_POST['profile_id'] ?? 0),
            'enabled' => (int) !empty($_POST['enabled']),
            'ssl' => min(2, max(0, (int) ($_POST['ssl'] ?? 0))),
            'ssl_cert' => trim(str_replace("\r", '', $_POST['ssl_cert'] ?? '')),
            'ssl_key' => trim(str_replace("\r", '', $_POST['ssl_key'] ?? '')),
            'ssl_chain' => trim(str_replace("\r", '', $_POST['ssl_chain'] ?? '')),
            'connect_timeout' => max(1, (int) ($_POST['connect_timeout'] ?? 300)),
            'send_timeout' => max(1, (int) ($_POST['send_timeout'] ?? 300)),
            'read_timeout' => max(1, (int) ($_POST['read_timeout'] ?? 300))
        ];
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{0,49}$/', $data['name'])) {
            throw new InvalidArgumentException('이름은 영문 소문자, 숫자, -, _ 만 사용할 수 있습니다.');
        }
        if (preg_grep('/^(\*\.)?[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', explode(' ', $data['domains']), PREG_GREP_INVERT)) {
            throw new InvalidArgumentException('도메인 형식이 올바르지 않습니다.');
        }
        if (!preg_match('#^[\w./-]*$#u', $data['docroot']) || preg_match('#(^|/)\.\.(/|$)#', $data['docroot'])) {
            throw new InvalidArgumentException('문서 루트 형식이 올바르지 않습니다.');
        }
        if (
            $data['ssl'] === 2 &&
            (
                !str_contains($data['ssl_cert'], '-----BEGIN CERTIFICATE-----') ||
                !preg_match('/-----BEGIN [A-Z ]*PRIVATE KEY-----/', $data['ssl_key']) ||
                $data['ssl_chain'] !== '' && !str_contains($data['ssl_chain'], '-----BEGIN CERTIFICATE-----')
            )
        ) {
            throw new InvalidArgumentException('인증서 파일과 개인 키 파일을 PEM 형식으로 업로드해주세요.');
        }

        $this->dbCon();
        if (!$this->qb->table('profiles')->where('id', $data['profile_id'])->exists()) {
            throw new InvalidArgumentException('PHP 프로필을 선택해주세요.');
        }
        if ($this->qb->table('vhosts')->where('name', $data['name'])->where('id', '!=', $id)->exists()) {
            throw new InvalidArgumentException('이미 사용 중인 이름입니다.');
        }

        // 직접 지정은 바로 적용, Let's Encrypt 는 이름, 도메인이 바뀌면 재발급
        $before = $this->qb->table('vhosts')->find($id);
        $data['ssl_ready'] = (int) (
            $data['ssl'] === 2 ||
            $before &&
            $data['ssl'] === 1 &&
            $before->ssl == 1 &&
            $before->ssl_ready &&
            $before->name === $data['name'] &&
            $before->domains === $data['domains']
        );
        if ($before) {
            $this->qb->table('vhosts')->where('id', $id)->update($data);
        } else {
            $id = $this->qb->table('vhosts')->insertGetId($data);
        }
        $result = $this->applyOrRevert('vhosts', $id, $before);

        // 인증서 발급 실패 시에도 HTTP 설정은 유지
        if ($data['enabled'] && $data['ssl'] && !$data['ssl_ready']) {
            try {
                $result = $this->agent('certbot', ['id' => $id]);
            } catch (RuntimeException $e) {
                $result['warnings'][] = $e->getMessage();
            }
        }

        // 이름 변경, SSL 해제, 직접 지정 변경 시 이전 Let's Encrypt 인증서 삭제
        if ($before?->ssl == 1 && ($before->name !== $data['name'] || $data['ssl'] !== 1)) {
            try {
                $this->agent('certbot_delete', ['name' => $before->name]);
            } catch (RuntimeException $e) {
                $result['warnings'][] = $e->getMessage();
            }
        }
        $this->out(['status' => 'success', 'data' => $result]);
    }

    /**
     * 삭제 후 반영, 실패 시 복원
     * @return void
     * @throws JsonException
     */
    public function remove() : void
    {
        $id = (int) ($_POST['id'] ?? 0);

        $this->dbCon();
        $before = $this->qb->table('vhosts')->find($id);
        $this->qb->table('vhosts')->delete($id);
        try {
            $result = $this->agent('apply');
        } catch (RuntimeException $e) {
            if ($before) {
                $this->qb->table('vhosts')->insert((array) $before);
            }
            throw $e;
        }

        // Let's Encrypt 인증서 삭제, 실패 시 경고만 표시
        if ($before?->ssl == 1) {
            try {
                $this->agent('certbot_delete', ['name' => $before->name]);
            } catch (RuntimeException $e) {
                $result['warnings'][] = $e->getMessage();
            }
        }
        $this->out(['status' => 'success', 'data' => $result]);
    }

}