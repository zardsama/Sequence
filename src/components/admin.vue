<template>
    <section class="section">
        <div class="heading">
            <div>
                <span class="subtitle">Administrator</span>
                <h2>관리자</h2>
            </div>
            <div class="actions">
                <span class="button ok"><input type="button" value="추가" @click="open({id: 0, username: ''})"></span>
            </div>
        </div>
        <table class="data-table">
            <thead>
                <tr>
                    <th>아이디</th>
                    <th>구분</th>
                    <th>생성일</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="row in admins" :key="row.id" class="link" @click="open(row)">
                    <td>{{ row.username }}</td>
                    <td>
                        <span v-if="row.id === superId" class="badge on">최고관리자</span>
                        <span v-else class="badge">관리자</span>
                        <span v-if="row.fail_count >= 5" class="badge">잠김</span>
                    </td>
                    <td>{{ row.created_at }}</td>
                </tr>
            </tbody>
        </table>
    </section>

    <div v-if="item" class="dialog">
        <form class="inner" @submit.prevent="save">
            <h2>
                {{ item.id ? '비밀번호 변경' : '관리자 추가' }}
                <button type="button" class="close" aria-label="Close" @click="item = null"></button>
            </h2>
            <div class="table">
                <dl>
                    <dt>아이디</dt>
                    <dd><input v-model="item.username" type="text" class="form_input" :readonly="item.id > 0"></dd>
                    <dt>비밀번호</dt>
                    <dd>
                        <input
                            v-model="item.password"
                            type="password"
                            class="form_input"
                            autocomplete="new-password"
                            placeholder="8자 이상"
                        >
                    </dd>
                </dl>
            </div>
            <div class="buttons">
                <span class="button big ok"><input type="submit" value="저장"></span>
                <span v-if="item.fail_count >= 5" class="button big">
                    <input type="button" value="잠금 해제" @click="unlock">
                </span>
                <span v-if="item.id && item.id !== superId" class="button big">
                    <input type="button" value="삭제" @click="remove">
                </span>
                <span v-else class="button big"><input type="button" value="취소" @click="item = null"></span>
            </div>
        </form>
    </div>
</template>

<script>
export default {
    data: function() {
        return {
            admins: [],
            superId: 0,
            item: null
        }
    },
    methods: {
        load: function() {
            api('/api/admin/admins').then((res) => {
                if (res.status === 'success') {
                    this.admins = res.data.admins;
                    this.superId = res.data.super_id;
                }
            });
        },
        open: function(row) {
            this.item = {id: row.id, username: row.username, password: '', fail_count: row.fail_count};
        },
        unlock: function() {
            api('/api/admin/unlock', 'POST', {id: this.item.id}).then((res) => {
                if (res.status === 'success') {
                    this.done('잠금이 해제되었습니다.');
                }
            });
        },
        save: function() {
            api('/api/admin/save', 'POST', this.item).then((res) => {
                if (res.status === 'success') {
                    this.done('저장되었습니다.');
                }
            });
        },
        remove: function() {
            this.$root.alert({
                title: '삭제',
                message: this.item.username + ' 관리자를 삭제하시겠습니까?',
                callback1: () => {
                    api('/api/admin/remove', 'POST', {id: this.item.id}).then((res) => {
                        if (res.status === 'success') {
                            this.done('삭제되었습니다.');
                        }
                    });
                }
            });
        },
        done: function(message) {
            this.item = null;
            this.load();
            this.$root.toastMessage(message);
        }
    },
    mounted: function() {
        this.load();
    }
}
</script>