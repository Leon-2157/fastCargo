export function initEpodTerminal() {
    const form = document.getElementById('epodForm');
    const canvas = document.getElementById('signatureCanvas');
    if (!form || !canvas || form.dataset.fcEpodBound === '1') return;
    form.dataset.fcEpodBound = '1';

    const latInput = document.getElementById('epodLat');
    const lngInput = document.getElementById('epodLng');
    const epodGpsBtn = document.getElementById('epodGpsBtn');
    const epodGpsFeedback = document.getElementById('epodGpsFeedback');
    const submitBtn = document.getElementById('epodSubmitBtn');
    const sigError = document.getElementById('epodSignatureError');

    function showGpsFeedback(message, isError) {
        if (!epodGpsFeedback) return;
        epodGpsFeedback.textContent = message;
        epodGpsFeedback.setAttribute('role', isError ? 'alert' : 'status');
        epodGpsFeedback.className = isError
            ? 'text-xs font-medium rounded-xl px-3 py-2 border border-[#EF4444]/35 bg-[#EF4444]/12 text-[#FCA5A5]'
            : 'text-xs font-medium rounded-xl px-3 py-2 border border-[#22C55E]/35 bg-[#22C55E]/12 text-[#86EFAC]';
    }

    function applyCoords(pos) {
        if (!latInput || !lngInput) return;
        latInput.value = pos.coords.latitude.toFixed(7);
        lngInput.value = pos.coords.longitude.toFixed(7);
        latInput.dispatchEvent(new Event('change'));
        if (epodGpsBtn) {
            showGpsFeedback(epodGpsBtn.getAttribute('data-ok-updated') || 'Device GPS coordinates applied.', false);
        }
    }

    function setGpsLoading(loading) {
        if (!epodGpsBtn) return;
        const label = epodGpsBtn.querySelector('[data-gps-label]');
        epodGpsBtn.disabled = loading;
        if (label) {
            label.textContent = loading
                ? (epodGpsBtn.getAttribute('data-label-loading') || 'Locating...')
                : (epodGpsBtn.getAttribute('data-label-default') || 'GPS');
        }
    }

    epodGpsBtn?.addEventListener('click', () => {
        if (!navigator.geolocation) {
            showGpsFeedback(epodGpsBtn.getAttribute('data-err-unsupported') || 'Geolocation unavailable.', true);
            return;
        }
        setGpsLoading(true);
        navigator.geolocation.getCurrentPosition(
            (pos) => {
                setGpsLoading(false);
                applyCoords(pos);
            },
            (err) => {
                setGpsLoading(false);
                let key = 'data-err-unavailable';
                if (err && err.code === 1) key = 'data-err-denied';
                else if (err && err.code === 3) key = 'data-err-timeout';
                showGpsFeedback(epodGpsBtn.getAttribute(key) || 'Unable to acquire GPS coordinates.', true);
            },
            { enableHighAccuracy: true, timeout: 8000 }
        );
    });

    const signatureData = document.getElementById('signatureData');
    const sigState = document.getElementById('epodSignatureState');
    const sigDot = document.getElementById('epodSignatureDot');
    const sigLabel = document.getElementById('epodSignatureLabel');
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const keyboardCursor = document.getElementById('epodKeyboardSignatureCursor');
    const penStatus = document.getElementById('epodKeyboardPenStatus');
    let cursor = { x: canvas.width / 2, y: canvas.height / 2 };
    let penDown = false;

    function syncCursorPosition() {
        if (!keyboardCursor) return;
        keyboardCursor.style.left = `${(cursor.x / canvas.width) * 100}%`;
        keyboardCursor.style.top = `${(cursor.y / canvas.height) * 100}%`;
    }

    function setPen(down) {
        if (penDown === down) return;
        penDown = down;
        if (penStatus) penStatus.textContent = down ? penStatus.dataset.penDown : penStatus.dataset.penUp;
        keyboardCursor?.classList.toggle('bg-[#1461DB]', down);
        keyboardCursor?.classList.toggle('bg-white', !down);
    }

    let drawing = false;
    let hasDrawnStroke = false;
    let strokeDistance = 0;
    let lastPos = null;
    ctx.strokeStyle = '#0F172A';
    ctx.lineWidth = 2.5;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';

    function showSignatureError(show) {
        if (!sigError) return;
        sigError.classList.toggle('hidden', !show);
        sigError.textContent = show ? (sigError.dataset.emptyError || '') : '';
        if (show) {
            canvas.setAttribute('aria-invalid', 'true');
        } else if (!document.getElementById('epodSignatureServerError')) {
            canvas.removeAttribute('aria-invalid');
        }
    }

    function setSignedState(isSigned) {
        if (submitBtn) {
            submitBtn.disabled = !isSigned;
            submitBtn.setAttribute('aria-disabled', isSigned ? 'false' : 'true');
        }
        if (isSigned) showSignatureError(false);
        if (!sigState || !sigDot || !sigLabel) return;
        const signedText = sigState.getAttribute('data-signed-label') || 'Signed';
        const unsignedText = sigState.getAttribute('data-unsigned-label') || 'Unsigned';
        if (isSigned) {
            sigState.className = 'inline-flex items-center gap-1.5 rounded-full border border-[#22C55E]/35 bg-[#22C55E]/14 px-2.5 py-1 font-mono text-[11px] font-semibold text-[#4ADE80] shrink-0';
            sigDot.className = 'h-1.5 w-1.5 rounded-full bg-[#22C55E]';
            sigLabel.textContent = signedText;
        } else {
            sigState.className = 'inline-flex items-center gap-1.5 rounded-full border border-white/[0.12] bg-[#13161B] px-2.5 py-1 font-mono text-[11px] font-semibold text-[#A1A7B3] shrink-0';
            sigDot.className = 'h-1.5 w-1.5 rounded-full bg-[#7C8494]';
            sigLabel.textContent = unsignedText;
        }
    }

    setSignedState(false);

    function getPos(e) {
        const rect = canvas.getBoundingClientRect();
        const touch = e.touches && e.touches.length ? e.touches[0] : e;
        return {
            x: (touch.clientX - rect.left) * (canvas.width / rect.width),
            y: (touch.clientY - rect.top) * (canvas.height / rect.height),
        };
    }

    function startDraw(e) {
        setPen(false);
        drawing = true;
        lastPos = getPos(e);
        ctx.beginPath();
        ctx.moveTo(lastPos.x, lastPos.y);
        e.preventDefault();
    }

    function draw(e) {
        if (!drawing) return;
        const pos = getPos(e);
        if (lastPos) {
            strokeDistance += Math.hypot(pos.x - lastPos.x, pos.y - lastPos.y);
            if (strokeDistance > 4) hasDrawnStroke = true;
        }
        ctx.lineTo(pos.x, pos.y);
        ctx.stroke();
        lastPos = pos;
        e.preventDefault();
    }

    function stopDraw() {
        if (!drawing) return;
        drawing = false;
        lastPos = null;
        if (hasDrawnStroke) {
            if (signatureData) signatureData.value = canvas.toDataURL('image/png');
            setSignedState(true);
        } else {
            if (signatureData) signatureData.value = '';
            setSignedState(false);
        }
    }

    canvas.addEventListener('mousedown', startDraw);
    canvas.addEventListener('mousemove', draw);
    canvas.addEventListener('mouseup', stopDraw);
    canvas.addEventListener('mouseleave', stopDraw);
    canvas.addEventListener('touchstart', startDraw, { passive: false });
    canvas.addEventListener('touchmove', draw, { passive: false });
    canvas.addEventListener('touchend', stopDraw);

    canvas.addEventListener('keydown', (event) => {
        if (event.key === ' ' || event.key === 'Escape') {
            if (event.key === 'Escape' && !penDown) return;
            event.preventDefault();
            if (!event.repeat) setPen(event.key === ' ' && !penDown);
            return;
        }
        const direction = { ArrowLeft: [-1, 0], ArrowRight: [1, 0], ArrowUp: [0, -1], ArrowDown: [0, 1] }[event.key];
        if (!direction) return;

        event.preventDefault();
        const step = event.shiftKey ? 12 : 3;
        const next = {
            x: Math.max(1, Math.min(canvas.width - 1, cursor.x + direction[0] * step)),
            y: Math.max(1, Math.min(canvas.height - 1, cursor.y + direction[1] * step)),
        };

        if (penDown && (cursor.x !== next.x || cursor.y !== next.y)) {
            ctx.beginPath();
            ctx.moveTo(cursor.x, cursor.y);
            ctx.lineTo(next.x, next.y);
            ctx.stroke();
            strokeDistance += Math.hypot(next.x - cursor.x, next.y - cursor.y);
            if (strokeDistance > 4) {
                const wasSigned = hasDrawnStroke;
                hasDrawnStroke = true;
                if (signatureData) signatureData.value = canvas.toDataURL('image/png');
                if (!wasSigned) setSignedState(true);
            }
        }
        cursor = next;
        syncCursorPosition();
    });
    canvas.addEventListener('blur', () => setPen(false));

    const clearSignature = () => {
        setPen(false);
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        hasDrawnStroke = false;
        strokeDistance = 0;
        cursor = { x: canvas.width / 2, y: canvas.height / 2 };
        syncCursorPosition();
        if (signatureData) signatureData.value = '';
        setSignedState(false);
    };
    window.clearSignature = clearSignature;
    form.querySelector('[data-epod-clear]')?.addEventListener('click', clearSignature);

    form.addEventListener('submit', (e) => {
        if (!hasDrawnStroke || !signatureData || !signatureData.value) {
            e.preventDefault();
            showSignatureError(true);
            canvas.focus();
            return;
        }
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.setAttribute('aria-disabled', 'true');
            const labelEl = submitBtn.querySelector('[data-submit-label]');
            const busyText = submitBtn.getAttribute('data-submitting-label');
            if (labelEl && busyText) labelEl.textContent = busyText;
        }
    });
}

