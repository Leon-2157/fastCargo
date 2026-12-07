export function statusRegion(scope = document.body) {
    let region = scope.querySelector(':scope > [data-fc-status-region]');
    if (!region) {
        region = document.createElement('div');
        region.className = 'sr-only';
        region.setAttribute('role', 'status');
        region.dataset.fcStatusRegion = '';
        scope.append(region);
    }
    return region;
}

export function announceStatus(message, scope = document.body) {
    const region = statusRegion(scope);
    region.textContent = '';
    requestAnimationFrame(() => { region.textContent = message; });
}
