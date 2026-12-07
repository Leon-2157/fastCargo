const STAR_COLORS = ['#F8FAFC', '#E0F2FE', '#BAE6FD', '#C7D2FE'];
let activeInstance = null;

function buildStars(width, isPortal) {
    const isMobile = width < 768;
    const total = isPortal ? (isMobile ? 55 : 130) : (isMobile ? 90 : 220);
    const layerCount = isMobile ? 2 : 3;
    const stars = [];

    for (let i = 0; i < total; i += 1) {
        const layer = i % layerCount;
        const radius = layer === 0
            ? 0.55 + ((i * 19) % 40) / 100
            : layer === 1
                ? 0.95 + ((i * 23) % 55) / 100
                : 1.45 + ((i * 29) % 75) / 100;

        stars.push({
            u: ((i * 7919 + 104729) % 10000) / 10000,
            v: ((i * 6271 + 88177) % 10000) / 10000,
            layer,
            speed: 0.002 + layer * 0.0025,
            radius,
            color: STAR_COLORS[i % STAR_COLORS.length],
            twinkleSpeed: 0.001 + ((i * 17) % 24) * 0.00012,
            twinklePhase: (i * 1.43) % (Math.PI * 2),
        });
    }

    return { stars, isMobile };
}

function drawNebulae(ctx, width, height, now) {
    const specs = [
        [width * 0.24 + Math.sin(now * 0.00018) * (width * 0.05), height * 0.3 + Math.cos(now * 0.00014) * (height * 0.04), 'rgba(56, 189, 248, 0.09)', 'rgba(56, 189, 248, 0.025)', 0.42],
        [width * 0.76 + Math.cos(now * 0.00016) * (width * 0.05), height * 0.68 + Math.sin(now * 0.00015) * (height * 0.04), 'rgba(129, 140, 248, 0.09)', 'rgba(129, 140, 248, 0.025)', 0.4],
    ];
    for (const [x, y, c0, c1, span] of specs) {
        const grad = ctx.createRadialGradient(x, y, 12, x, y, Math.max(width, height) * span);
        grad.addColorStop(0, c0);
        grad.addColorStop(0.55, c1);
        grad.addColorStop(1, 'rgba(2, 4, 10, 0)');
        ctx.fillStyle = grad;
        ctx.fillRect(0, 0, width, height);
    }
}

export function initGlobalStarfield() {
    if (typeof document === 'undefined' || typeof window === 'undefined') return null;
    if (!document.querySelector('[data-global-starfield]')) {
        activeInstance?.destroy();
        return null;
    }
    if (activeInstance && document.body.contains(activeInstance.canvas)) return activeInstance;
    activeInstance?.destroy();

    let canvas = document.querySelector('canvas.fc-global-starfield');
    if (!canvas) {
        canvas = document.createElement('canvas');
        canvas.className = 'fc-global-starfield fixed inset-0 z-0 pointer-events-none';
        canvas.setAttribute('aria-hidden', 'true');
        document.body.insertBefore(canvas, document.body.firstChild);
    }

    let ctx = null;
    try {
        ctx = canvas.getContext('2d');
    } catch {
        ctx = null;
    }
    if (!ctx) return null;

    const isPortal = Boolean(document.body?.dataset?.portalRole);
    const motionPreference = window.matchMedia('(prefers-reduced-motion: reduce)');
    let width = Math.max(1, window.innerWidth || 1024);
    let height = Math.max(1, window.innerHeight || 768);
    let field = buildStars(width, isPortal);
    let rafId = null;

    const syncSize = () => {
        width = Math.max(1, window.innerWidth || 1024);
        height = Math.max(1, window.innerHeight || 768);
        const dpr = Math.min(width < 768 ? 1.5 : 2, window.devicePixelRatio || 1);
        canvas.width = Math.round(width * dpr);
        canvas.height = Math.round(height * dpr);
        canvas.style.width = `${width}px`;
        canvas.style.height = `${height}px`;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        field = buildStars(width, isPortal);
    };

    const drawFrame = (now) => {
        ctx.clearRect(0, 0, width, height);
        if (!field.isMobile) {
            ctx.globalAlpha = isPortal ? 0.45 : 1;
            drawNebulae(ctx, width, height, now);
        }

        for (let i = 0; i < field.stars.length; i += 1) {
            const s = field.stars[i];
            const driftX = motionPreference.matches ? 0 : now * s.speed * (isPortal ? 0.45 : 1);
            const driftY = motionPreference.matches ? 0 : Math.sin(now * 0.0002 + s.layer) * 6;
            const x = (((s.u * width + driftX) % width) + width) % width;
            const y = (((s.v * height + driftY) % height) + height) % height;
            const pulse = motionPreference.matches ? 0.5 : 0.5 + 0.5 * Math.sin(now * s.twinkleSpeed + s.twinklePhase);
            ctx.globalAlpha = isPortal ? 0.14 + 0.26 * pulse : 0.3 + 0.7 * pulse;
            ctx.fillStyle = s.color;
            ctx.beginPath();
            ctx.arc(x, y, s.radius, 0, Math.PI * 2);
            ctx.fill();
        }
        ctx.globalAlpha = 1;
    };

    const stopLoop = () => {
        if (rafId !== null) {
            cancelAnimationFrame(rafId);
            rafId = null;
        }
    };

    const tick = (now) => {
        if (document.visibilityState === 'hidden' || motionPreference.matches) {
            rafId = null;
            return;
        }
        drawFrame(now);
        rafId = requestAnimationFrame(tick);
    };

    const startLoop = () => {
        if (motionPreference.matches) {
            drawFrame(0);
            return;
        }
        if (document.visibilityState !== 'hidden' && rafId === null) {
            rafId = requestAnimationFrame(tick);
        }
    };

    const onVisibilityChange = () => (document.visibilityState === 'hidden' ? stopLoop() : startLoop());
    const onMotionChange = () => {
        stopLoop();
        startLoop();
    };
    const onResize = () => {
        syncSize();
        if (motionPreference.matches || document.visibilityState === 'hidden') drawFrame(0);
    };

    syncSize();
    drawFrame(0);
    startLoop();
    window.addEventListener('resize', onResize, { passive: true });
    document.addEventListener('visibilitychange', onVisibilityChange);
    motionPreference.addEventListener('change', onMotionChange);

    activeInstance = {
        canvas,
        destroy() {
            stopLoop();
            window.removeEventListener('resize', onResize);
            document.removeEventListener('visibilitychange', onVisibilityChange);
            motionPreference.removeEventListener('change', onMotionChange);
            canvas.remove();
            activeInstance = null;
        },
    };
    return activeInstance;
}
