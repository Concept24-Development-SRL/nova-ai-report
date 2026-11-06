/**
 * Translation helper for plain JS (templates use Nova's `__()`): reads the translations Nova received from the
 * package service provider. English keys are the fallback when the app language has no entry.
 */
export function t(key, replace) {
    let text = key

    try {
        const map = window.Nova?.config?.('translations') ?? {}
        text = map[key] ?? key
    } catch (e) { /* keep the key */ }

    Object.entries(replace ?? {}).forEach(([name, value]) => {
        text = text.replace(`:${name}`, String(value))
    })

    return text
}
