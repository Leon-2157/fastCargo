const scheduled = new WeakSet();

export function scheduleLandingGlobe(container, load = () => import('./landing-globe.js')) {
    if (!container || container.dataset.fcGlobeInit === '1' || scheduled.has(container)) return;
    scheduled.add(container);

    const boot = async () => {
        try {
            if (!container.isConnected) return;
            const { initLandingGlobe } = await load();
            if (container.isConnected) initLandingGlobe({ container });
        } catch (error) {
            console.warn('Landing globe unavailable', error);
        } finally {
            scheduled.delete(container);
        }
    };

    if (window.requestIdleCallback) {
        window.requestIdleCallback(boot, { timeout: 1500 });
    } else {
        window.setTimeout(boot, 100);
    }
}
