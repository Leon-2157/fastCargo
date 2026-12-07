export function sameOriginUrl(value) {
    if (typeof value !== 'string' || !value.trim() || value.trim() === '#') return null;
    try {
        const url = new URL(value, window.location.href);
        if (url.origin === window.location.origin && ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password) {
            return url.href;
        }
    } catch {
        // Ignore malformed URLs from response data.
    }
    return null;
}
