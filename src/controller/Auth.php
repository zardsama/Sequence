<?php

/**
 * 관리자 로그인
 * @noinspection PhpUnused
 */

namespace app;

use InvalidArgumentException;
use JsonException;

Class Auth extends Common {

    /**
     * 로그인 상태
     * @return void
     * @throws JsonException
     */
    public function status() : void
    {
        $this->dbCon();
        // 최초 실행 시 테이블 생성
        if (!$this->qb->getSchemaBuilder()->hasTable('admins')) {
            $schema = (string) file_get_contents(__ROOT_DIR__ . '/init/schema.sql');
            foreach (array_filter(array_map('trim', explode(';', $schema))) as $query) {
                $this->qb->unprepared($query);
            }
        }
        $this->out([
            'status' => 'success',
            'data' => [
                'login' => !empty($_SESSION['admin']),
                'username' => $_SESSION['admin'] ?? '',
                // 최고관리자 (최초 생성 계정)
                'super' => ($_SESSION['admin'] ?? '') === $this->qb->table('admins')->orderBy('id')->value('username'),
                'setup' => !$this->qb->table('admins')->exists()
            ]
        ]);
    }

    /**
     * 로그인 (관리자가 없으면 입력값으로 최초 관리자 생성)
     * @return void
     * @throws JsonException
     */
    public function login() : void
    {
        $username = trim($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        if ($username === '' || $password === '') {
            throw new InvalidArgumentException('아이디와 비밀번호를 입력해주세요.');
        }

        $this->dbCon();
        if (!$this->qb->table('admins')->exists()) {
            if (strlen($password) < 8) {
                throw new InvalidArgumentException('비밀번호는 8자 이상 입력해주세요.');
            }
            $this->qb->table('admins')->insert([
                'username' => $username,
                'password' => password_hash($password, PASSWORD_DEFAULT)
            ]);
        }

        // 5회 실패 시 잠금, 최고관리자가 해제
        $admin = $this->qb->table('admins')->where('username', $username)->first();
        if ($admin?->fail_count >= 5) {
            throw new InvalidArgumentException('로그인 5회 실패로 잠긴 계정입니다. 최고관리자에게 해제를 요청해주세요.');
        }
        if (!$admin || !password_verify($password, $admin->password)) {
            if ($admin) {
                $this->qb->table('admins')->where('id', $admin->id)->increment('fail_count');
            }
            throw new InvalidArgumentException('아이디 또는 비밀번호가 올바르지 않습니다.');
        }
        $this->qb->table('admins')->where('id', $admin->id)->update(['fail_count' => 0]);

        session_regenerate_id(true);
        $_SESSION['admin'] = $admin->username;
        $this->out(['status' => 'success']);
    }

    /**
     * 본인 비밀번호 변경
     * @return void
     * @throws JsonException
     */
    public function password() : void
    {
        $current = (string) ($_POST['current'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('비밀번호는 8자 이상 입력해주세요.');
        }

        $this->dbCon();
        $admin = $this->qb->table('admins')->where('username', $_SESSION['admin'] ?? '')->first();
        if (!$admin || !password_verify($current, $admin->password)) {
            throw new InvalidArgumentException('현재 비밀번호가 올바르지 않습니다.');
        }
        $this->qb->table('admins')->where('id', $admin->id)->update([
            'password' => password_hash($password, PASSWORD_DEFAULT)
        ]);
        $this->out(['status' => 'success']);
    }

    /**
     * @return void
     */
    public function logout() : void
    {
        session_destroy();
        $this->out(['status' => 'success']);
    }

}