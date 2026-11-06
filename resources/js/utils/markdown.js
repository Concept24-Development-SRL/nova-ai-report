import { Marked } from 'marked'

const escapeHtml = (s) => String(s ?? '')
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;').replace(/'/g, '&#39;')

/** Doar http(s), mailto, căi relative și ancore; orice altă schemă (javascript:, data:, vbscript: …) e refuzată. */
export function isSafeUrl(href) {
    const url = String(href ?? '').replace(/[\u0000- \u007f-\u009f]/g, '')
    if (url === '') return false
    const scheme = url.match(/^([a-z][a-z0-9+.-]*):/i)
    if (scheme) return ['http', 'https', 'mailto'].includes(scheme[1].toLowerCase())
    // `//extern` (URL relativ la schemă) duce pe alt domeniu: refuzat.
    return !url.startsWith('//')
}

const marked = new Marked({
    gfm: true,
    renderer: {
        html: ({ text }) => escapeHtml(text),
        link({ href, title, tokens }) {
            const text = this.parser.parseInline(tokens)
            if (!isSafeUrl(href)) return text
            const external = /^(https?:)?\/\//i.test(href)
            return `<a href="${escapeHtml(href)}"${title ? ` title="${escapeHtml(title)}"` : ''}${external ? ' target="_blank" rel="noopener noreferrer"' : ''}>${text}</a>`
        },
        image({ href, title, text }) {
            // O imagine se încarcă singură: dintr-un text scris de un vizitator ajuns la model ar scurge date către un domeniu
            // extern. Doar căi relative de pe același domeniu devin <img>; restul: textul alternativ + adresa, ca text.
            if (!isSafeUrl(href) || /^([a-z][a-z0-9+.-]*:|\/\/)/i.test(String(href).trim())) {
                const url = String(href ?? '').trim()

                return escapeHtml(text) + (url ? ` (${escapeHtml(url)})` : '')
            }
            return `<img src="${escapeHtml(href)}" alt="${escapeHtml(text)}"${title ? ` title="${escapeHtml(title)}"` : ''}>`
        },
    },
})

/** Markdown → HTML sigur pentru v-html: HTML-ul brut e escapat, URL-urile periculoase sunt scoase. */
export function renderMarkdown(source, options = {}) {
    return marked.parse(source || '', options)
}
