<template>
    <div class="w-100">
        <template v-if="loaded">
            <section class="search-widget bg-blue-300 rounded p-2 p-sm-3 p-xl-4 c-primary-100 mb-4">
                <div class="widget-wrapper custom-container">
                    <div class="widget-content my-2">
                        <h1 v-if="title" class="widget-title">{{ title }}</h1>
                        <div class="widget-form  d-flex flex-wrap align-items-end justify-content-between">
                            <div class="widget-form-input mb-1 mb-lg-4 col-12 col-lg-auto c0 fs-s fs-xxl-s">
                                <div class="w-form-label fw-bolder mb-1 c-blue-100 c-lg-primary-100 fs-ss fs-sm-s fs-xxl-s">Город отправления</div>
                                <MultiCheckDD
                                    :value="form.town.value"
                                    :options="form.town.options"
                                    @change="form.town.value = $event"
                                />
                            </div>

                            <div class="widget-form-input mb-1 mb-lg-4 col-12 col-lg-6  fs-s fs-xxl-s">
                                <div class="w-form-label fw-bolder mb-1 c-blue-100 c-lg-primary-100 fs-ss fs-sm-s fs-xxl-s">
                                    Период отправления
                                </div>
                                <div class="w-form-inputs d-flex">
                                    <div class="w-form-input d-flex align-items-center justify-content-between bg-primary-100 px-3 py-2 me-1 me-lg-2 rounded w-100">
                                        <span class="w-form-input-prefix c-gray-300 pe-1 pe-sm-3 ">с</span>
                                        <DatePicker :date="form.date_1" @change="form.date_1 = $event" :allowed-dates="available_dates"/>
                                    </div>
                                    <div class="w-form-input d-flex align-items-center justify-content-between bg-primary-100 px-3 py-2 rounded w-100">
                                        <span class="w-form-input-prefix c-gray-300 pe-1 pe-sm-3">по</span>
                                        <DatePicker :date="form.date_2" @change="form.date_2 = $event" :allowed-dates="available_dates"/>
                                    </div>
                                </div>
                            </div>

                            <div class="widget-form-input mb-1 mb-lg-4 col-6 col-lg-auto fs-s fs-xxl-s ">
                                <div class="w-form-label fw-bolder mb-1  c-blue-100 c-lg-primary-100 fs-ss fs-sm-s fs-xxl-s">
                                    Продолжительность
                                </div>
                                <MultiCheckDD
                                    :value="form.days.value"
                                    :options="form.days.options"
                                    @change="form.days.value = $event"
                                />
                            </div>
                            <div class="widget-form-input mb-1 mb-lg-4 col-6 col-lg-auto fs-s fs-xxl-s">
                                <div class="w-form-label fw-bolder mb-1 c-blue-100 c-lg-primary-100 fs-ss fs-sm-s fs-xxl-s">
                                    Город на пути
                                </div>
                                <MultiCheckDD
                                    :value="form.dest.value"
                                    :options="form.dest.options"
                                    @change="form.dest.value = $event"
                                />
                            </div>
                            <div class="widget-form-input mb-4 col-12 col-lg-6 fs-s fs-xxl-s">
                                <div class="w-form-label fw-bolder mb-1 fs-s fs-xxl-s c-blue-100 c-lg-primary-100 fs-ss fs-sm-s fs-xxl-s">
                                    Теплоход</div>
                                <MultiCheckDD
                                    :fixed="!!fixed_ship"
                                    :value="form.ship.value"
                                    :options="form.ship.options"
                                    @change="form.ship.value = $event"
                                />
                            </div>
                            <div class="widget-form-button mb-4 col-12 col-lg-auto d-flex justify-content-end">
                                <button
                                    @click="search()"
                                    class="btn d-flex align-items-center justify-content-center bg-red-300 w-100 c-primary-100 py-3 px-4 fw-bolder text-uppercase">
                                    Найти круиз
                                </button>
                            </div>
                        </div>
                        <div class="widget-count__result d-flex justify-content-center align-items-center">
                            <div class="mt-0 mt-lg-2 fw-bolder fs-s">Круизов найдено: {{ find_count }}</div>
                            <!-- Кнопка копирования ссылки -->
                            <span
                                class="copy-link"
                                @click="copySearchLink"
                                title="Скопировать ссылку на этот поиск"
                                style="cursor:pointer; margin-left: 10px; font-size: 1.2em;"
                            >
                              🔗
                            </span>
                        </div>
                    </div>
                </div>
            </section>
            <section class="results" :class="{active: process}">
                <template v-if="result">
                    <template>
                        <Pagination @go="goPage" :page="page" :pages_count="pages_count"></Pagination>
                    </template>
                    <!--
                    <div id="Result" class="d-flex flex-column" :class="{preloader:process}"  v-html="result"></div>
                    -->
                    <SearchRecords :items="result" />

                    <template>
                        <Pagination @go="goPage" :page="page" :pages_count="pages_count"></Pagination>
                    </template>
                </template>
            </section>
            <meta name="result-page" :content="page + 1">
            <span v-if="copySuccess" class="copy-success" style="color:green; margin-left:5px;">Скопировано!</span>
        </template>
        <div v-else class="search-widget-preloader">
            <img src="/themes/azimut-tur-pro/assets/images/preloaders/cubesline_preloader.gif" alt="Loading...">
        </div>
    </div>
</template>

<script>
import axios from "axios";
import clipboardCopy from 'clipboard-copy';
import LZString from 'lz-string';
import MultiCheckDD from "../vue-components/MultiCheckDD";
import DatePicker from "../vue-components/DatePicker";
import Pagination from "./components/Pagination";
import SearchRecords from "./components/SearchRecords";
export default {
    name: "SearchWidget",
    components: { DatePicker, MultiCheckDD, Pagination, SearchRecords },
    data() {
        return {
            process: false,
            loaded: false,
            title: null,
            DB: null,
            alert: null,
            find_count: 0,
            s_table: [], // Таблица быстрого поиска по городу
            fixed_ship: null, // Фиксированный теплоход
            ids: [], // Набор id для запроса
            form: {
                town: null,
                dest: null,
                date_1: null,
                date_1_changed: false,
                date_2: null,
                date_2_changed: false,
                date_range: null,
                days: null,
                ship: null,
            },
            available_dates:[], // Доступные для поиска даты
            years: [],
            pages_count: 0,
            page: 0,
            per_page: 15,
            result: null, // items
            blocks: null, // Блоки инъектора
            preset: null,
            copySuccess: false,
        }
    },
    mounted() {
        this.fixed_ship = parseInt($('meta[name="fixed-ship"]').attr('content'))
        this.title = $('meta[name="widget-title"]').attr('content')

        window.SearchApi = {
            onSearch: (preset) => {},
            search: (preset) => {
                // поддержка старого формата (json) и нового (lz-string)
                let parsedPreset
                try {
                    parsedPreset = JSON.parse(preset)
                } catch (e) {
                    // возможно, это lz-string
                    try {
                        parsedPreset = JSON.parse(LZString.decompressFromEncodedURIComponent(preset))
                    } catch (e2) {
                        parsedPreset = null
                    }
                }
                if (parsedPreset) {
                    this.form.date_1 = parsedPreset.d1
                    this.form.date_2 = parsedPreset.d2
                    this.form.town.value = parsedPreset.t1
                    this.form.dest.value = parsedPreset.t2
                    this.form.days.value = parsedPreset.days
                    this.form.ship.value = parsedPreset.ship
                    this.search()
                }
            }
        }

        if (window.location.hash && window.location.hash.startsWith('#s=')) {
            let compressed = window.location.hash.substring(3)
            
            // Проверяем наличие переопределений дат
            let dateOverrides = null
            if (compressed.includes('|')) {
                let parts = compressed.split('|')
                compressed = parts[0]
                dateOverrides = parts[1]
            }
            
            try {
                let decoded = LZString.decompressFromEncodedURIComponent(compressed)
                this.preset = decoded
                
                // Применяем переопределения дат если они есть
                if (dateOverrides) {
                    this.applyDateOverrides(dateOverrides)
                }
            } catch (e) {
                // fallback: возможно, это старый формат
                let decode = decodeURI(compressed)
                this.preset = decode
                
                // Применяем переопределения дат если они есть
                if (dateOverrides) {
                    this.applyDateOverrides(dateOverrides)
                }
            }
        }

        this.getInjectorBlocks(()=>{
            this.checkExtraRefresh(() => {
                let local_db = this.getLocalDb()
                if (local_db) {
                    this.bootstrap(local_db)

                } else {
                    this.sync({
                        method: 'mounted',
                        then: (remote_db) => {
                            console.log('Загружаю базу данных заездов')
                            this.bootstrap(remote_db)
                            this.setLocalDb(remote_db)
                        }
                    })
                }
                
                // Применяем переопределения дат после всех инициализаций
                this.checkAndApplyDateOverrides()
            })
        })
    },
    methods: {
        sync(opts)
        {
            this.process = true
            let domain = location.origin
            let data = (opts.data) ? opts.data : null

            let api_url = null

            if (opts.url) {
                api_url = domain + opts.url
            }
            else {
                api_url = domain + '/rivercrs/api/' + opts.method
            }

            // Если нет данных то запрос GET
            if (!data) {
                axios.get(api_url)
                    .then((response) => {
                        this.process = false
                        opts.then(response.data)
                    })
                    .catch((error) => {
                        this.process = false
                        console.log(error)
                    })
            }
            // Если есть data то запрос POST
            else {
                axios.post(api_url, data)
                    .then((response) => {
                        this.process = false
                        opts.then(response.data)
                    })
                    .catch((error) => {
                        this.process = false
                        console.log(error)
                    })
            }
        },
        checkExtraRefresh(fn) {
            this.sync({
                method: 'extraRefresh',
                then: (version) => {
                    version = parseInt(version)
                    console.log('Удалённая версия', version)
                    if (version) {
                        let now_version = parseInt(localStorage.getItem('src_db_version'))
                        console.log('Сохранённая версия', now_version)
                        if (now_version === null || version !== now_version) {
                            console.log('Экстренно удаляю временную базу')
                            localStorage.removeItem('rivercrs_db_time')
                        }
                        localStorage.setItem('src_db_version', version)
                    }
                    fn()
                }
            })
        },
        getInjectorBlocks(fn)
        {
            this.sync({
                url: '/blocks/injects',
                data: {
                    scope_id: 1
                },
                then: (response) => {
                    this.blocks = response
                    fn()
                }
            })
        },
        mutateDate(date) {
            return date
        },
        getLocalDb()
        {
            let local_db_time = localStorage.getItem('rivercrs_db_time')
            if (!local_db_time) {
                return
            }
            let time_to_live_sec = 43200
            let time_now_sec = Math.floor(new Date().getTime() / 1000)
            if (time_now_sec - local_db_time < time_to_live_sec) {
                let let_local_db = localStorage.getItem('rivercrs_db')
                let_local_db = JSON.parse(let_local_db)
                return let_local_db
            }
            return false
        },
        setLocalDb(data)
        {
            console.log('Сохраняю базу')
            let time_now_sec = Math.floor(new Date().getTime() / 1000)
            localStorage.setItem('rivercrs_db_time', time_now_sec.toString())
            data = JSON.stringify(data)
            localStorage.setItem('rivercrs_db', data)
        },
        bootstrap(db)
        {
            this.DB = db
            this.formFill(() => {
                this.loaded = true
                this.selectActualDate()
                this.getFilterOptions(() => {
                    this.search()
                })
                if (this.fixed_ship) {
                    this.form.ship.value = [parseInt(this.fixed_ship)]
                    this.search()
                }
            })
        },
        formFill(callback)
        {
            /* Dropdown options in objects (for collectiong) */
            let town_obj={},
                dest_obj={},
                days_obj={},
                ship_obj={}

            // Collect town and desc. Точки маршрута приходят двумя списками номеров.
            for (let i in this.DB.checkins) {
                let checkin = this.DB.checkins[i]
                this.collectTownList(checkin.id, checkin.from, 1, town_obj, dest_obj)
                this.collectTownList(checkin.id, checkin.dest, 0, town_obj, dest_obj)
            }

            // Collect days (только сегодня и будущие даты для календаря)
            let todayStart = parseInt(new Date().setHours(0, 0, 0, 0) / 1000)
            for (let i in this.DB.checkins) {
                days_obj[this.DB.checkins[i].days] = this.DB.checkins[i].days+''
                if (this.DB.checkins[i].date >= todayStart) {
                    this.available_dates.push(this.secToDate(this.DB.checkins[i].date))
                }
            }

            // Оставить уникальные даты
            this.available_dates = this.uniqueArr(this.available_dates)

            // Collect ships
            for (let i in this.DB.ships) {
                ship_obj[i] = this.DB.ships[i]
            }

            // Add to model town
            this.form.town = {
                value: [],
                options: this.objToArray(town_obj, 1)
            }

            // Add to model dest
            this.form.dest = {
                value: [],
                options: this.objToArray(dest_obj, 1)
            }

            // Add to model days
            this.form.days = {
                value: [],
                options: this.objToArray(days_obj)
            }

            // Add to model ship
            this.form.ship = {
                value: [],
                options: this.objToArray(ship_obj, 1)
            }

            callback()
        },
        // @output: (int) seconds ex: 1567022400
        nowInSeconds()
        {
            return parseInt(new Date().getTime() / 1000)
        },
        secToDate(input_date)
        {
            input_date *= 1000
            let date = new Date(input_date)
            let dd = date.getDate()
            if (dd < 10) {
                dd = '0' + dd
            }
            let mm = date.getMonth() + 1
            if (mm < 10) {
                mm = '0' + mm
            }
            return dd + '.' + mm + '.' + date.getFullYear()
        },
        // @input: (string) formated date ex: 27.11.2017
        // @output: (int) seconds ex: 1567022400
        dateToSec(date)
        {
            date = date.split('.')
            let y = parseInt(date[2])
            let m = parseInt(date[1]) - 1
            let d = parseInt(date[0])
            return new Date(y, m, d) / 1000
        },
        // Выбрать актуальные даты в календарях
        selectActualDate() {
            let now = this.nowInSeconds()
            let date_1 = null
            let date_2 = null

            // Если есть следующий год
            let nextYear = (this.years.length > 1) ? this.years[1].value : 0
            let nextYearActive = nextYear && this.years[1].active

            if (nextYear) {
                nextYear = new Date(nextYear, 0, 1, 0, 0, 0, 0)
                nextYear = parseInt(nextYear.getTime() / 1000)
            }

            for (let i in this.DB.checkins) {
                if (nextYearActive) {
                    if (date_1 == null && this.DB.checkins[i].date > nextYear) {
                        date_1 = this.secToDate(this.DB.checkins[i].date)
                    }
                } else {
                    if (date_1 == null && this.DB.checkins[i].date > now) {
                        date_1 = this.secToDate(this.DB.checkins[i].date)
                    }
                }

                if (nextYearActive) {
                    date_2 = this.secToDate(this.DB.checkins[i].date)
                } else {
                    if (nextYear) {
                        if (date_2 == null && this.DB.checkins[i].date > nextYear) {
                            date_2 = this.secToDate(this.DB.checkins[i].date)
                        }
                    }
                }

                if (!nextYearActive && date_1 && date_2) {
                    break
                }
            }

            this.form.date_1 = date_1
            this.form.date_2 = date_2
        },
        // Нажатие на кнопку поиск
        search()
        {
            if (this.process) {
                return
            }
            this.searchFilter((ids) => {
                this.idsBuild(ids, () => {
                    this.showAlert()
                    if (!this.ids.length) {
                        this.result = this.empty_answer
                        return;
                    }
                    this.query()
                })
            })
        },
        showAlert()
        {
            this.alert = null
            setTimeout(() => {
                this.alert = 'Круизов найдено: ' + this.find_count
            }, 100)
        },
        collectTownList(checkinId, townIds, start, townObj, destObj) {
            if (!townIds) {
                return
            }
            for (let i in townIds) {
                let town_id = townIds[i]
                if (!this.DB.soft[town_id]) {
                    if (start) {
                        if (this.DB.towns[town_id]) {
                            townObj[town_id] = this.DB.towns[town_id]
                        }
                    } else if (this.DB.towns[town_id]) {
                        destObj[town_id] = this.DB.towns[town_id]
                    }
                }
                this.toTable({
                    checkin_id: checkinId,
                    town_id: town_id,
                    start: start
                })
            }
        },
        // Добавить запись в таблицу поиска
        toTable(way)
        {
            if (!this.s_table[way.checkin_id]) {
                this.s_table[way.checkin_id] = {t:[],d:[]}
            }

            let town_id = this.DB.soft[way.town_id] ? this.DB.soft[way.town_id] : way.town_id

            if (way.start) {
                this.s_table[way.checkin_id].t[town_id] = true
            }
            else {
                this.s_table[way.checkin_id].d[town_id] = true
            }
        },
        // Подбор checkin_id для колеекции this.ids
        searchFilter(callback)
        {
            if (this.checkin_id) {
                callback([this.checkin_id])
                this.checkin_id = null;
                return
            }

            let ids = [], he = true;
            for (let i in this.DB.checkins)
            {
                let checkin = this.DB.checkins[i]

                // Days test
                he = this.searchTest(checkin.days, this.form.days.value)
                if (!he) {
                    continue
                }

                // Ship test
                he = this.searchTest(checkin.ship_id, this.form.ship.value)
                if (!he) {
                    continue
                }

                // Town test
                he = this.fastTownTest(checkin.id)
                if (!he) {
                    continue
                }

                // Dest test
                he = this.fastTownTest(checkin.id, 1)
                if (!he) {
                    continue
                }

                // Date OF test
                if (this.form.date_1) {
                    let date_1 = this.dateToSec(this.form.date_1)
                    he = checkin.date >= date_1
                    if (!he) {
                        continue
                    }
                }

                // Date TO test
                if (this.form.date_2) {
                    let date_2 = this.dateToSec(this.form.date_2)
                    he = checkin.date <= date_2
                    if (!he) {
                        continue
                    }
                }
                ids.push(checkin.id)
            }

            callback(ids)
        },
        // Проверка соответствия значения из итема и элемента формы
        searchTest(item_value, form_value)
        {
            if (!form_value) {
                return true
            }

            item_value = parseInt(item_value)
            if (Array.isArray(form_value)) {
                if (form_value.length === 0) {
                    return true
                }
                if (form_value.indexOf(item_value) !== -1) {
                    return true
                }
            }
            else {
                if (item_value === form_value) {
                    return true
                }
            }
            return false
        },
        // Быстрый поиск по городу
        fastTownTest(checkin_id, table_num)
        {
            if (!table_num) {
                if (!this.form.town.value) {
                    return true
                }
                if (!this.form.town.value.length) {
                    return true
                }
                for (let i in this.form.town.value) {
                    let town_id = this.form.town.value[i]
                    if (this.s_table[checkin_id].t[town_id]) {
                        return true
                    }
                }
            }
            else {
                if (!this.form.dest.value) {
                    return true
                }
                if (!this.form.dest.value.length) {
                    return true
                }
                for (let i in this.form.dest.value) {
                    let town_id = this.form.dest.value[i]
                    if (this.s_table[checkin_id].d[town_id]) {
                        return true
                    }
                }
            }

            return false
        },
        // Собирает id-шники и сортирует их по пакетам запросов (по 15 на страницу)
        idsBuild(ids, callback)
        {
            this.ids = []
            let len = ids.length
            this.find_count = len
            let page = 0
            let item_cnt = 0;
            for (let i=0;i<len;i++) {
                if (item_cnt < this.per_page - 1) {
                    if (!this.ids[page]) {
                        this.ids[page] = []
                    }
                    this.ids[page].push(ids[i])
                    item_cnt++
                }
                else {
                    page++
                    item_cnt = 0;
                    this.ids[page] = []
                    this.ids[page].push(ids[i])
                }
            }
            this.pages_count = this.ids.length
            callback()
        },
        // Сам запрос отправляющий 15 id-шников
        query(page)
        {
            if (page === undefined) {
                page = 0
            }
            this.page = page
            this.sync({
                data: {ids:this.ids[page]},
                method: 'search',
                then: response => {
                    this.result = response.items
                    this.injectBlocks()
                    if (response.items && response.items.length) {
                        let town = this.getValueNames(this.form.town)
                        let dest = this.getValueNames(this.form.dest)
                        let name = 'Речные круизы: '

                        if (town) {
                            name += town
                        }
                        if (dest) {
                            name += ' > ' + dest
                        }

                        let preset = {
                            name: name,
                            type: 'cruise',
                            d1: this.form.date_1,
                            d2: this.form.date_2,
                            t1: this.form.town.value,
                            t2: this.form.dest.value,
                            days: this.form.days.value,
                            ship: this.form.ship.value
                        }

                        SearchApi.onSearch(JSON.stringify(preset))
                    }
                }
            })
        },
        getValueNames(entity) {
            let names = []
            for (let i in entity.value) {
                for (let ii in entity.options) {
                    let id = parseInt(entity.options[ii].id)
                    if (id === parseInt(entity.value[i])) {
                        names.push(entity.options[ii].name)
                    }
                }
            }
            return names.join(', ')
        },
        injectBlocks()
        {
            for (let i in this.blocks) {
                let block = this.blocks[i]
                let sequence = block.sequence // Последовательность
                let markers = sequence.split(',')
                for (let ii in markers) {
                    this.putBlock(block.html, markers[ii])
                }
            }
        },
        putBlock(block, marker) {
            if (/^\+/.test(marker)) {
                let m = parseInt(marker);
                m--;
                if (this.result[m + 1]) {
                    this.result.splice(m + 1, 0, { injection:block })
                }
            }
            else {
                let m = parseInt(marker);
                let pp = this.per_page
                let page = this.page
                let ip = Math.ceil(m / pp)
                if (page === ip) {
                    let ia = pp - (ip * pp - m);
                    ia--;
                    if (this.result[ia + 1]) {
                        this.result.splice(ia + 1, 0, { injection:block })
                    }
                }
            }
        },
        // Получить опции из пресета
        getFilterOptions(callback)
        {
            if (this.preset) {
                let preset = JSON.parse(this.preset)
                this.form.date_1 = preset.d1
                this.form.date_2 = preset.d2
                this.form.town.value = preset.t1
                this.form.dest.value = preset.t2
                this.form.days.value = preset.days
                this.form.ship.value = preset.ship

                callback()
                return
            }
            let search_preset = $('meta[name="search-preset"]')
            if (!search_preset.length) {
                return
            }

            search_preset = JSON.parse(search_preset.attr('content'))

            if (search_preset.d1) {
                this.form.date_1 = search_preset.d1
            }
            if (search_preset.d2) {
                this.form.date_2 = search_preset.d2
            }
            if (parseInt(search_preset.t1)) {
                this.form.town.value = [parseInt(search_preset.t1)]
            }
            if (parseInt(search_preset.t2)) {
                this.form.dest.value = [parseInt(search_preset.t2)]
            }
            if (parseInt(search_preset.d)) {
                this.form.days.value = [parseInt(search_preset.d)]
            }
            if (parseInt(search_preset.s)) {
                this.form.ship.value = [parseInt(search_preset.s)]
            }
            
            callback()
        },
        // Преобразовать объект в массив
        objToArray(obj, sort)
        {
            let $return = []
            for (let i in obj) {
                $return.push({id:i,name:obj[i]})
            }
            if (sort) {
                $return = this.sortOptions($return)
            }
            return $return
        },
        // Оставить только уникальные записи массива
        uniqueArr(arr)
        {
            let obj = {}
            for (let i = 0; i < arr.length; i++) {
                let str = arr[i]
                obj[str] = true
            }
            return Object.keys(obj)
        },
        // После пагинации двигать вверх
        scrollTop()
        {
            let pos = $('.search-widget').offset().top - 100
            $('body, html').animate({scrollTop: pos}, 300)
        },
        // При нажатии на кнопки пагинации
        goPage(page)
        {
            if (this.ajaxQueryProcess) {
                return
            }
            if (page > this.pages_count - 1) {
                return
            }
            if (page < 0) {
                return
            }
            this.query(page)
            this.scrollTop()
        },
        // Сортировать опции dropdown
        sortOptions(options)
        {
            options.sort(function(a, b) {
                if (a.name > b.name) {
                    return 1
                }
                if (a.name < b.name) {
                    return -1
                }
                return 0
            })
            return options
        },
        ym(target)
        {
            if (typeof window['ym'] !== 'function') {
                return null;
            }
            ym(13605125,'reachGoal', target)
        },
        getSearchPreset() {
            // Собираем текущие параметры поиска в объект
            return {
                d1: this.form.date_1,
                d2: this.form.date_2,
                t1: this.form.town.value,
                t2: this.form.dest.value,
                days: this.form.days.value,
                ship: this.form.ship.value
            }
        },
        getSearchLink() {
            // Генерируем ссылку с hash (lz-string compress)
            const compressed = LZString.compressToEncodedURIComponent(JSON.stringify(this.getSearchPreset()))
            return `${window.location.origin}${window.location.pathname}#s=${compressed}`
        },
        async copySearchLink() {
            const link = this.getSearchLink()
            clipboardCopy(link)
                .then(() => {
                    this.copySuccess = true
                    setTimeout(() => { this.copySuccess = false }, 1500)
                })
                .catch(e => {
                    console.error('Ошибка копирования ссылки:', e)
                    alert('Ошибка копирования: ' + (e && e.message ? e.message : e))
                })
        },
        applyDateOverrides(overrides) {
            console.log('applyDateOverrides вызван с:', overrides)
            
            // Парсим переопределения дат в формате |n или |n-n2
            if (!overrides || overrides.trim() === '') {
                console.log('overrides пустые, выходим')
                return
            }
            
            let parts = overrides.split('-')
            let daysFrom = parseInt(parts[0])
            let daysTo = parts.length > 1 ? parseInt(parts[1]) : null
            
            console.log('daysFrom:', daysFrom, 'daysTo:', daysTo)
            
            // Если первое число невалидное, игнорируем
            if (isNaN(daysFrom)) {
                console.log('daysFrom невалидное, выходим')
                return
            }
            
            // Если есть второе число и оно валидное
            if (daysTo !== null && !isNaN(daysTo)) {
                // Переопределяем обе даты
                let newDate1 = this.calculateDateFromToday(daysFrom)
                let newDate2 = this.calculateDateFromToday(daysTo)
                this.form.date_1 = newDate1
                this.form.date_2 = newDate2
                console.log('Переопределены обе даты:', newDate1, newDate2)
            } else {
                // Переопределяем только дату от
                let newDate1 = this.calculateDateFromToday(daysFrom)
                this.form.date_1 = newDate1
                console.log('Переопределена только дата от:', newDate1)
            }
            
            console.log('Текущие значения формы:', this.form.date_1, this.form.date_2)
        },
        calculateDateFromToday(days) {
            let today = new Date()
            let targetDate = new Date(today.getTime() + (days * 24 * 60 * 60 * 1000))
            
            let dd = targetDate.getDate()
            if (dd < 10) {
                dd = '0' + dd
            }
            let mm = targetDate.getMonth() + 1
            if (mm < 10) {
                mm = '0' + mm
            }
            let yyyy = targetDate.getFullYear()
            
            return dd + '.' + mm + '.' + yyyy
        },
        checkAndApplyDateOverrides() {
            const hash = window.location.hash;
            if (hash && hash.startsWith('#s=') && hash.includes('|')) {
                const parts = hash.substring(3).split('|');
                if (parts.length > 1) {
                    const overrides = parts[1];
                    this.applyDateOverrides(overrides);
                    console.log('Переопределения дат применены из URL:', overrides);
                }
            }
        }
    }
}
</script>
