<?php

/**
 * @noinspection PhpUnused
 * @noinspection PhpNoReturnAttributeCanBeAddedInspection
 */

namespace app;

use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Illuminate\Database\Capsule\Manager as QB;
use Illuminate\Database\Connection;
use PDO;

Class Common {

    protected object $config;
    protected Connection $qb;

    /**
     * @return void
     * @throws JsonException
     */

    private function getConfig() : void
    {
        $config = json_decode(
            file_get_contents(__ROOT_DIR__ . '/init/config.json')
        );
        if (!is_object($config)) {
            throw new JsonException('설정파일에 오류가 발견되었습니다.');
        }
        $this->config = $config;
    }

    /**
     * @return Connection
     * @throws JsonException
     */
    protected function dbCon() : Connection
    {
        $this->getConfig();
        $database = $this->config->database;
        $database->options = [
            PDO::ATTR_TIMEOUT => 5
        ];

        if (empty($database->driver)) {
            throw new InvalidArgumentException('데이터베이스 드라이버 정보가 없습니다.');
        }
        if (empty($database->host)) {
            throw new InvalidArgumentException('데이터베이스 호스트 정보가 없습니다.');
        }
        if (empty($database->username)) {
            throw new InvalidArgumentException('데이터베이스 유저 정보가 없습니다.');
        }
        if (empty($database->password)) {
            throw new InvalidArgumentException('데이터베이스 패스워드 정보가 없습니다.');
        }
        if (empty($database->database)) {
            throw new InvalidArgumentException('사용 데이터베이스 정보가 없습니다.');
        }

        $Capsule = new QB;
        $Capsule->addConnection((array) $database);
        $Capsule->setAsGlobal();
        $Capsule->bootEloquent();
        $this->qb = $Capsule->getConnection();

        return $this->qb;
    }

    /**
     * 루트 에이전트에 명령 요청
     * @param string $command
     * @param array $params
     * @return mixed
     * @throws JsonException
     */
    protected function agent(string $command, array $params = []) : mixed
    {
        $this->getConfig();
        $agent = $this->config->agent;

        $socket = @stream_socket_client($agent->listen, $errno, $errstr, 3);
        if (!$socket) {
            // out()이 경고로 중단되지 않도록 초기화
            error_clear_last();
            throw new RuntimeException('에이전트에 연결할 수 없습니다. ' . $errstr);
        }
        stream_set_timeout($socket, 600);
        fwrite($socket, json_encode(['token' => $agent->token, 'command' => $command] + $params) . "\n");
        $response = json_decode((string) fgets($socket), true);
        fclose($socket);

        if (($response['status'] ?? '') !== 'success') {
            throw new RuntimeException($response['message'] ?? '에이전트 응답이 올바르지 않습니다.');
        }
        return $response['data'];
    }

    /**
     * 설정 반영, 실패 시 저장 전 데이터로 복원
     * @param string $table
     * @param int $id
     * @param object|null $before
     * @return array
     * @throws JsonException
     */
    protected function applyOrRevert(string $table, int $id, ?object $before) : array
    {
        try {
            return $this->agent('apply');
        } catch (RuntimeException $e) {
            if ($before) {
                $this->qb->table($table)->updateOrInsert(['id' => $id], (array) $before);
            } else {
                $this->qb->table($table)->delete($id);
            }
            throw $e;
        }
    }

    /**
     * @param array $array
     * @return void
     */
    protected function out(array $array) : void
    {
        // 에러가 있을 경우 에러 우선
        if (error_get_last()) {
            return;
        }

        header('Content-type: application/json');
        exit(json_encode(
            $array,
            JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
        ));
    }

}