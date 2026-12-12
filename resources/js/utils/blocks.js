import axios from 'axios'
import { segmentKey } from './segment.js'

/**
 * Filele din Analytics se afișează întregi; în Roluri, fiecare rând arată doar blocurile lui (`only`).
 * Un bloc se cere cu cheia lui („menu”) sau cu cheia și o valoare („funnel:checkout”, „ranking:awaited”).
 */
export const blockFilter = (props) => (key) => !props.only || props.only.some((item) => item.split(':')[0] === key)

/** Valorile cerute pentru o cheie: blockValues(props, 'funnel') → ['checkout', …]; listă goală = toate. */
export const blockValues = (props, key) => (props.only ?? []).filter((item) => item.startsWith(`${key}:`)).map((item) => item.slice(key.length + 1))

const cache = new Map()

/**
 * Același răspuns pentru aceeași cerere, 60 de secunde: pagina unui rol cere un endpoint o singură dată, oricâte rânduri îl folosesc.
 * ponytail: un Map pe pagină, fără invalidare; o cerere eșuată iese din cache.
 */
export function cachedGet(url, config = {}) {
    const [path, query = ''] = url.split('?')
    const params = { ...Object.fromEntries(new URLSearchParams(query)) }
    Object.entries(config.params ?? {}).forEach(([name, value]) => {
        if (value !== undefined && value !== null) {
            params[name] = String(value)
        }
    })
    // Aceeași cheie pentru „?date_from=…” în adresă și pentru { params }: filele le folosesc pe amândouă.
    const key = `${path}|${JSON.stringify(Object.keys(params).sort().map((name) => [name, params[name]]))}|${segmentKey.value}`
    const hit = cache.get(key)

    if (hit && Date.now() - hit.at < 60000) {
        return hit.promise
    }

    const client = typeof Nova !== 'undefined' ? Nova.request() : axios
    const promise = client.get(url, config).catch((error) => {
        cache.delete(key)
        throw error
    })
    cache.set(key, { at: Date.now(), promise })

    return promise
}
