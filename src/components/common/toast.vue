<template>
    <div id="toast_message">
        {{ message }}
    </div>
</template>

<style scoped>
#toast_message {
    position: fixed;
    top: 50px;
    left: 50%;
    transform: translateX(-50%);
    z-index: 3000;
    padding: 12px 24px;
    border-radius: 12px;
    background-color: var(--overlay-dark);
    color: var(--overlay-text);
    font-weight: 500;
    box-shadow: 0 8px 24px rgba(0, 0, 0, .2);

    visibility: hidden;
    opacity: 0;
    transform: translateX(-50%) translateY(10px);
    transition: all 0.5s cubic-bezier(0.4, 0, 0.2, 1);
}
</style>

<script>
/**
 * toast v1.0
 */
export default {
    props: [
        'top', // 메시지 위치
        'toastDuration' // 메시지가 유지되는 시간 (msec)
    ],
    data: function() {
        return {
            message: ''
        }
    },
    methods: {
        /**
         * toast message 출력
         * @param message
         */
        set: function(message) {
            this.message = message;
            if (this.top) {
                this.$el.style.top = this.top + 'px';
                this.$el.style.bottom = 'auto';
            }
            this.$el.style.visibility = 'visible';
            this.$el.style.opacity = '1';
            this.$el.style.transform = 'translateX(-50%) translateY(0)';

            setTimeout(() => {
                this.$el.style.visibility = 'hidden';
                this.$el.style.opacity = '0';
                this.$el.style.transform = 'translateX(-50%) translateY(10px)';
            }, (!this.toastDuration) ? 2000 : this.toastDuration);
        }
    }
}
</script>
