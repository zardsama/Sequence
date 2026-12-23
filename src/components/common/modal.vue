<template>
    <div v-if="message" class="container" @keyup="shortcut">
        <div id="dialog">
            <h2>ℹ️ {{ title }}</h2>
            <p v-html="message"></p>
            <div class="buttons">
                <input type="button" :value="ok" class="ok" @click="click1">
                <input type="button" :value="cancel" class="cancel" @click="click2" v-if="callback1 || callback2">
            </div>
        </div>
    </div>
</template>

<style scoped>
.container {
    position: fixed;
    width: 100%;
    height: 100%;
    top: 0;
    left: 0;
    z-index: 2000;
    display: flex;
    background-color: var(--overlay-bg);
    backdrop-filter: blur(4px);
    justify-content: center;
    align-items: center;
}

#dialog {
    display: flex;
    flex-direction: column;
    width: 360px;
    padding: 24px;
    border-radius: 16px;
    background-color: var(--color-bg-card);
    box-shadow: var(--shadow-lg);
}

#dialog > h2 {
    margin-bottom: 12px;
    font-weight: 700;
    font-size: 1.25rem;
    color: var(--color-text-main);
    text-align: center;
}

#dialog > p {

    text-align: center;
    color: var(--color-text-muted);
    line-height: 1.6;
    font-size: 1rem;
}

#dialog > .buttons {
    display: flex;
    gap: 8px;
    justify-content: center;
}

#dialog > .buttons > input {
    flex: 1;
    padding: 10px 16px;
    border-radius: 8px;
    font-size: 1rem;
    font-weight: 500;
    cursor: pointer;
    transition: all 0.2s;
    border: 1px solid var(--color-border-light);
    background-color: var(--color-bg-card);
    color: var(--color-text-main);
}

#dialog > .buttons > input:hover {
    background-color: var(--color-bg-main);
}

#dialog > .buttons > input.ok {
    background-color: var(--color-btn-ok);
    border-color: var(--color-btn-ok);
    color: var(--color-text-reverse);
}

#dialog > .buttons > input.ok:hover {
    background-color: var(--color-btn-ok-hover);
}
</style>

<script>
/**
 * modal v1.1.0
 */
export default {
    data: function () {
        return {
            title: 'Alert',
            message: '',
            callback1: null,
            callback2: null
        }
    },
    watch: {
        message: function (v) {
            if (v) {
                this.$nextTick(() => {
                    this.$el.querySelector('input').focus();
                });
            }
        }
    },
    methods: {
        /**
         * modal window 출력
         * @param custom
         */
        open: function (custom) {
            this.title = 'Alert';
            this.message = '';
            this.ok = '확인';
            this.cancel = '취소';

            if (custom.title) this.title = custom.title;
            if (custom.message) this.message = custom.message.replace(/\n/g, '<br>');
            if (custom.ok) this.ok = custom.ok;
            if (custom.cancel) this.title = custom.cancel;
            if (typeof custom.callback1 == 'function') {
                this.callback1 = custom.callback1;
            }
            if (typeof custom.callback2 == 'function') {
                this.callback2 = custom.callback2;
            }
        },
        /**
         * 키보드 반응
         * @param e
         */
        shortcut: function (e) {
            switch (e.key) {
                case 'Enter' :
                    if (this.callback1) {
                        this.callback1();
                    }
                    break;
                case 'Escape' :
                    if (this.callback2) {
                        this.cancel2();
                    }
                    break;
            }
        },
        /**
         * 확인 버튼 클릭
         */
        click1: function () {
            if (this.callback1) {
                this.callback1();
            }
            this.close();
        },
        /**
         * 취소 버튼 클릭
         */
        click2: function () {
            if (this.callback2) {
                this.callback2();
            }
            this.close();
        },
        /**
         * 창 닫기
         */
        close: function () {
            this.message = '';
            this.callback1 = null;
            this.callback2 = null;
        }
    }
}
</script>
