<template>
    <div id="top">
        <div class="site">
            <a class="site-info">
                <img src="images/logo.png" alt="">
            </a>
            <div class="title">
                <router-link to="/">SEQUENCE</router-link>
                <span class="subtitle">{{ version }}</span>
            </div>
        </div>
        <nav v-if="$route.path !== '/login'" class="top-buttons">
            <router-link to="/"><i class="xi-home-o"></i><span>개요</span></router-link>
            <router-link to="/vhost"><i class="xi-globus"></i><span>웹 서비스</span></router-link>
            <router-link to="/php"><i class="xi-code"></i><span>PHP 프로필</span></router-link>
            <router-link to="/setting"><i class="xi-cog"></i><span>설정</span></router-link>
            <router-link v-if="super" to="/admin"><i class="xi-user-o"></i><span>관리자</span></router-link>
            <a v-else title="비밀번호 변경" @click="password = {current: '', password: ''}">
                <i class="xi-key"></i><span>비밀번호</span>
            </a>
            <a
                title="컬러 테마 변경"
                aria-label="컬러 테마 변경"
                @click="nextTheme"
            ><i class="xi-palette"></i><span>테마</span></a>
            <a title="로그아웃" @click="logout"><i class="xi-log-out"></i><span>로그아웃</span></a>
        </nav>
    </div>

    <div class="page">
        <Transition>
            <router-view v-slot="{ Component }">
                <component ref="component" :is="Component"></component>
            </router-view>
        </Transition>
    </div>

    <div v-if="password" class="dialog">
        <form class="inner" @submit.prevent="changePassword">
            <h2>
                비밀번호 변경
                <button type="button" class="close" aria-label="Close" @click="password = null"></button>
            </h2>
            <div class="table">
                <dl>
                    <dt>현재 비밀번호</dt>
                    <dd>
                        <input
                            v-model="password.current"
                            type="password"
                            class="form_input"
                            autocomplete="current-password"
                        >
                    </dd>
                    <dt>새 비밀번호</dt>
                    <dd>
                        <input
                            v-model="password.password"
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
                <span class="button big"><input type="button" value="취소" @click="password = null"></span>
            </div>
        </form>
    </div>
</template>

<script>
export default {
    data: function() {
        return {
            themes: ['pink', 'red', 'blue', 'navy', 'black', 'green', 'orange'],
            currentTheme: document.body.dataset.theme || 'pink',
            version: document.body.dataset.version,
            super: false,
            password: null
        }
    },
    watch: {
        // 로그인 계정이 바뀔 수 있으므로 화면 이동 시 최고관리자 여부 갱신
        '$route.path': {
            immediate: true,
            handler: function(path) {
                if (path !== '/login') {
                    api('/api/auth/status', 'GET', null, true).then((res) => {
                        this.super = res.status === 'success' && res.data.super;
                    });
                }
            }
        }
    },
    methods: {
        nextTheme: function() {
            const currentIndex = this.themes.indexOf(this.currentTheme);
            const nextIndex = (currentIndex + 1) % this.themes.length;

            this.currentTheme = this.themes[nextIndex];
            document.body.dataset.theme = this.currentTheme;
            document.cookie = 'theme=' + this.currentTheme + '; path=/; max-age=31536000; samesite=strict';
            this.$root.toastMessage('테마가 변경 되었습니다. [' + this.currentTheme + ']');
        },
        changePassword: function() {
            api('/api/auth/password', 'POST', this.password).then((res) => {
                if (res.status === 'success') {
                    this.password = null;
                    this.$root.toastMessage('비밀번호가 변경되었습니다.');
                }
            });
        },
        logout: function() {
            api('/api/auth/logout', 'POST').then(() => {
                this.$router.push('/login');
            });
        }
    }
}
</script>
