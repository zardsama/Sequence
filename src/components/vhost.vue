<template>
    <section class="section">
        <div class="heading">
            <div>
                <span class="subtitle">Web service</span>
                <h2>웹 서비스</h2>
            </div>
            <div class="actions">
                <span class="button ok"><input type="button" value="생성" @click="open(0)"></span>
            </div>
        </div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>이름</th>
                    <th>상태</th>
                    <th>HTTPS</th>
                    <th>도메인</th>
                    <th>계정</th>
                    <th>문서 루트</th>
                    <th>프로필</th>
                    <th>설명</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in list" :key="row.id" class="link" @click="open(row.id)">
                    <td>{{ row.name }}</td>
                    <td><span :class="['badge', { on: row.enabled }]">{{ row.enabled ? '사용' : '중지' }}</span></td>
                    <td>
                        <span v-if="row.ssl" :class="['badge', { on: row.ssl_ready }]">
                            {{ row.ssl_ready ? '적용' : '발급 대기' }}
                        </span>
                    </td>
                    <td>{{ row.domains }}</td>
                    <td>{{ row.account || '-' }}</td>
                    <td>{{ row.docroot }}</td>
                    <td>{{ row.profile }} ({{ row.php }})</td>
                    <td class="description">{{ row.description }}</td>
                    <td class="control">
                        <span class="button">
                            <a
                                :href="(row.ssl_ready ? 'https://' : 'http://') + row.domains.split(' ')[0]"
                                target="_blank"
                                @click.stop
                            >접속</a>
                        </span>
                    </td>
                </tr>
                <tr v-if="!list.length">
                    <td colspan="9" class="empty">등록된 웹 서비스가 없습니다.</td>
                </tr>
            </tbody>
        </table>
    </section>

    <div v-if="item" class="dialog">
        <form class="inner" @submit.prevent="save">
            <h2>
                {{ item.id ? '웹 서비스 편집' : '웹 서비스 생성' }}
                <button type="button" class="close" aria-label="Close" @click="item = null"></button>
            </h2>
            <div class="table">
                <dl>
                    <dt>이름</dt>
                    <dd><input v-model="item.name" type="text" class="form_input" placeholder="영문 소문자, 숫자, -, _"></dd>
                    <dt>설명</dt>
                    <dd><input v-model="item.description" type="text" class="form_input"></dd>
                    <dt>상태</dt>
                    <dd>
                        <label><input v-model="item.enabled" type="checkbox" :true-value="1" :false-value="0"> 사용</label>
                    </dd>
                    <template v-if="users.length">
                        <dt>계정</dt>
                        <dd>
                            <select v-model="item.account" class="form_input">
                                <option value="">선택</option>
                                <option v-for="user in users" :key="user.name" :value="user.name">
                                    {{ user.name }} ({{ user.home }})
                                </option>
                            </select>
                        </dd>
                    </template>
                    <dt>도메인</dt>
                    <dd>
                        <textarea
                            v-model="item.domains"
                            class="form_input"
                            rows="2"
                            placeholder="example.com www.example.com"
                        ></textarea>
                        <span
                            class="tooltip"
                            @mouseenter="$root.showTooltip('첫 번째 도메인은 ServerName, 나머지는 ServerAlias', $event)"
                            @mousemove="$root.moveTooltip($event)"
                            @mouseleave="$root.hideTooltip()"
                        >?</span>
                    </dd>
                    <dt>문서 루트</dt>
                    <dd class="browse">
                        <input
                            v-model="item.docroot"
                            type="text"
                            class="form_input"
                            :placeholder="users.length ? '계정 홈 기준 상대 경로' : 'web_root 기준 상대 경로'"
                        >
                        <span class="button"><input type="button" value="찾아보기" @click="browse(item.docroot)"></span>
                        <div v-if="dirs" class="dirs">
                            <div class="path">
                                <span @click="browse('')">{{ users.length ? '~' : 'web_root' }}</span>
                                <template v-for="(name, i) in item.docroot.split('/').filter(Boolean)" :key="i">
                                    <em>/</em>
                                    <span
                                        @click="browse(item.docroot.split('/').slice(0, i + 1).join('/'))"
                                    >{{ name }}</span>
                                </template>
                                <button type="button" class="close" aria-label="Close" @click="dirs = null"></button>
                            </div>
                            <ul>
                                <li
                                    v-if="item.docroot"
                                    class="up"
                                    @click="browse(item.docroot.split('/').slice(0, -1).join('/'))"
                                >상위 폴더</li>
                                <li
                                    v-for="dir in dirs"
                                    :key="dir"
                                    @click="browse((item.docroot ? item.docroot + '/' : '') + dir)"
                                >{{ dir }}</li>
                                <li v-if="!dirs.length" class="none">하위 폴더가 없습니다.</li>
                            </ul>
                            <div class="mkdir">
                                <input
                                    v-model="folder"
                                    type="text"
                                    class="form_input"
                                    placeholder="새 폴더 이름"
                                    @keydown.enter.prevent="mkdir"
                                >
                                <span class="button"><input type="button" value="새 폴더" @click="mkdir"></span>
                            </div>
                        </div>
                    </dd>
                    <dt>프로필</dt>
                    <dd>
                        <select v-model="item.profile_id" class="form_input">
                            <option value="">선택</option>
                            <option v-for="profile in profiles" :key="profile.id" :value="profile.id">
                                {{ profile.name }} ({{ profile.php }})
                            </option>
                        </select>
                    </dd>
                    <dt>HTTPS</dt>
                    <dd>
                        <select v-model="item.ssl" class="form_input">
                            <option :value="0">사용 안 함</option>
                            <option :value="1" :disabled="!certbot && item.ssl !== 1">Let's Encrypt 인증서 발급</option>
                            <option :value="2">인증서 직접 지정</option>
                        </select>
                        <div v-if="item.ssl === 1 && item.ssl_ready" class="badge on">발급됨</div>
                    </dd>
                    <template v-if="item.ssl === 2">
                        <dt>인증서 복사</dt>
                        <dd>
                            <select class="form_input" @change="copy($event.target.value); $event.target.value = ''">
                                <option value="">다른 웹 서비스에서 복사</option>
                                <template v-for="row in list" :key="row.id">
                                    <option v-if="row.ssl == 2 && row.id !== item.id" :value="row.id">
                                        {{ row.name }} ({{ row.domains }})
                                    </option>
                                </template>
                            </select>
                        </dd>
                        <dt>인증서 파일</dt>
                        <dd>
                            <input type="file" class="form_input" @change="upload('ssl_cert', $event)">
                            <span :class="['badge', { on: item.ssl_cert }]">{{ item.ssl_cert ? '등록됨' : '없음' }}</span>
                        </dd>
                        <dt>개인 키 파일</dt>
                        <dd>
                            <input type="file" class="form_input" @change="upload('ssl_key', $event)">
                            <span :class="['badge', { on: item.ssl_key }]">{{ item.ssl_key ? '등록됨' : '없음' }}</span>
                        </dd>
                        <dt>체인 파일 (선택)</dt>
                        <dd>
                            <input type="file" class="form_input" @change="upload('ssl_chain', $event)">
                            <span :class="['badge', { on: item.ssl_chain }]">{{ item.ssl_chain ? '등록됨' : '없음' }}</span>
                        </dd>
                    </template>
                    <dt>연결 시간 제한(초)</dt>
                    <dd><input v-model="item.connect_timeout" type="number" class="form_input"></dd>
                    <dt>전송 시간 제한(초)</dt>
                    <dd><input v-model="item.send_timeout" type="number" class="form_input"></dd>
                    <dt>읽기 시간 제한(초)</dt>
                    <dd><input v-model="item.read_timeout" type="number" class="form_input"></dd>
                </dl>
            </div>
            <div class="buttons">
                <span class="button big ok"><input type="submit" value="저장"></span>
                <span v-if="item.id" class="button big"><input type="button" value="삭제" @click="remove"></span>
                <span v-else class="button big"><input type="button" value="취소" @click="item = null"></span>
            </div>
        </form>
    </div>
</template>

<style scoped>
/* 설명만 줄바꿈하고 나머지 열은 한 줄 유지 */
.data-table th,
.data-table td {
    white-space: nowrap;
}

.data-table .description {
    width: 100%;
    white-space: normal;
}

.data-table .control {
    text-align: right;
}

.button > a {
    display: inline-block;
    line-height: 1;
    text-align: center;
}

.browse {
    flex-wrap: wrap;
}

.browse > .form_input {
    flex: 1;
    width: auto;
}

.dirs {
    flex-basis: 100%;
    border: 1px solid var(--color-border-base);
    border-radius: 8px;
    overflow: hidden;
}

/* 경로 표시줄 */
.dirs > .path {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 4px;
    padding: 8px 40px 8px 14px;
    position: relative;
    background-color: var(--color-bg-accent-muted);
    border-bottom: 1px solid var(--color-border-base);
    font-size: .9em;
}

.dirs > .path > span {
    cursor: pointer;
}

.dirs > .path > span:hover {
    color: var(--color-theme);
    text-decoration: underline;
}

.dirs > .path > em {
    font-style: normal;
    color: var(--color-text-muted);
}

.dirs > .path > .close {
    position: absolute;
    top: 50%;
    right: 8px;
    width: 24px;
    height: 24px;
    padding: 0;
    border: 0;
    border-radius: 50%;
    background: transparent;
    transform: translateY(-50%);
    cursor: pointer;
}

.dirs > .path > .close::after {
    content: '×';
    color: var(--color-text-muted);
    font-size: 18px;
    line-height: 24px;
}

.dirs > .path > .close:hover {
    background-color: var(--color-bg-accent);
}

.dirs > ul {
    max-height: 200px;
    overflow-y: auto;
    list-style: none;
}

.dirs li {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 8px 14px;
    cursor: pointer;
}

.dirs li:hover {
    background-color: var(--color-bg-accent);
}

/* 폴더, 상위 폴더 아이콘 */
.dirs li::before {
    content: '';
    flex-shrink: 0;
    width: 16px;
    height: 16px;
    background-color: var(--color-theme);
    -webkit-mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M2 6a2 2 0 0 1 2-2h5l2 2h9a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2z'/%3E%3C/svg%3E") center / contain no-repeat;
    mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M2 6a2 2 0 0 1 2-2h5l2 2h9a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2z'/%3E%3C/svg%3E") center / contain no-repeat;
}

.dirs li.up {
    color: var(--color-text-muted);
}

.dirs li.up::before {
    background-color: var(--color-text-muted);
    -webkit-mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M9 4 3 10l6 6v-4h7a3 3 0 0 1 3 3v5h2v-5a5 5 0 0 0-5-5H9z'/%3E%3C/svg%3E");
    mask-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24'%3E%3Cpath d='M9 4 3 10l6 6v-4h7a3 3 0 0 1 3 3v5h2v-5a5 5 0 0 0-5-5H9z'/%3E%3C/svg%3E");
}

.none {
    color: var(--color-text-muted);
}

.dirs li.none {
    cursor: default;
}

.dirs li.none::before {
    display: none;
}

/* 새 폴더 입력줄 */
.dirs > .mkdir {
    display: flex;
    gap: 8px;
    padding: 8px 14px;
    border-top: 1px solid var(--color-border-base);
}

.dirs > .mkdir > .form_input {
    flex: 1;
    width: auto;
}
</style>

<script>
export default {
    data: function() {
        return {
            list: [],
            users: [],
            profiles: [],
            item: null,
            dirs: null,
            folder: '',
            certbot: false
        }
    },
    methods: {
        load: function() {
            api('/api/vhost/index').then((res) => {
                if (res.status === 'success') {
                    this.list = res.data;
                }
            });
        },
        open: function(id) {
            api('/api/vhost/get', 'GET', {id: id}).then((res) => {
                if (res.status === 'success') {
                    this.item = res.data;
                    this.dirs = null;
                }
            });
        },
        browse: function(path) {
            // 선택한 폴더를 문서 루트로 지정하고 하위 폴더 표시
            path = path.replace(/^\/+|\/+$/g, '');
            api('/api/vhost/dirs', 'GET', {account: this.item.account, path: path}).then((res) => {
                if (res.status === 'success') {
                    this.item.docroot = path;
                    this.dirs = res.data;
                }
            });
        },
        mkdir: function() {
            // 현재 위치에 폴더 생성 후 해당 폴더를 문서 루트로 지정
            const params = {account: this.item.account, path: this.item.docroot, name: this.folder};
            api('/api/vhost/mkdir', 'POST', params).then((res) => {
                if (res.status === 'success') {
                    this.folder = '';
                    this.browse((this.item.docroot ? this.item.docroot + '/' : '') + res.data.name);
                }
            });
        },
        upload: function(key, event) {
            // 선택한 인증서 파일 내용을 저장값으로 지정
            const file = event.target.files[0];
            if (file) {
                file.text().then((text) => {
                    this.item[key] = text;
                });
            }
            event.target.value = '';
        },
        copy: function(id) {
            // 다른 웹 서비스의 직접 지정 인증서 복사
            api('/api/vhost/get', 'GET', {id: id}).then((res) => {
                if (res.status === 'success') {
                    this.item.ssl_cert = res.data.ssl_cert;
                    this.item.ssl_key = res.data.ssl_key;
                    this.item.ssl_chain = res.data.ssl_chain;
                    this.$root.toastMessage(res.data.name + ' 인증서를 복사했습니다.');
                }
            });
        },
        save: function() {
            api('/api/vhost/save', 'POST', this.item).then((res) => {
                if (res.status === 'success') {
                    this.done(res.data, '저장되었습니다.');
                }
            });
        },
        remove: function() {
            this.$root.alert({
                title: '삭제',
                message: this.item.name + ' 웹 서비스를 삭제하시겠습니까?',
                callback1: () => {
                    api('/api/vhost/remove', 'POST', {id: this.item.id}).then((res) => {
                        if (res.status === 'success') {
                            this.done(res.data, '삭제되었습니다.');
                        }
                    });
                }
            });
        },
        done: function(result, message) {
            this.item = null;
            this.load();
            if (result.warnings && result.warnings.length) {
                this.$root.alert({message: result.warnings.join('<br>')});
            } else {
                this.$root.toastMessage(message);
            }
        }
    },
    mounted: function() {
        this.load();
        api('/api/php/profiles').then((res) => {
            if (res.status === 'success') {
                this.profiles = res.data;
            }
        });
        api('/api/vhost/users', 'GET', null, true).then((res) => {
            if (res.status === 'success') {
                this.users = res.data;
            }
        });
        // 에이전트 설정에 certbot 명령이 있어야 HTTPS 사용 가능
        api('/api/system/status', 'GET', null, true).then((res) => {
            if (res.status === 'success') {
                this.certbot = !!res.data.agent?.server.certbot;
            }
        });
    }
}
</script>