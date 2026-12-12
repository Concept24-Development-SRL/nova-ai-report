/* Formatări comune pentru sfera interesului (română). */
const nf = new Intl.NumberFormat('ro-RO')
const nf1 = new Intl.NumberFormat('ro-RO', { maximumFractionDigits: 1 })

export const fmtInt = v => (v === null || v === undefined ? '–' : nf.format(Math.round(v)))
export const fmtNum = v => (v === null || v === undefined ? '–' : nf1.format(v))
export const fmtPct = v => (v === null || v === undefined ? '–' : (v * 100).toFixed(2).replace('.', ',') + '%')
export const fmtShare = v => (v === null || v === undefined ? '–' : Math.round(v * 100) + '%')
export const fmtSigned = v => {
    if (v === null || v === undefined) return '–'
    const r = Math.round(v)
    return (r > 0 ? '+' : (r < 0 ? '−' : '')) + Math.abs(r) + '%'
}
export const fmtMoney = v => (v === null || v === undefined ? '–' : nf.format(Math.round(v)) + ' lei')
export const fmtDate = d => { try { const [y, m, day] = d.split('-'); return `${day}.${m}.${y}` } catch (e) { return d } }
export const fmtDay = d => { try { const [, m, day] = d.split('-'); return `${day}.${m}` } catch (e) { return d } }
export const dimLabel = d => ({ category: 'categorie', attribute_value: 'atribut', brand: 'brand' }[d] ?? d)
export const capital = s => (s ? s.charAt(0).toUpperCase() + s.slice(1) : s)
export const trendClass = n => ({ up: 'is-up', down: 'is-down' }[n?.trend_status] ?? '')
export const fmtTrend = n => (n.trend_status === 'new' ? 'nou' : fmtSigned(n.trend))
export const signClass = v => (v === null || v === undefined ? '' : (v >= 10 ? 'is-up' : (v <= -10 ? 'is-down' : '')))

export const LANGS = { ro: 'română', en: 'engleză', hu: 'maghiară', de: 'germană', fr: 'franceză', it: 'italiană', es: 'spaniolă', bg: 'bulgară', ru: 'rusă', uk: 'ucraineană', pl: 'poloneză', tr: 'turcă' }
export const langName = c => LANGS[c] ?? c
export const DAYS = ['luni', 'marți', 'miercuri', 'joi', 'vineri', 'sâmbătă', 'duminică']

export function novaUrl(path) {
    try { return typeof Nova.url === 'function' ? Nova.url(path) : path } catch (e) { return path }
}

export function hasAtlas() {
    return typeof window !== 'undefined' && !!window.C24VoiceAssistant && typeof window.C24VoiceAssistant.ask === 'function'
}

export function askAtlas(q) {
    if (hasAtlas() && q) window.C24VoiceAssistant.ask(q)
}

export function sparkPath(arr, w, h, area = false) {
    const pts = (arr && arr.length > 1 ? arr : [0, 0]).map(Number)
    const mn = Math.min(...pts), mx = Math.max(...pts), sp = mx - mn || 1
    const d = pts.map((v, i) => `${i ? 'L' : 'M'}${(i * w / (pts.length - 1)).toFixed(1)} ${(h - 3 - (v - mn) / sp * (h - 6)).toFixed(1)}`).join(' ')
    return area ? `${d} L${w} ${h} L0 ${h} Z` : d
}

/** Perioada din cerere: cea aleasă sus în Analist BI (`from`/`to`) sau, pe cardul de pe tablou, ultimele 7 / 30 / 90 de zile. */
export const periodParams = params => (params.from ? { date_from: params.from, date_to: params.to } : { days: params.days })

/** Cere o secțiune de detaliu (încărcată la cerere); întoarce `data` sau null la eroare / indisponibil. */
export async function fetchDetail(section, params, node = null) {
    try {
        const r = await Nova.request().get('/nova-vendor/nova-ai-report/kpi/interests/detail', {
            params: { section, ...periodParams(params), device: params.device, visitor: params.visitor, ...(node ? { node } : {}) },
        })
        return r.data?.available === false ? null : r.data
    } catch (e) {
        return null
    }
}

/** Agregatul „Profilele clienților” (cu filtrul opțional pe un interes); întoarce `data` sau null la eroare / indisponibil. */
export async function fetchCustomers(interest = null) {
    try {
        const r = await Nova.request().get('/nova-vendor/nova-ai-report/customer-profiles/aggregate', {
            params: interest ? { dimension: interest.dimension, dim_key: interest.dim_key } : {},
        })
        return r.data?.available === false ? null : r.data
    } catch (e) {
        return null
    }
}
