/**
 * Animated outer-space parallax starfield + cosmic nebula backdrop
 * and two-finger touchpad pan/orbit + pinch-to-zoom controls for MapLibre 3D Globes.
 */

const STAR_COLORS = ['#F8FAFC', '#E0F2FE', '#BAE6FD', '#C7D2FE', '#FDE68A'];

function buildStarLayers(width, height) {
    const area = Math.max(320 * 240, width * height);
    const total = Math.min(260, Math.max(110, Math.round(area / 5200)));
    const stars = [];

    for (let i = 0; i < total; i += 1) {
        const tierRoll = (i * 37) % 100;
        const depth = tierRoll < 55 ? 0.18 : (tierRoll < 86 ? 0.42 : 0.78);
        const radius = depth < 0.25
            ? 0.55 + ((i * 19) % 45) / 100
            : (depth < 0.5 ? 1.0 + ((i * 23) % 60) / 100 : 1.55 + ((i * 29) % 85) / 100);

        stars.push({
            u: ((i * 7919 + 104729) % 10000) / 10000,
            v: ((i * 6271 + 88177) % 10000) / 10000,
            depth,
            radius,
            color: STAR_COLORS[i % STAR_COLORS.length],
            twinkleSpeed: 0.0012 + ((i * 13) % 25) * 0.00011,
            twinklePhase: (i * 1.37) % (Math.PI * 2),
            flare: depth > 0.7 && i % 4 === 0,
        });
    }

    return stars;
}

export function attachSpaceStarfield(map, container) {
    if (!container || typeof document === 'undefined') {
        return null;
    }

    const canvas = document.createElement('canvas');
    canvas.className = 'fc-space-starfield';
    canvas.setAttribute('aria-hidden', 'true');
    container.insertBefore(canvas, container.firstChild);

    let ctx = null;
    try {
        ctx = canvas.getContext('2d');
    } catch {
        ctx = null;
    }
    if (!ctx) {
        return null;
    }

    let width = Math.max(1, container.clientWidth || 640);
    let height = Math.max(1, container.clientHeight || 480);
    let stars = buildStarLayers(width, height);
    let rafId = null;
    let parallaxX = 0;
    let parallaxY = 0;
    let targetParallaxX = 0;
    let targetParallaxY = 0;

    const syncSize = () => {
        const dpr = Math.min(2, window.devicePixelRatio || 1);
        width = Math.max(1, container.clientWidth || 640);
        height = Math.max(1, container.clientHeight || 480);
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        stars = buildStarLayers(width, height);
    };

    const syncCameraParallax = () => {
        try {
            const center = map.getCenter?.();
            const bearing = Number(map.getBearing?.() || 0);
            const pitch = Number(map.getPitch?.() || 0);
            if (center) {
                targetParallaxX = -center.lng * 4.2 - bearing * 1.8;
                targetParallaxY = center.lat * 3.6 + pitch * 1.4;
            }
        } catch {
            // Ignore before map transform is ready
        }
    };

    syncSize();
    syncCameraParallax();
    map.on?.('move', syncCameraParallax);

    let resizeObserver = null;
    if (typeof ResizeObserver !== 'undefined') {
        resizeObserver = new ResizeObserver(syncSize);
        resizeObserver.observe(container);
    }

    const renderFrame = (now) => {
        if (document.visibilityState !== 'hidden') {
            parallaxX += (targetParallaxX - parallaxX) * 0.14;
            parallaxY += (targetParallaxY - parallaxY) * 0.14;

            const driftX = now * 0.008;
            const driftY = Math.sin(now * 0.00025) * 14;

            const bgGrad = ctx.createRadialGradient(
                width * 0.52,
                height * 0.48,
                Math.min(width, height) * 0.08,
                width * 0.5,
                height * 0.5,
                Math.max(width, height) * 0.85
            );
            bgGrad.addColorStop(0, '#071024');
            bgGrad.addColorStop(0.55, '#040814');
            bgGrad.addColorStop(1, '#02040A');
            ctx.fillStyle = bgGrad;
            ctx.fillRect(0, 0, width, height);

            const neb1X = ((width * 0.28 + (parallaxX + driftX) * 0.12) % (width * 1.4) + width * 1.4) % (width * 1.4) - width * 0.2;
            const neb1Y = height * 0.32 + Math.sin(now * 0.0004) * 24;
            const neb1 = ctx.createRadialGradient(neb1X, neb1Y, 10, neb1X, neb1Y, Math.max(width, height) * 0.42);
            neb1.addColorStop(0, 'rgba(56, 189, 248, 0.11)');
            neb1.addColorStop(0.5, 'rgba(14, 116, 144, 0.05)');
            neb1.addColorStop(1, 'rgba(2, 4, 10, 0)');
            ctx.fillStyle = neb1;
            ctx.fillRect(0, 0, width, height);

            const neb2X = ((width * 0.74 + (parallaxX - driftX * 0.7) * 0.18) % (width * 1.4) + width * 1.4) % (width * 1.4) - width * 0.2;
            const neb2Y = height * 0.66 + Math.cos(now * 0.00035) * 22;
            const neb2 = ctx.createRadialGradient(neb2X, neb2Y, 10, neb2X, neb2Y, Math.max(width, height) * 0.38);
            neb2.addColorStop(0, 'rgba(129, 140, 248, 0.11)');
            neb2.addColorStop(0.55, 'rgba(59, 130, 246, 0.04)');
            neb2.addColorStop(1, 'rgba(2, 4, 10, 0)');
            ctx.fillStyle = neb2;
            ctx.fillRect(0, 0, width, height);

            for (let i = 0; i < stars.length; i += 1) {
                const s = stars[i];
                const rawX = s.u * width + (parallaxX + driftX) * s.depth;
                const rawY = s.v * height + (parallaxY + driftY) * s.depth;
                const x = ((rawX % width) + width) % width;
                const y = ((rawY % height) + height) % height;
                const alpha = 0.35 + 0.65 * (0.5 + 0.5 * Math.sin(now * s.twinkleSpeed + s.twinklePhase));

                ctx.globalAlpha = alpha;
                ctx.fillStyle = s.color;
                ctx.beginPath();
                ctx.arc(x, y, s.radius, 0, Math.PI * 2);
                ctx.fill();

                if (s.flare && alpha > 0.72) {
                    ctx.globalAlpha = alpha * 0.28;
                    ctx.beginPath();
                    ctx.arc(x, y, s.radius * 2.8, 0, Math.PI * 2);
                    ctx.fill();
                }
            }
            ctx.globalAlpha = 1;
        }
        rafId = requestAnimationFrame(renderFrame);
    };

    rafId = requestAnimationFrame(renderFrame);

    const cleanup = () => {
        if (rafId) cancelAnimationFrame(rafId);
        if (resizeObserver) resizeObserver.disconnect();
        map.off?.('move', syncCameraParallax);
        map.off?.('remove', cleanup);
        canvas.remove();
    };

    map.on?.('remove', cleanup);
    return { canvas, destroy: cleanup };
}

export function attachTrackpadControls(map, container) {
    if (!container || !map || typeof container.addEventListener !== 'function') {
        return null;
    }

    const onWheel = (event) => {
        if (event.ctrlKey || event.metaKey) {
            event.preventDefault();
            event.stopPropagation();
            if (typeof map.getZoom === 'function' && typeof map.zoomTo === 'function') {
                const zoomDelta = -event.deltaY * 0.01;
                const targetZoom = Math.min(17.5, Math.max(1.8, map.getZoom() + zoomDelta));
                map.zoomTo(targetZoom, { duration: 0 });
            }
            return;
        }

        const dx = Number(event.deltaX) || 0;
        const dy = Number(event.deltaY) || 0;
        if (dx === 0 && dy === 0) {
            return;
        }

        event.preventDefault();
        event.stopPropagation();

        if (typeof map.panBy === 'function') {
            map.fire('fc-user-pan');
            map.panBy([dx, dy], { animate: false });
        }
    };

    container.addEventListener('wheel', onWheel, { passive: false, capture: true });
    map.on?.('remove', () => {
        container.removeEventListener('wheel', onWheel, { capture: true });
    });

    return { destroy: () => container.removeEventListener('wheel', onWheel, { capture: true }) };
}

