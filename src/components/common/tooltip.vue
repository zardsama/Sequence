<template>
    <div v-if="visible" class="tooltip" :style="style">
        {{ message }}
    </div>
</template>

<style scoped>
.tooltip {
    position: fixed;
    padding: 6px 12px;
    border-radius: 6px;
    background-color: var(--overlay-dark);
    color: var(--overlay-text);
    font-size: 0.85rem;
    z-index: 3000;
    pointer-events: none;
    white-space: nowrap;
    box-shadow: var(--shadow-md);
    transition: opacity 0.2s;
}
</style>

<script>

export default {
    data: function () {
        return {
            visible: false,
            message: '',
            x: 0,
            y: 0
        }
    },
    computed: {
        style: function () {
            return {
                left: this.x + 'px',
                top: this.y + 'px',
                transform: 'translate(0, -120%)'
            }
        }
    },
    methods: {
        /**
         * 툴팁 표시
         * @param {string} message 
         * @param {MouseEvent} event 
         */
        show: function (message, event) {
            this.message = message;
            this.x = event.clientX;
            this.y = event.clientY;
            this.visible = true;
        },
        /**
         * 툴팁 숨기기
         */
        hide: function () {
            this.visible = false;
        },
        /**
         * 위치 업데이트
         * @param {MouseEvent} event 
         */
        move: function (event) {
            this.x = event.clientX;
            this.y = event.clientY;
        }
    }
}
</script>
