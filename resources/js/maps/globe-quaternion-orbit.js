export const ASEAN_CAMERA = { center: [109.5, 4.2], zoom: 3.8, bearing: 0, pitch: 0 };

export function attachQuaternionOrbit(map) {
    const canvas = map.getCanvasContainer();
    const events = new AbortController();
    const enablePan = () => {
        map.dragPan.enable();
        map.scrollZoom.disable();
    };

    canvas.addEventListener('wheel', (event) => {
        event.preventDefault();
        event.stopImmediatePropagation();
        const scale = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? 160 : 1;
        if (event.ctrlKey || event.metaKey) {
            const rect = canvas.getBoundingClientRect();
            const around = map.unproject([event.clientX - rect.left, event.clientY - rect.top]);
            map.zoomTo(map.getZoom() - event.deltaY * scale * 0.009, { duration: 0, around });
        } else if (event.deltaX || event.deltaY) {
            map.fire('fc-user-pan');
            map.panBy([event.deltaX * scale, event.deltaY * scale], { animate: false });
        }
    }, { capture: true, passive: false, signal: events.signal });
    map.once('remove', () => events.abort());
    enablePan();
    return enablePan;
}
