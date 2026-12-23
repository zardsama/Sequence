<?php

/**
 * 관리자 관리 (최고관리자 전용)
 * * @noinspection PhpUnused
 */

namespace app;

use InvalidArgumentException;
use JsonException;

Class Admin extends Common {

    private int $super_id;

    /**
     * 최고관리자 (최초 생성 계정) 확인
     * @throws JsonException
     */
    public function __construct()
    {
        $this->dbCon();
        $super = $this->qb->table('admins')->orderBy('id')->first();
        if (!$super || $super->username !== ($_SESSION['admin'] ?? '')) {
            throw new InvalidArgumentException('최고관리자만 접근할 수 있습니다.');
        }
        $this->super_id = $super->id;
    }

    /**
     * 관리자 목록
     * @return void
     */
    public function admins() : void
    {
        $this->out([
            'status' => 'success',
            'data' => [
                'super_id' => $this->super_id,
                'admins' => $this->qb->table('admins')->select('id', 'username', 'fail_count', 'created_at')->orderBy('id')->get()
            ]
        ]);
    }

    /**
     * 관리자 생성 또는 비밀번호 변경
     * @return void
     */
    public function save() : void
    {
        $id = (int) ($_POST['id'] ?? 0);
        $username = trim($_POST['username'] ?? '');
        $password = (string) ($_POST['password'] ?? '');
        if (strlen($password) < 8) {
            throw new InvalidArgumentException('비밀번호는 8자 이상 입력해주세요.');
        }

        if ($id) {
            $this->qb->table('admins')->where('id', $id)->update([
                'password' => password_hash($password, PASSWORD_DEFAULT)
            ]);
        } else {
            if ($username === '') {
                throw new InvalidArgumentException('아이디를 입력해주세요.');
            }
            if ($this->qb->table('admins')->where('username', $username)->exists()) {
                throw new InvalidArgumentException('이미 사용 중인 아이디입니다.');
            }
            $this->qb->table('admins')->insert([
                'username' => $username,
                'password' => password_hash($password, PASSWORD_DEFAULT)
            ]);
        }
        $this->out(['status' => 'success']);
    }

    /**
     * 로그인 잠금 해제
     * @return void
     */
    public function unlock() : void
    {
        $this->qb->table('admins')->where('id', (int) ($_POST['id'] ?? 0))->update(['fail_count' => 0]);
        $this->out(['status' => 'success']);
    }

    /**
     * @return void
     */
    public function remove() : void
    {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id === $this->super_id) {
            throw new InvalidArgumentException('최고관리자는 삭제할 수 없습니다.');
        }
        $this->qb->table('admins')->delete($id);
        $this->out(['status' => 'success']);
    }

}