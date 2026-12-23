<template>
    <vue-date-picker
        v-model="value"
        locale="ko-KR"
        auto-apply
        teleport="body"
        :format="dateFormat"
        :multi-calendars="use_multi"
        :range="use_range"
        @update:model-value="handleDate"
    ></vue-date-picker>
</template>
<script>
export default {
    props: [
        'date',
        'format',
        'multi',
        'range'
    ],
    computed: {
        /**
         * multi calander 사용
         * @returns {object|boolean}
         */
        use_multi: function() {
            if (this.multi === 'true') {
                return {solo: true};
            }
            return false;
        },
        /**
         * 범위 선택 사용
         * @returns {boolean}
         */
        use_range: function() {
            return (this.range === 'true')
        }
    },
    data: function() {
        return {
            value: this.date
        }
    },
    methods:  {
        /**
         * 날짜 포맷 설정
         * @param date
         * @returns {string}
         */
        dateFormat: function(date) {
            if (date.length) {
                const result = [];
                date.forEach(date => {
                    result.push(this._format(date));
                });
                return result[0] + ' - ' + result[1];
            } else {
                return this._format(date);
            }
        },
        /**
         * @param date
         * @returns {string}
         * @private
         */
        _format: function(date) {
            const year = date.getFullYear();
            const month = (date.getMonth() + 1).digit(2);
            const day = date.getDate().digit(2);
            const hours = date.getHours().digit(2);
            const minutes = date.getMinutes().digit(2);
            const seconds = date.getSeconds().digit(2);

            const format = this.format ? this.format : '%Y/%m/%d';

            return format
                .replace('%Y', year)
                .replace('%m', month)
                .replace('%d', day)
                .replace('%h', hours)
                .replace('%i', minutes)
                .replace('%s', seconds)
        },
        /**
         * 날짜 선택 시 이벤트
         * @param date
         */
        handleDate: function(date) {
            this.$emit('update:date', this.dateFormat(date));
        }
    },
    components: {
        VueDatePicker
    }
}
</script>