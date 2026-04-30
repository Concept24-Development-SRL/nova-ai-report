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
            return new Intl.NumberFormat('ro-RO', {
                style: 'currency',
                currency,
                minimumFractionDigits: 2,
                maximumFractionDigits: 2,
            }).format(num)

        case 'percent':
            return num.toFixed(2) + '%'

        case 'duration': {
            const totalSeconds = Math.round(num)
            const minutes = Math.floor(totalSeconds / 60)
            const seconds = totalSeconds % 60
            return `${minutes}:${String(seconds).padStart(2, '0')}`
        }

        case 'number':
        default:
            return new Intl.NumberFormat('ro-RO').format(num)
    }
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

    const sign = delta >= 0 ? '+' : '−'
    const abs = Math.abs(delta).toFixed(1)

    return `${sign}${abs}%`
}

/**
 * Return Tailwind color classes for a delta value.
 *
 * @param {number|null} delta
 * @param {boolean} inverse  — when true, negative delta is good (e.g. bounce rate)
 * @returns {string}
 */
export function deltaColorClass(delta, inverse = false) {
    if (delta === null || delta === undefined || isNaN(delta)) {
        return 'text-gray-400 dark:text-gray-500'
    }

    const positive = delta >= 0
    const isGood = inverse ? !positive : positive

    return isGood
        ? 'text-green-600 dark:text-green-400'
        : 'text-red-600 dark:text-red-400'
}
