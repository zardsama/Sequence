<template>
    <section class="section">
        <div class="heading">
            <div>
                <span class="subtitle">Overview</span>
                <h2>개요</h2>
            </div>
            <p>웹 서비스와 에이전트 상태</p>
        </div>
        <div v-if="status" class="cards">
            <div>
                <span>웹 서비스 (사용/전체)</span>
                <strong>{{ status.enabled }} / {{ status.vhosts }}</strong>
            </div>
            <div>
                <span>PHP 프로필</span>
                <strong>{{ status.profiles }}</strong>
            </div>
            <div>
                <span>등록된 PHP 버전</span>
                <strong>{{ status.versions }}</strong>
            </div>
            <div>
                <span>에이전트</span>
                <strong v-if="status.agent">{{ status.agent.os }} / PHP {{ status.agent.php }}</strong>
                <strong v-else>연결 안 됨</strong>
            </div>
        </div>
    </section>

    <section v-if="status && status.agent" class="section">
        <div class="heading">
            <div>
                <span class="subtitle">Server</span>
                <h2>서버 자원</h2>
            </div>
        </div>
        <div class="cards">
            <div>
                <span>호스트</span>
                <strong>{{ status.agent.host }}</strong>
            </div>
            <div>
                <span>가동 시간</span>
                <strong>
                    {{ Math.floor(status.agent.system.uptime / 86400) }}일
                    {{ Math.floor(status.agent.system.uptime % 86400 / 3600) }}시간
                </strong>
            </div>
            <div>
                <span>디스크 (사용/전체)</span>
                <strong>
                    {{ gb(status.agent.disk.total - status.agent.disk.free) }} / {{ gb(status.agent.disk.total) }}
                </strong>
            </div>
            <div>
                <span>메모리 (사용/전체)</span>
                <strong>
                    {{ gb(status.agent.system.memory_total - status.agent.system.memory_free) }}
                    / {{ gb(status.agent.system.memory_total) }}
                </strong>
            </div>
            <div v-if="status.agent.load">
                <span>부하 (1/5/15분)</span>
                <strong>{{ status.agent.load.map((v) => v.toFixed(2)).join(' / ') }}</strong>
            </div>
        </div>
    </section>

    <section v-if="status" class="section">
        <div class="heading">
            <div>
                <span class="subtitle">PHP usage</span>
                <h2>프로필별 사용 현황</h2>
            </div>
        </div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>프로필</th>
                    <th>PHP</th>
                    <th>웹 서비스 (사용/전체)</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in status.usage" :key="row.name">
                    <td>{{ row.name }}</td>
                    <td>{{ row.php }} ({{ row.version }})</td>
                    <td>{{ row.enabled }} / {{ row.vhosts }}</td>
                </tr>
                <tr v-if="!status.usage.length">
                    <td colspan="3" class="empty">등록된 프로필이 없습니다.</td>
                </tr>
            </tbody>
        </table>
    </section>

    <section v-if="status" class="section">
        <div class="heading">
            <div>
                <span class="subtitle">Recent</span>
                <h2>최근 변경 웹 서비스</h2>
            </div>
        </div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>이름</th>
                    <th>상태</th>
                    <th>도메인</th>
                    <th>변경일시</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in status.recent" :key="row.name" class="link" @click="$router.push('/vhost')">
                    <td>{{ row.name }}</td>
                    <td><span :class="['badge', { on: row.enabled }]">{{ row.enabled ? '사용' : '중지' }}</span></td>
                    <td>{{ row.domains }}</td>
                    <td>{{ row.updated_at }}</td>
                </tr>
                <tr v-if="!status.recent.length">
                    <td colspan="4" class="empty">등록된 웹 서비스가 없습니다.</td>
                </tr>
            </tbody>
        </table>
    </section>

    <section v-if="status" class="section">
        <div class="heading">
            <div>
                <span class="subtitle">Apache</span>
                <h2>구문 검사</h2>
            </div>
        </div>
        <pre v-if="status.agent" class="output">{{ status.agent.apache.output }}</pre>
        <pre v-else class="output">{{ status.error }}</pre>
    </section>
</template>

<script>
export default {
    data: function() {
        return {
            status: null
        }
    },
    mounted: function() {
        api('/api/system/status').then((res) => {
            if (res.status === 'success') {
                this.status = res.data;
            }
        });
    },
    methods: {
        // 바이트를 GB 표기로 변환
        gb: function(bytes) {
            return (bytes / 1073741824).toFixed(1) + 'GB';
        }
    }
}
</script>
