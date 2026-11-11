import { reactive, computed } from 'vue'

/**
 * Segmentul raportului (dispozitiv, vizitatori, sursă / mediu): o singură stare comună, păstrată la schimbarea
 * tab-ului (și în sessionStorage). Parametrii pleacă prin interceptorul de cereri al tab-urilor, doar către
 * endpoint-urile care îi pot aplica corect (interogări pe kpi_events / kpi_sessions); rollup-urile îi ignoră.
 */

const STORAGE_KEY = 'nar-segment'

/**
 * Tab-urile cu bara activă (`full`) aplică segmentul la tot ce afișează; ce nu se poate segmenta (costurile campaniilor,
 * clienții din comenzi, rollup-urile din „Produse”, în afară de rata de click în liste) spune asta chiar lângă bloc. Tab-urile pe rollup-uri fără aceste dimensiuni: `none`.
 */
export const SEGMENT_SCOPE = {
    realtime: 'full',
    search: 'full',
    events: 'full',
    acquisition: 'full',
    ux: 'full',
    retention: 'full',
    pages: 'full',
    overview: 'none',
    sales: 'none',
    traffic: 'none',
    products: 'full',
    funnels: 'none',
    'bi-agent': 'none',
}

const DEVICES = ['desktop', 'mobile', 'tablet']
const VISITORS = ['new', 'returning']

function load() {
    try {
        const saved = JSON.parse(window.sessionStorage.getItem(STORAGE_KEY) ?? '{}')

        return {
            device: DEVICES.includes(saved.device) ? saved.device : 'all',
            visitors: VISITORS.includes(saved.visitors) ? saved.visitors : 'all',
            source: typeof saved.source === 'string' ? saved.source : '',
        }
    } catch (e) {
        return { device: 'all', visitors: 'all', source: '' }
    }
}

export const segment = reactive({ ...load(), tab: 'overview' })

export const scope = computed(() => SEGMENT_SCOPE[segment.tab] ?? 'none')

/** Segmentul se aplică acum datelor afișate (tab-ul îl suportă; la Pagini, doar cu detaliul deschis). */
export const applicable = computed(() => scope.value === 'full')

export const isActive = computed(() => segment.device !== 'all' || segment.visitors !== 'all' || segment.source !== '')

export function persistSegment() {
    try {
        window.sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ device: segment.device, visitors: segment.visitors, source: segment.source }))
    } catch (e) { /* fără stocare: segmentul rămâne doar în pagină */ }
}

export function resetSegment() {
    segment.device = 'all'
    segment.visitors = 'all'
    segment.source = ''
    persistSegment()
}

/** Parametrii cererii (`seg_*`); gol cât segmentul e inactiv. */
export function segmentParams() {
    const params = {}

    if (segment.device !== 'all') { params.seg_device = segment.device }
    if (segment.visitors !== 'all') { params.seg_visitors = segment.visitors }
    if (segment.source !== '') {
        const [source, medium] = segment.source.split('|')
        params.seg_source = source
        params.seg_medium = medium
    }

    return params
}

/** Cheia care schimbă `dateRange`-ul transmis tab-urilor, ca ele să reîncarce datele când se schimbă segmentul. */
export const segmentKey = computed(() => (scope.value === 'none' ? '' : JSON.stringify(segmentParams())))

const API = '/nova-vendor/nova-ai-report/'
let installed = false

/** Adaugă `seg_*` la o cerere către API-ul raportului, doar unde segmentul se aplică (nu la BI Agent și nu la opțiunile barei). */
function addSegmentParams(config) {
    const url = String(config.url ?? '')

    if (applicable.value && url.includes(API) && !url.includes('bi-agent') && !url.includes('segments/')) {
        config.params = { ...segmentParams(), ...(config.params ?? {}) }
    }

    return config
}

/**
 * `Nova.request()` creează de fiecare dată o instanță axios nouă, deci un interceptor pus pe una nu l-ar vedea
 * celelalte: înfășurăm `Nova.request` ca fiecare instanță creată să primească interceptorul.
 */
export function installSegmentInterceptor() {
    if (installed || typeof Nova === 'undefined') { return }

    const original = Nova.request.bind(Nova)

    Nova.request = (options = null) => {
        const instance = original(null)
        instance.interceptors.request.use(addSegmentParams)

        return options != null ? instance(options) : instance
    }
    installed = true
}

export function removeSegmentInterceptor() {
    if (installed && typeof Nova !== 'undefined') {
        delete Nova.request
    }
    installed = false
}
