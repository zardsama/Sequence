<template>
    <section class="section">
        <div class="heading">
            <div>
                <span class="subtitle">PHP profile</span>
                <h2>PHP 프로필</h2>
            </div>
            <div class="actions">
                <span class="button ok"><input type="button" value="생성" @click="open(0)"></span>
            </div>
        </div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>이름</th>
                    <th>PHP</th>
                    <th>설명</th>
                    <th>사용 웹 서비스</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in profiles" :key="row.id" class="link" @click="open(row.id)">
                    <td>{{ row.name }}</td>
                    <td>{{ row.php }} ({{ row.version }})</td>
                    <td class="description">{{ row.description }}</td>
                    <td>{{ row.vhosts }}</td>
                </tr>
                <tr v-if="!profiles.length">
                    <td colspan="4" class="empty">등록된 프로필이 없습니다.</td>
                </tr>
            </tbody>
        </table>
    </section>

    <section class="section">
        <div class="heading">
            <div>
                <span class="subtitle">PHP version</span>
                <h2>PHP 버전</h2>
            </div>
            <div class="actions">
                <span class="button"><input type="button" value="설치된 PHP 검색" @click="scan"></span>
            </div>
        </div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>이름</th>
                    <th>버전</th>
                    <th>경로</th>
                    <th>확장</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in versions" :key="row.id">
                    <td>{{ row.name }}</td>
                    <td>{{ row.version }}</td>
                    <td>{{ row.path }}</td>
                    <td>{{ row.extensions.length }}개</td>
                    <td class="control">
                        <a class="badge on" @click="register(row)">갱신</a>
                        <a class="badge" @click="removeVersion(row)">삭제</a>
                    </td>
                </tr>
                <tr v-for="row in found" :key="row.path">
                    <td>{{ row.name }}</td>
                    <td>{{ row.version }}</td>
                    <td>{{ row.path }}</td>
                    <td>{{ row.extensions.length }}개</td>
                    <td class="control">
                        <a class="badge on" @click="register(row)">등록</a>
                    </td>
                </tr>
                <tr v-if="!versions.length && !found.length">
                    <td colspan="5" class="empty">등록된 PHP 버전이 없습니다. 설치된 PHP를 검색해 등록하세요.</td>
                </tr>
            </tbody>
        </table>
    </section>

    <div v-if="item" class="dialog">
        <form class="inner wide" @submit.prevent="save">
            <h2>
                {{ item.id ? 'PHP 프로필 편집' : 'PHP 프로필 생성' }}
                <button type="button" class="close" aria-label="Close" @click="item = null"></button>
            </h2>
            <nav class="tabs">
                <a v-for="(label, key) in tabs" :key="key" :class="{ active: tab === key }" @click="tab = key">
                    {{ label }}
                </a>
            </nav>

            <div v-show="tab === 'setting'" class="table">
                <dl>
                    <dt>프로필 이름</dt>
                    <dd><input v-model="item.name" type="text" class="form_input"></dd>
                    <dt>설명</dt>
                    <dd><input v-model="item.description" type="text" class="form_input"></dd>
                    <dt>PHP 버전</dt>
                    <dd>
                        <select v-model="item.php_version_id" class="form_input">
                            <option value="">선택</option>
                            <option v-for="row in versions" :key="row.id" :value="row.id">
                                {{ row.name }} ({{ row.version }})
                            </option>
                        </select>
                    </dd>
                    <dt>옵션</dt>
                    <dd>
                        <label>
                            <input v-model="item.opcache" type="checkbox" :true-value="1" :false-value="0">
                            PHP 캐시 활성화
                        </label>
                        <label>
                            <input v-model="item.display_errors" type="checkbox" :true-value="1" :false-value="0">
                            display_errors
                        </label>
                    </dd>
                    <dt>open_basedir</dt>
                    <dd><input v-model="item.open_basedir" type="text" class="form_input" placeholder="비우면 기본 설정"></dd>
                </dl>
            </div>

            <div v-show="tab === 'extension'">
                <table v-if="version" class="data-table">
                    <tbody>
                        <tr v-for="ext in version.extensions" :key="ext">
                            <td>
                                <label>
                                    <input
                                        v-model="item.extensions"
                                        type="checkbox"
                                        :value="ext"
                                        :disabled="isForced(ext)"
                                    > {{ ext }}
                                </label>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <p v-else class="empty">PHP 버전을 먼저 선택하세요.</p>
            </div>

            <div v-show="tab === 'fpm'" class="table">
                <p v-if="os === 'Windows'" class="hint">윈도우는 pm.max_children, pm.max_requests만 mod_fcgid 설정으로 적용됩니다.</p>
                <dl>
                    <dt>pm</dt>
                    <dd>
                        <select v-model="item.fpm['pm']" class="form_input">
                            <option value="dynamic">dynamic</option>
                            <option value="static">static</option>
                            <option value="ondemand">ondemand</option>
                        </select>
                    </dd>
                    <template v-for="(value, key) in item.fpm" :key="key">
                        <template v-if="key !== 'pm'">
                            <dt>{{ key }}</dt>
                            <dd><input v-model="item.fpm[key]" type="number" class="form_input"></dd>
                        </template>
                    </template>
                </dl>
            </div>

            <div v-show="tab === 'core'" class="table">
                <dl>
                    <template v-for="(row, index) in ini" :key="index">
                        <dt><input v-model="row.key" type="text" class="form_input" placeholder="항목"></dt>
                        <dd>
                            <input v-model="row.value" type="text" class="form_input" placeholder="값">
                            <a class="badge" @click="ini.splice(index, 1)">삭제</a>
                        </dd>
                    </template>
                </dl>
                <a class="badge on" @click="ini.push({key: '', value: ''})">+ 항목 추가</a>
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

.table > dl {
    grid-template-columns: 200px 1fr;
}

.table > dl > dt .form_input {
    font-weight: 400;
}

.hint, .empty {
    margin-bottom: 12px;
    color: var(--color-text-muted);
}
</style>

<script>
export default {
    data: function() {
        return {
            os: '',
            profiles: [],
            versions: [],
            found: [],
            item: null,
            ini: [],
            tab: 'setting',
            tabs: {
                setting: '설정',
                extension: '확장',
                fpm: 'FPM',
                core: '코어'
            }
        }
    },
    computed: {
        version: function() {
            return this.item && this.versions.find(row => row.id == this.item.php_version_id);
        }
    },
    methods: {
        load: function() {
            api('/api/php/profiles').then((res) => {
                if (res.status === 'success') {
                    this.profiles = res.data;
                }
            });
            api('/api/php/versions').then((res) => {
                if (res.status === 'success') {
                    this.os = res.data.os;
                    this.versions = res.data.versions;
                    this.versions.forEach((row) => {
                        row.extensions = JSON.parse(row.extensions);
                        row.loaded = JSON.parse(row.loaded);
                    });
                }
            });
        },
        scan: function() {
            api('/api/php/scan').then((res) => {
                if (res.status === 'success') {
                    // 등록된 버전 정보가 갱신되므로 목록 재조회
                    this.load();
                    // 이미 등록된 버전은 제외
                    this.found = res.data.filter(row => !row.registered);
                    if (!this.found.length) {
                        this.$root.alert({
                            message: res.data.length
                                ? '새로 찾은 PHP가 없습니다. 모두 등록되어 있습니다.'
                                : 'php_scan 경로에서 찾은 PHP가 없습니다.'
                        });
                    } else {
                        this.$root.toastMessage('PHP 버전 목록에서 사용할 버전을 등록하세요.');
                    }
                }
            });
        },
        register: function(row) {
            api('/api/php/register', 'POST', {path: row.path}).then((res) => {
                if (res.status === 'success') {
                    this.found = this.found.filter(found => found.path !== row.path);
                    this.load();
                    this.$root.toastMessage(row.name + (row.id ? ' 확장 목록을 갱신했습니다.' : ' 등록되었습니다.'));
                }
            });
        },
        removeVersion: function(row) {
            this.$root.alert({
                title: '삭제',
                message: row.name + ' (' + row.path + ') 를 삭제하시겠습니까?',
                callback1: () => {
                    api('/api/php/removeVersion', 'POST', {id: row.id}).then((res) => {
                        if (res.status === 'success') {
                            this.load();
                        }
                    });
                }
            });
        },
        open: function(id) {
            // 프로필은 등록된 PHP 버전이 있어야 생성 가능
            if (!id && !this.versions.length) {
                this.$root.alert({
                    title: 'PHP 버전 없음',
                    message: '프로필을 만들려면 PHP 버전을 먼저 등록해야 합니다.<br>설치된 PHP를 검색할까요?',
                    callback1: this.scan
                });
                return;
            }
            api('/api/php/profile', 'GET', {id: id}).then((res) => {
                if (res.status === 'success') {
                    this.tab = 'setting';
                    this.item = res.data;
                    this.ini = Object.entries(res.data.ini).map(([key, value]) => ({key: key, value: value}));
                }
            });
        },
        // 리눅스는 전역 로드된 확장을 끌 수 없음
        isForced: function(ext) {
            return this.os === 'Linux' && this.version.loaded.includes(ext);
        },
        save: function() {
            const ini = {};
            this.ini.forEach((row) => {
                if (row.key.trim()) {
                    ini[row.key.trim()] = row.value;
                }
            });
            api('/api/php/saveProfile', 'POST', {...this.item, ini: ini}).then((res) => {
                if (res.status === 'success') {
                    this.done(res.data, '저장되었습니다.');
                }
            });
        },
        remove: function() {
            this.$root.alert({
                title: '삭제',
                message: this.item.name + ' 프로필을 삭제하시겠습니까?',
                callback1: () => {
                    api('/api/php/removeProfile', 'POST', {id: this.item.id}).then((res) => {
                        if (res.status === 'success') {
                            this.done({}, '삭제되었습니다.');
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
    }
}
</script>