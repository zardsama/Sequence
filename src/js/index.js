import { router, loadModule } from './router.js';

const app = Vue.createApp({
    data: function() {
        return {
            request_s: 0,
            request_e: 0
        }
    },
    methods: {
        /**
         * 토스트 메시지 박스 출력
         * @param message
         */
        toastMessage: function(message) {
            this.$refs.toast.set(message);
        },
        /**
         * alert / confirm
         * @param custom
         * - title: string
         * - message: string
         * - ok: string
         * - cancel: string
         * - callback1: function,
         * - callback2: function
         */
        alert: function(custom) {
            this.$refs.modal.open(custom);
        },
        /**
         * 툴팁 표시
         * @param message
         * @param event
         */
        showTooltip: function(message, event) {
            this.$refs.tooltip.show(message, event);
        },
        /**
         * 툴팁 숨기기
         */
        hideTooltip: function() {
            this.$refs.tooltip.hide();
        },
        /**
         * 툴팁 위치 업데이트
         * @param event
         */
        moveTooltip: function(event) {
            this.$refs.tooltip.move(event);
        },
        /**
         * dimmed toggle
         * @param v
         */
        setDimmed: function(v) {
            if (v) {
                if (document.querySelector('.dimmed')) {
                    return;
                }

                const dimmed = document.createElement('div');
                dimmed.classList.add('dimmed');

                const logo = document.createElement('img');
                logo.classList.add('dimmed-logo');
                logo.src = 'images/logo.png';
                logo.alt = '';
                dimmed.appendChild(logo);

                document.body.appendChild(dimmed);
            } else {
                const node = document.querySelector('.dimmed');
                if (node) {
                    document.body.removeChild(node);
                }
                this.request_s = this.request_e = 0;
            }
        }
    },
    mounted: function() {
        window.app = this;
    },
    components: {
        layout: defineAsyncComponent(() => loadModule(basePath + '/components/index.vue', options)),
        toast: defineAsyncComponent(() => loadModule(basePath + '/components/common/toast.vue', options)),
        modal: defineAsyncComponent(() => loadModule(basePath + '/components/common/modal.vue', options)),
        tooltip: defineAsyncComponent(() => loadModule(basePath + '/components/common/tooltip.vue', options))
    }
});

app.use(router);
app.mount('#app');
