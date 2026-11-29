/**
 * Shared formatting utilities for KPI components.
 */

/**
 * Format a numeric value based on a display format type.
 *
 * @param {number|string} value
 * @param {'number'|'currency'|'percent'|'duration'} format
 * @param {string} currency
 * @returns {string}
 */
export function formatValue(value, format = 'number', currency = 'RON') {
    if (value === null || value === undefined || value === '') {
        return '—'
    }

    const num = parseFloat(value)

    if (isNaN(num)) {
        return '—'
    }

    switch (format) {
        case 'currency':
            return `${decimal(num, 2)} ${currency}`

        case 'percent':
            return `${decimal(num, 2)}%`

        case 'duration': {
            const totalSeconds = Math.round(num)
            const minutes = Math.floor(totalSeconds / 60)
            const seconds = totalSeconds % 60
            return `${minutes}:${String(seconds).padStart(2, '0')}`
        }

        case 'number':
        default:
            return decimal(num, 0, 2)
    }
}

/**
 * Romanian number format: comma decimals, dot thousands ("1.299,92") - the dot is forced even for 4-digit numbers.
 */
export function decimal(num, minDigits = 0, maxDigits = minDigits) {
    return new Intl.NumberFormat('ro-RO', {
        minimumFractionDigits: minDigits,
        maximumFractionDigits: maxDigits,
        useGrouping: 'always',
    }).format(num)
}

/**
 * Format a delta percentage value for display.
 *
 * @param {number|null} delta
 * @returns {string}
 */
export function formatDelta(delta) {
    if (delta === null || delta === undefined || isNaN(delta)) {
        return '—'
    }

    const rounded = Math.round(Math.abs(delta) * 10) / 10
    const sign    = rounded === 0 ? '' : (delta > 0 ? '+' : '−')

    return `${sign}${decimal(rounded, 1)}%`
}

/**
 * Text colour class (defined in tool.css, with dark theme) for a delta value.
 *
 * @param {number|null} delta
 * @param {boolean} inverse  - when true, negative delta is good (e.g. bounce rate)
 * @returns {string}
 */
export function deltaColorClass(delta, inverse = false) {
    if (delta === null || delta === undefined || isNaN(delta)) {
        return 'nar-text-muted'
    }

    const isGood = inverse ? delta < 0 : delta >= 0

    return isGood ? 'nar-text-good' : 'nar-text-bad'
}
