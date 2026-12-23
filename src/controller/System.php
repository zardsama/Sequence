<?php

/**
 * 에이전트 상태 및 설정
 * @noinspection PhpUnused
 */

namespace app;

use JsonException;
use RuntimeException;

Class System extends Common {

    /**
     * 에이전트, Apache 상태와 등록 현황
     * @return void
     * @throws JsonException
     */
    public function status() : void
    {
        $this->dbCon();
        $data = [
            'vhosts' => $this->qb->table('vhosts')->count(),
            'enabled' => $this->qb->table('vhosts')->where('enabled', 1)->count(),
            'profiles' => $this->qb->table('profiles')->count(),
            'versions' => $this->qb->table('php_versions')->count(),
            // 프로필별 연결된 웹 서비스 수
            'usage' => $this->qb->table('profiles as p')
                ->join('php_versions as v', 'v.id', '=', 'p.php_version_id')
                ->leftJoin('vhosts as h', 'h.profile_id', '=', 'p.id')
                ->select('p.name', 'v.name as php', 'v.version')
                ->selectRaw('count(h.id) as vhosts, coalesce(sum(h.enabled), 0) as enabled')
                ->groupBy('p.id', 'p.name', 'v.name', 'v.version')
                ->orderBy('v.name')
                ->orderBy('p.name')
                ->get(),
            // 최근 변경 웹 서비스
            'recent' => $this->qb->table('vhosts')
                ->select('name', 'domains', 'enabled', 'updated_at')
                ->orderByDesc('updated_at')
                ->limit(5)
                ->get(),
            'agent' => null,
            'error' => ''
        ];
        try {
            $data['agent'] = $this->agent('status');
        } catch (RuntimeException $e) {
            $data['error'] = $e->getMessage();
        }
        $this->out(['status' => 'success', 'data' => $data]);
    }

    /**
     * 설정 경로 및 생성 파일 존재 확인
     * @return void
     * @throws JsonException
     */
    public function check() : void
    {
        $this->out(['status' => 'success', 'data' => $this->agent('check')]);
    }

    /**
     * 전체 설정 재반영
     * @return void
     * @throws JsonException
     */
    public function apply() : void
    {
        $this->out(['status' => 'success', 'data' => $this->agent('apply')]);
    }

    /**
     * 에이전트 설정파일 다시 읽기
     * @return void
     * @throws JsonException
     */
    public function reload() : void
    {
        $this->out(['status' => 'success', 'data' => $this->agent('reload')]);
    }

}