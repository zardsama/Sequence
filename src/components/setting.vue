<template>
    <section class="section">
        <div class="heading">
            <div>
                <span class="subtitle">Setting</span>
                <h2>설정</h2>
            </div>
            <div class="actions">
                <span class="button"><input type="button" value="설정파일 다시 읽기" @click="reload"></span>
                <span class="button"><input type="button" value="경로 확인" @click="check"></span>
                <span class="button ok"><input type="button" value="웹 서비스 전체 반영" @click="apply"></span>
            </div>
        </div>
        <p class="hint">에이전트 설정파일(server 항목) 기준이며, 변경은 설정파일 수정 후 '설정파일 다시 읽기'를 눌러야 반영됩니다.</p>
        <table class="data-table">
            <tbody>
                <tr v-for="(value, key) in server" :key="key">
                    <th>{{ key }}</th>
                    <td>
                        {{ Array.isArray(value) ? value.join(', ') : value }}
                        <span v-if="key in dirs" :class="['badge', {on: dirs[key]}]">{{ dirs[key] ? '정상' : '없음' }}</span>
                    </td>
                </tr>
                <tr v-if="error">
                    <td class="empty">{{ error }}</td>
                </tr>
            </tbody>
        </table>
    </section>

    <section v-if="items" class="section">
        <div class="heading">
            <div>
                <span class="subtitle">Check</span>
                <h2>경로 확인</h2>
            </div>
            <p>PHP와 DB 기준 생성 대상 파일의 실제 상태</p>
        </div>
        <pre v-if="warnings.length" class="output">{{ warnings.join('\n') }}</pre>
        <table class="data-table">
            <thead>
                <tr>
                    <th>구분</th>
                    <th>이름</th>
                    <th>경로</th>
                    <th>상태</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in items" :key="row.type + row.path">
                    <td>{{ types[row.type] }}</td>
                    <td>{{ row.name }}</td>
                    <td>{{ row.path }}</td>
                    <td>
                        <span v-if="!row.exists" class="badge">없음</span>
                        <span v-else-if="row.type === 'file' && !row.synced" class="badge">내용 다름</span>
                        <span v-else class="badge on">정상</span>
                    </td>
                </tr>
            </tbody>
        </table>
    </section>
</template>

<style scoped>
.hint {
    margin-bottom: 12px;
    color: var(--color-text-muted);
}

.data-table th {
    width: 200px;
}
</style>

<script>
export default {
    data: function() {
        return {
            server: {},
            error: '',
            items: null,
            dirs: {},
            warnings: [],
            types: {
                php: 'PHP',
                file: '생성 파일'
            }
        }
    },
    methods: {
        check: function() {
            api('/api/system/check').then((res) => {
                if (res.status === 'success') {
                    const items = res.data.items;
                    // 설정 경로는 설정 테이블에 상태로 표시
                    this.dirs = Object.fromEntries(items
                        .filter((row) => row.type === 'dir')
                        .map((row) => [row.name, row.exists]));
                    this.items = items.filter((row) => row.type !== 'dir');
                    this.warnings = res.data.warnings;
                }
            });
        },
        reload: function() {
            api('/api/system/reload', 'POST').then((res) => {
                if (res.status === 'success') {
                    this.server = res.data.server;
                    this.error = '';
                    this.$root.toastMessage('에이전트 설정을 다시 읽었습니다.');
                    if (this.items) {
                        this.check();
                    }
                }
            });
        },
        apply: function() {
            api('/api/system/apply', 'POST').then((res) => {
                if (res.status === 'success') {
                    const warnings = res.data.warnings;
                    if (warnings.length) {
                        this.$root.alert({message: warnings.join('<br>')});
                    } else {
                        this.$root.toastMessage('변경된 파일 ' + res.data.changed + '개를 적용하였습니다.');
                    }
                    if (this.items) {
                        this.check();
                    }
                }
            });
        }
    },
    mounted: function() {
        api('/api/system/status').then((res) => {
            if (res.status === 'success') {
                this.server = res.data.agent ? res.data.agent.server : {};
                this.error = res.data.error;
            }
        });
    }
}
</script>