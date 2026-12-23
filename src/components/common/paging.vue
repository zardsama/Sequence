<template>
    <ul class="paging">
        <li v-if="prev" class="prev"><a @click="set(1)"><i class="xi-angle-left-min"></i></a></li>
        <li v-for="p in data">
            <strong v-if="p.page == currentPage">{{ p.page }}</strong>
            <a v-else @click="set(p.page)">{{ p.page }}</a>
        </li>
        <li v-if="next" class="next"><a @click="set(total_page)"><i class="xi-angle-right-min"></i></a></li>
    </ul>
</template>

<script type="module">
export default {
    props: [
        'total_rows',
        'page',
        'rows',
        'block',
        'scroll'
    ],
    data: function() {
        return {
            data: [],
            currentPage: 0, // 현재 페이지
            size: 0, // 보여질 페이지 갯수
            columns: 10, // 한 페이지 갯수
            total_page: 0 // 총 페이지 수
        }
    },
    watch: {
        page: function() {
            this.init();
        },
        block: function() {
            this.init();
        }
    },
    methods: {
        /**
         * 페이징 리스트 초기화 및 생성
         */
        init: function() {
            this.data = [];
            this.currentPage = parseInt(this.page)
            this.size = parseInt(this.block);
            this.columns = parseInt(this.rows);

            if (this.currentPage < 1 || isNaN(this.currentPage)) this.currentPage = 1;
            if (this.size < 5 || isNaN(this.size)) this.size = 5;
            if (this.columns < 10 || isNaN(this.columns)) this.columns = 10;
            this.total_page = Math.ceil(this.total_rows / this.columns);

            if (this.total_page <= this.size) { // 한 블럭 안에 전체 페이지가 다 들어갈 경우
                for(let i = 1; i <= this.total_page; i++) {
                    this.data.push({page: i});
                }
            } else {
                const numAdjacents = Math.floor((this.size - 3) / 2);
                if (this.currentPage + numAdjacents > this.total_page) {
                    this.start = this.total_page - this.size + 2;
                } else {
                    this.start = this.currentPage - numAdjacents;
                }
                if (this.start < 2) this.start = 2;

                this.end = this.start + this.size - 3;
                if (this.end >= this.total_page) this.end = this.total_page - 1;

                // 1 페이지
                this.data.push({page: 1});
                // 생략표시 1
                if (this.start > 2) {
                    this.data.push({page: '...'});
                }
                // 실제 페이지
                for (let i = this.start; i <= this.end; i++) {
                    this.data.push({page: i});
                }
                // 생략표시 2
                if (this.end < this.total_page - 1) {
                    this.data.push({page: '...'});
                }
                // 끝페이지
                this.data.push({page: this.total_page});
            }

            // 잘못된 파라메터 보정
            if (
                this.currentPage !== parseInt(this.page) ||
                this.size !== parseInt(this.block) ||
                this.columns !== parseInt(this.rows)
            ) {
                this.$emit('set', {
                    page: this.currentPage,
                    rows: this.columns,
                    block: this.size
                });
            }
        },
        // 페이지 링크 실행
        set: function(page) {
            if (typeof page == 'number') {
                if (this.scroll != 'false') {
                    window.scrollTo({
                        top: 0,
                        behavior: 'smooth'
                    });
                }
                this.$emit('set', {
                    page: page,
                    rows: this.columns,
                    block: this.size
                });
            }
        }
    },
    mounted: function() {
        this.init();
    }
}
</script>