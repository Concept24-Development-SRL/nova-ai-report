import { ref, readonly } from 'vue'

/*
 * Tema tab-urilor KPI: urmărește clasa `dark` de pe <html> (Nova) și dă graficelor aceleași culori ca tokenii din
 * tool.css (.isf / .nar-k). Chart.js nu citește variabile CSS, deci paleta e repetată aici, cu aceleași valori.
 */
const dark = ref(false)

if (typeof document !== 'undefined') {
    const root = document.documentElement
    const sync = () => { dark.value = root.classList.contains('dark') }

    sync()
    new MutationObserver(sync).observe(root, { attributes: true, attributeFilter: ['class'] })
}

export const isDark = readonly(dark)

const LIGHT = {
    accent: '#2563EB', warm: '#D97706', slate: '#64748B', text: '#0F172A', mut: '#475569', line: '#E2E8F0',
    tip: 'rgba(255,255,255,.97)', tipLine: '#CBD5E1', series: ['#2563EB', '#D97706', '#64748B', '#1D4ED8', '#B45309', '#94A3B8', '#0EA5E9', '#92400E'],
}
const DARK = {
    accent: '#4EA8FF', warm: '#F5A524', slate: '#C9D6EA', text: '#E6EDF7', mut: '#9FB0C9', line: '#1F2B44',
    tip: 'rgba(7,12,23,.94)', tipLine: '#2A3A57', series: ['#4EA8FF', '#F5A524', '#C9D6EA', '#8CC4FF', '#F5C46B', '#8EA3C2', '#7DB8FF', '#B7D7FF'],
}

export function palette() {
    return dark.value ? DARK : LIGHT
}

/** Familia de font a CMS-ului (Nova), citită de pe <body>: graficele nu folosesc alt font. */
function fontFamily() {
    try { return getComputedStyle(document.body).fontFamily || 'sans-serif' } catch (e) { return 'sans-serif' }
}

/** Setări comune Chart.js: legendă, tooltip și font după tokeni. */
export function chartBase() {
    const p = palette()
    const family = fontFamily()

    return {
        font: { family, size: 12 },
        legendLabels: { color: p.mut, boxWidth: 12, padding: 16, font: { family: family, size: 12 } },
        tooltip: {
            backgroundColor: p.tip, titleColor: p.text, bodyColor: p.mut, borderColor: p.tipLine, borderWidth: 1, padding: 10,
            titleFont: { family: family }, bodyFont: { family: family },
        },
        tick: { color: p.mut, font: { family: family, size: 11 } },
        grid: p.line,
    }
}
