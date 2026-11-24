import versor from 'versor';

export const ASEAN_CAMERA = { center: [109.5, 4.2], zoom: 3.8, bearing: 0, pitch: 15 };

export function orbitQuaternion(orientation, horizontal, vertical) {
    return versor.multiply(orientation, versor([0, vertical, horizontal]));
}

export function globeCameraAngles(orientation) {
    const [bearing, lat, lng] = versor.rotation(orientation);
    return { center: [lng, lat], bearing };
}

export function attachQuaternionOrbit(map) {
    const canvas = map.getCanvasContainer();
    let orientation;
    let drag;
    let enabled = false;
    let movedAt = -Infinity;
    const sync = () => {
        const { lng, lat } = map.getCenter();
        orientation = versor([map.getBearing(), lat, lng]);
    };

    const rotate = (dx, dy) => {
        const degreesPerPixel = 0.22 * 2 ** (3.8 - map.getZoom());
        orientation = orbitQuaternion(orientation, -dx * degreesPerPixel, dy * degreesPerPixel);
        map.jumpTo(globeCameraAngles(orientation), { fcQuaternion: true });
    };

    const onDown = (event) => {
        if (!enabled || event.pointerType !== 'mouse' || event.button !== 0 || event.target !== map.getCanvas()) return;
        map.stop();
        sync();
        drag = { id: event.pointerId, x: event.clientX, y: event.clientY, moved: false };
    };
    const onMove = (event) => {
        if (!enabled || drag?.id !== event.pointerId) return;
        const dx = event.clientX - drag.x;
        const dy = event.clientY - drag.y;
        if (!drag.moved && Math.hypot(dx, dy) < 3) return;
        drag = { ...drag, moved: true, x: event.clientX, y: event.clientY };
        rotate(dx, dy);
    };
    const onUp = (event) => {
        if (drag?.id !== event.pointerId) return;
        if (drag.moved) movedAt = performance.now();
        drag = null;
    };
    const onClick = (event) => {
        if (enabled && performance.now() - movedAt < 120) event.stopImmediatePropagation();
    };
    const onWheel = (event) => {
        if (!enabled) return;
        event.preventDefault();
        event.stopImmediatePropagation();
        const scale = event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? 160 : 1;
        if (event.ctrlKey || event.metaKey) {
            map.setZoom(map.getZoom() - event.deltaY * scale * 0.009);
            return;
        }
        rotate(-event.deltaX * scale, -event.deltaY * scale);
    };

    const events = new AbortController();
    const options = { signal: events.signal };
    canvas.addEventListener('pointerdown', onDown, options);
    window.addEventListener('pointermove', onMove, options);
    window.addEventListener('pointerup', onUp, options);
    window.addEventListener('pointercancel', onUp, options);
    canvas.addEventListener('click', onClick, { ...options, capture: true });
    canvas.addEventListener('wheel', onWheel, { ...options, capture: true, passive: false });
    map.on('moveend', (event) => { if (!event.fcQuaternion) sync(); });
    map.once('remove', () => events.abort());
    sync();

    return (active) => {
        enabled = active;
        drag = null;
        sync();
        if (active) {
            map.dragPan.disable();
            map.scrollZoom.disable();
        } else {
            map.dragPan.enable();
            map.scrollZoom.enable();
        }
    };
}
