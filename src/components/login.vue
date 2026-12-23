<template>
    <section class="section login">
        <div class="heading">
            <div>
                <span class="subtitle">Sequence</span>
                <h2>{{ setup ? '관리자 생성' : '로그인' }}</h2>
            </div>
        </div>
        <p v-if="setup" class="notice">등록된 관리자가 없습니다. 입력한 정보로 최초 관리자를 생성합니다.</p>
        <form class="table" @submit.prevent="login">
            <dl>
                <dt>아이디</dt>
                <dd><input v-model="username" type="text" class="form_input" autocomplete="username"></dd>
                <dt>비밀번호</dt>
                <dd><input v-model="password" type="password" class="form_input" autocomplete="current-password"></dd>
            </dl>
            <div class="buttons">
                <span class="button big ok"><input type="submit" :value="setup ? '생성' : '로그인'"></span>
            </div>
        </form>
    </section>
</template>

<style scoped>
.login {
    max-width: 480px;
    margin: 40px auto;
}

.notice {
    margin-bottom: 12px;
    color: var(--color-text-muted);
}
</style>

<script>
export default {
    data: function() {
        return {
            setup: false,
            username: '',
            password: ''
        }
    },
    methods: {
        login: function() {
            api('/api/auth/login', 'POST', {
                username: this.username,
                password: this.password
            }).then((res) => {
                if (res.status === 'success') {
                    this.$router.push('/');
                }
            });
        }
    },
    mounted: function() {
        api('/api/auth/status').then((res) => {
            if (res.status === 'success') {
                this.setup = res.data.setup;
                if (res.data.login) {
                    this.$router.push('/');
                }
            }
        });
    }
}
</script>