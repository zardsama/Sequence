# Sequence
![PHP 8.5](https://img.shields.io/badge/v8.5-%23777BB4?logo=php&label=PHP&color=%23777BB4)
![Vue.js 3.5](https://img.shields.io/badge/v3.5-%234FC08D?logo=Vue.js&label=Vue.js)
![Apache 2.4](https://img.shields.io/badge/v2.4-%23D22128?logo=apache&label=Apache&color=%23D22128)
![Platform](https://img.shields.io/badge/platform-Linux%20%7C%20Windows-lightgrey)

Apache 가상 호스트와 PHP 다중 버전을 웹에서 관리하는 도구

## 소개
Sequence 는 한 대의 서버에서 여러 웹 서비스를 운영할 때 반복되는 작업을 웹 화면에서 처리하도록 만든 관리 도구입니다.
vhost 설정 작성, PHP 버전별 FPM pool 구성, 인증서 발급, Apache 재시작까지 한 번에 적용하며,
설정 파일에 오류가 있으면 자동으로 이전 상태로 되돌립니다.

- Rocky Linux + Remi 다중 PHP 환경을 기준으로 설계
- 개발 편의를 위해 Windows (mod_fcgid) 환경도 지원

## 주요 기능
| 메뉴 | 내용 |
| --- | --- |
| **PHP 프로필** | 설치된 PHP 버전 자동 검색 및 등록, 프로필별 확장 모듈 / FPM / php.ini 설정 |
| **웹 서비스** | 계정, 도메인, 문서 루트, PHP 프로필을 연결한 vhost 생성 및 관리 |
| **SSL** | Let's Encrypt 자동 발급 또는 보유 인증서 경로 지정 |
| **설정** | 에이전트 설정 확인, 설정 경로 및 생성 파일 존재 여부 점검, 전체 재적용 |
| **관리자** | 관리 화면 로그인 계정 관리 (최초 접속 시 관리자 생성) |

## 화면
| 개요 | 웹 서비스 |
| --- | --- |
| ![개요](docs/sample_summary.png) | ![웹 서비스](docs/sample_web_service.png) |
| **PHP 프로필** | **설정** |
| ![PHP 프로필](docs/sample_php_profile.png) | ![설정](docs/sample_settings.png) |

## 구조
웹 UI 는 Apache 사용자 권한으로 동작하고, 실제 시스템 변경은 root 권한의 에이전트가 정해진 명령만 수행합니다.

```
웹 UI (Apache 사용자) ── 소켓 + 토큰 ──> 루트 에이전트 (agent.php)
                                         ├ vhost conf / 프로필 파일 생성
                                         ├ 구문 검사 실패 시 이전 파일로 복원
                                         └ php-fpm reload, Apache graceful
```

| 구분 | Windows (개발) | Linux (Rocky + Remi) |
| --- | --- | --- |
| PHP 연동 | mod_fcgid + php-cgi.exe | 버전별 php-fpm + 계정/프로필별 pool |
| 프로필 파일 | `profile_dir/sequence-{프로필ID}/php.ini` (PHPRC) | `fpm_pool_dir/sequence-{계정}-{프로필ID}.conf` |
| 확장 | 프로필에서 자유롭게 on/off | 전역 로드되지 않은 확장만 추가 로드 (opcache, xdebug 등 zend 확장 제외) |
| 에이전트 통신 | `tcp://127.0.0.1:9701` + 토큰 | `unix:///run/sequence/agent.sock` + 토큰 |
| 계정 | 없음 (web_root 기준 문서 루트) | min_uid 이상 시스템 계정 (홈 기준 문서 루트) |

## 요구 사항
- PHP 8.5 이상 (관리 도구 자체 실행용, `pdo` / `json` 확장)
- Apache 2.4
- MySQL 또는 MariaDB
- Composer
- certbot (Linux, SSL 자동 발급 시)

## 설치
1. 의존성 설치
   ```
   composer install
   ```
2. OS에 맞는 `init/config.sample.{windows,linux}.json` 을 `init/config.json` 으로 복사 (git 추적 제외)
3. 데이터베이스 생성 후 `database` 항목 입력 (테이블은 최초 접속 시 `init/schema.sql` 로 자동 생성)
4. `agent.token` 에 임의의 긴 문자열 입력
5. `apache_conf_dir` 디렉터리 생성
   ```
   mkdir -p /etc/httpd/conf.d/sequence
   ```
   Apache 설정(httpd.conf 등)에 같은 경로를 절대경로로 포함
   ```
   IncludeOptional /etc/httpd/conf.d/sequence/sequence-*.conf
   ```
   > Apache 2.4.30 미만은 디렉터리가 없으면 `IncludeOptional` 도 오류가 발생합니다.
6. 관리 도구 자체의 vhost 는 Sequence 관리 대상에서 제외하고 별도로 구성 (`DocumentRoot` 는 `public` 디렉터리)
7. 에이전트 실행 후 웹에 접속하면 최초 관리자 생성 화면 표시

### Windows
관리자 권한 콘솔에서 실행
```
php agent.php [설정파일 경로]
```

### Linux
에이전트가 설정의 명령을 root 로 실행하므로, 웹 사용자는 설정을 읽기만 할 수 있도록 권한을 지정합니다.
```
chown -R root:root .
chown root:apache init/config.json
chmod 640 init/config.json
sed "s#/var/www/sequence#$PWD#" init/sequence-agent.service > /etc/systemd/system/sequence-agent.service
systemctl enable --now sequence-agent
```
- 에이전트가 프로젝트의 PHP 코드(`src`, `vendor`)를 root 로 실행하므로, 프로젝트 디렉터리는 root 소유로 두고 웹 사용자가 쓸 수 없도록 지정
- 위 명령은 프로젝트 디렉터리에서 실행하며, 유닛 파일의 `ExecStart` 경로는 현재 경로로 치환되어 복사
- `ExecStart` 의 PHP 는 8.5 이상, `pdo_mysql` 확장 필요. Remi 를 SCL(`php85-php-*`)로만 설치했다면 `/usr/bin/php` 가 없으므로 `/opt/remi/php85/root/usr/bin/php` 로 수정
  ```
  dnf install php85-php-cli php85-php-mysqlnd
  ```
- 에이전트 설정의 `agent.listen` 은 `unix:///run/sequence/agent.sock`, `agent.socket_group` 은 `apache` 로 지정
- 계정 홈은 Apache 가 접근할 수 있도록 `chmod 711`
- 인증서 갱신은 certbot 타이머 사용, 발급 명령의 `--deploy-hook` 으로 갱신 후 Apache 재시작
  ```
  systemctl enable --now certbot-renew.timer
  ```

#### SELinux
Rocky 기본값(enforcing)에서는 아래 설정이 필요합니다. 차단 여부는 `ausearch -m avc -ts recent` 로 확인합니다.
- DB 를 `127.0.0.1`(TCP)로 접속하는 경우
  ```
  setsebool -P httpd_can_network_connect_db 1
  ```
- 계정 홈의 문서 루트를 Apache, php-fpm 이 읽고 쓸 수 있도록 지정 (경로는 환경에 맞게 변경)
  ```
  setsebool -P httpd_enable_homedirs 1
  semanage fcontext -a -t httpd_sys_rw_content_t "/home/[^/]+/www(/.*)?"
  restorecon -R /home
  ```
- 관리 화면(httpd)이 에이전트 소켓에 연결할 수 없으면 차단 로그로 정책 모듈 생성
  ```
  ausearch -m avc -c php-fpm --raw | audit2allow -M sequence-agent
  semodule -i sequence-agent.pp
  ```

## 설정 (`server`)
경로는 `/` 로 구분하며 `{path}` 는 PHP 설치 경로, `{name}` 은 그 폴더명(PHP 경로 항목) 또는 vhost 이름(로그, 인증서 항목)

<details>
<summary><b>Apache</b></summary>

| 항목 | 설명 | Linux 예시 |
| --- | --- | --- |
| apache_conf_dir | vhost conf 생성 경로 (`sequence-{이름}.conf` 파일만 관리) | `/etc/httpd/conf.d/sequence` |
| apache_test | 구문 검사 명령 | `/usr/sbin/httpd -t` |
| apache_reload | 재시작 명령 | `/usr/sbin/apachectl graceful` |
| apache_user | FPM 소켓 소유자 | `apache` |
| access_log, error_log | 로그 경로 | `/var/log/httpd/{name}-access.log` |
| web_root | Windows 문서 루트 기준 경로 | - |
| min_uid | 선택 가능한 최소 UID | `1000` |

</details>

<details>
<summary><b>PHP / FPM</b></summary>

| 항목 | 설명 | Linux 예시 |
| --- | --- | --- |
| php_scan | PHP 검색 경로 (glob) | `["/opt/remi/php*"]` |
| php_bin | PHP CLI | `{path}/root/usr/bin/php` |
| php_cgi | Windows php-cgi | - |
| profile_dir | Windows 프로필 php.ini 경로 | - |
| fpm_bin | php-fpm (설정 검사용) | `{path}/root/usr/sbin/php-fpm` |
| fpm_pool_dir | pool 생성 경로 | `/etc/opt/remi/{name}/php-fpm.d` |
| fpm_socket | pool 소켓 (`{pool}` 치환) | `/var/opt/remi/{name}/run/php-fpm/{pool}.sock` |
| fpm_reload | FPM 재시작 명령 | `systemctl reload-or-restart {name}-php-fpm` |

</details>

<details>
<summary><b>SSL</b></summary>

| 항목 | 설명 | Linux 예시 |
| --- | --- | --- |
| acme_webroot | ACME 인증 공용 디렉터리 (모든 vhost 에 Alias) | `/var/www/acme` |
| ssl_email | Let's Encrypt 계정 이메일 | |
| certbot | 발급 명령 (비우면 SSL 사용 불가) | `certbot certonly --webroot -w {webroot} {domains} --cert-name {name} -n --agree-tos -m {email} --deploy-hook "systemctl reload httpd"` |
| certbot_delete | 웹 서비스 삭제 시 인증서 삭제 명령 (비우면 삭제 안 함) | `certbot delete --cert-name {name} -n` |
| cert_dir | 인증서 경로 | `/etc/letsencrypt/live/{name}` |

</details>

## 레거시 PHP (Docker / LXC)
Remi 에서 제공하지 않는 구버전(5.3 이하 등)은 컨테이너에서 php-fpm 을 실행하고, Remi 와 같은 경로 구조로 연결하면 코드나 설정 변경 없이 사용할 수 있습니다.
아래는 컨테이너 이름을 `php53` 으로 둔 예시이며, 이름은 `php_scan` 패턴(`php*`)과 맞아야 합니다.

| Sequence 동작 | 설정 | 컨테이너 연결 |
| --- | --- | --- |
| 버전 검색 / 정보 조회 | php_scan, php_bin | `/opt/remi/php53/root/usr/bin/php` 래퍼 |
| 설정 검사 | fpm_bin | `/opt/remi/php53/root/usr/sbin/php-fpm` 래퍼 |
| pool 파일 생성 | fpm_pool_dir | `/etc/opt/remi/php53/php-fpm.d` 같은 경로로 마운트 |
| 소켓 연결 | fpm_socket | `/var/opt/remi/php53/run/php-fpm` 같은 경로로 마운트 |
| 재시작 | fpm_reload | `php53-php-fpm` systemd 유닛 |

### 공통 준비
1. 호스트 디렉터리 생성
   ```
   mkdir -p /opt/remi/php53/root/usr/bin /opt/remi/php53/root/usr/sbin
   mkdir -p /etc/opt/remi/php53/php-fpm.d /var/opt/remi/php53/run/php-fpm
   ```
2. 컨테이너 안 php-fpm.conf 에 pool 경로 포함
   ```
   include=/etc/opt/remi/php53/php-fpm.d/*.conf
   ```
3. 컨테이너에 아래 경로를 호스트와 같은 경로로 마운트
   - `/etc/passwd`, `/etc/group` (읽기 전용) : pool 의 `user = 계정`, `listen.owner = apache` 를 호스트와 같은 UID 로 사용
   - `/home` : Apache 가 전달하는 스크립트 경로와 문서 루트 일치
   - `/etc/opt/remi/php53/php-fpm.d`, `/var/opt/remi/php53/run/php-fpm`
4. FPM 마스터는 컨테이너 안에서 root 로 실행 (pool 별 계정 전환)

### Docker
래퍼 스크립트 (`chmod +x`)

`/opt/remi/php53/root/usr/bin/php`
```
#!/bin/sh
exec docker exec -i php53 php "$@"
```
`/opt/remi/php53/root/usr/sbin/php-fpm`
```
#!/bin/sh
exec docker exec php53 php-fpm "$@"
```
`/etc/systemd/system/php53-php-fpm.service`
```
[Unit]
After=docker.service
Requires=docker.service

[Service]
ExecStartPre=-/usr/bin/docker rm -f php53
ExecStart=/usr/bin/docker run --rm --name php53 \
  -v /etc/passwd:/etc/passwd:ro -v /etc/group:/etc/group:ro \
  -v /home:/home \
  -v /etc/opt/remi/php53/php-fpm.d:/etc/opt/remi/php53/php-fpm.d:ro \
  -v /var/opt/remi/php53/run/php-fpm:/var/opt/remi/php53/run/php-fpm \
  php53-fpm-image
ExecReload=/usr/bin/docker kill -s USR2 php53
ExecStop=/usr/bin/docker stop php53

[Install]
WantedBy=multi-user.target
```

### LXC
컨테이너 설정에 마운트 추가 (unprivileged 컨테이너는 UID 가 매핑되므로 idmap 을 맞추거나 privileged 로 운영)
```
lxc.mount.entry = /etc/passwd etc/passwd none bind,ro 0 0
lxc.mount.entry = /etc/group etc/group none bind,ro 0 0
lxc.mount.entry = /home home none bind 0 0
lxc.mount.entry = /etc/opt/remi/php53/php-fpm.d etc/opt/remi/php53/php-fpm.d none bind,ro,create=dir 0 0
lxc.mount.entry = /var/opt/remi/php53/run/php-fpm var/opt/remi/php53/run/php-fpm none bind,create=dir 0 0
```
래퍼 스크립트 (`chmod +x`)

`/opt/remi/php53/root/usr/bin/php`
```
#!/bin/sh
exec lxc-attach -n php53 -- php "$@"
```
`/opt/remi/php53/root/usr/sbin/php-fpm`
```
#!/bin/sh
exec lxc-attach -n php53 -- php-fpm "$@"
```
`/etc/systemd/system/php53-php-fpm.service`
```
[Service]
ExecStart=/usr/bin/lxc-start -n php53 -F
ExecReload=/usr/bin/lxc-attach -n php53 -- service php-fpm reload
ExecStop=/usr/bin/lxc-stop -n php53

[Install]
WantedBy=multi-user.target
```

### 적용
```
systemctl daemon-reload
systemctl enable --now php53-php-fpm
```
이후 PHP 프로필 메뉴에서 검색하면 `PHP 5.3` 으로 표시되며 Remi 버전과 같이 등록해 사용합니다.

- 확장 목록은 호스트에서 `extension_dir` 를 찾으므로 비어 있게 되며, 프로필에서 확장 선택이 필요하면 컨테이너의 `extension_dir` 를 호스트의 같은 경로로 복사
- 컨테이너가 중지되어 있으면 검색과 설정 검사가 실패하므로 유닛을 enable 상태로 유지
- SELinux 사용 시 Docker 볼륨에 `:z` 옵션 추가 및 httpd 의 소켓 접근 허용 확인
- 구버전 PHP 와 이미지 OS 는 보안 패치가 종료된 상태이므로 외부 노출 서비스는 주의

## 디렉터리 구성
```
├ agent.php               루트 에이전트 진입점
├ public/                 웹 문서 루트
│  └ index.php, router.php  웹 진입점 및 API 라우팅
├ init/
│  ├ config.sample.*.json  설정 예시 (windows, linux)
│  ├ schema.sql           DB 스키마 (admins, php_versions, profiles, vhosts)
│  └ sequence-agent.service  systemd 유닛
└ src/
   ├ components/          Vue 화면 (vhost, php, setting, admin, login)
   └ controller/          API 컨트롤러
      └ Agent/            에이전트 서버 및 플랫폼별(Linux, Windows) 처리
```

## 보안 참고
- 에이전트는 설정에 정의된 명령만 실행하며, 토큰이 일치하는 요청만 처리합니다.
- Linux 에서는 `init/config.json` 을 root 소유 `640` (그룹 apache) 으로 두어 웹 사용자가 명령을 바꿀 수 없도록 합니다.
- 로그인 5회 실패 시 계정이 잠기며 최고관리자가 관리자 메뉴에서 해제합니다. 최고관리자가 잠긴 경우 DB 에서 직접 해제합니다.
  ```
  UPDATE admins SET fail_count = 0 WHERE username = '아이디';
  ```
- 관리 도구는 외부에 노출하지 않거나 접근 IP 를 제한해 운영하는 것을 권장합니다.