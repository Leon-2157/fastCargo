<script>
  (function () {
    const initLandingDeck = () => {
      const form = document.getElementById('trackForm');
      const input = document.getElementById('trackingInput');
      if (form && input) {
        form.addEventListener('submit', (ev) => {
          ev.preventDefault();
          const code = input.value.trim();
          if (code) window.location.href = '/track/' + encodeURIComponent(code);
        });
      }
      document.querySelectorAll('[data-demo-track]').forEach((btn) => {
        btn.addEventListener('click', () => {
          const demoCode = btn.getAttribute('data-demo-track');
          if (!demoCode || !input || !form) return;
          input.value = demoCode;
          form.requestSubmit();
        });
      });

      const deck = document.getElementById('landingDeck');
      const slides = Array.from(document.querySelectorAll('[data-landing-slide]'));
      if (!deck || slides.length === 0) return;

      const prevBtn = document.querySelector('[data-slide-prev]');
      const nextBtn = document.querySelector('[data-slide-next]');
      const dots = Array.from(document.querySelectorAll('[data-slide-dot]'));
      const counter = document.getElementById('landingSlideCounter');
      let currentIdx = 0;
      let wheelLockedUntil = 0;

      const updateHud = (idx) => {
        currentIdx = Math.max(0, Math.min(slides.length - 1, idx));
        if (prevBtn) prevBtn.disabled = currentIdx === 0;
        if (nextBtn) nextBtn.disabled = currentIdx === slides.length - 1;
        if (counter) {
          counter.textContent = `0${currentIdx + 1}/0${slides.length}`;
        }
        dots.forEach((dot, i) => {
          const active = i === currentIdx;
          dot.className = active
            ? 'h-5 w-2.5 rounded-full bg-cyan-glow shadow-glow-cyan transition-all cursor-pointer'
            : 'h-2.5 w-2.5 rounded-full bg-ink-muted/40 hover:bg-ink-secondary transition-all cursor-pointer';
          dot.setAttribute('aria-selected', active ? 'true' : 'false');
        });
      };

      const goToSlide = (targetIdx, smooth = true) => {
        const nextIdx = Math.max(0, Math.min(slides.length - 1, targetIdx));
        const slideEl = slides[nextIdx];
        if (!slideEl) return;
        updateHud(nextIdx);
        deck.scrollTo({
          top: slideEl.offsetTop,
          behavior: smooth ? 'smooth' : 'auto',
        });
      };

      prevBtn?.addEventListener('click', () => goToSlide(currentIdx - 1));
      nextBtn?.addEventListener('click', () => goToSlide(currentIdx + 1));

      dots.forEach((dot) => {
        dot.addEventListener('click', () => {
          goToSlide(Number(dot.getAttribute('data-slide-dot')) || 0);
        });
      });

      document.querySelectorAll('[data-slide-goto]').forEach((btn) => {
        btn.addEventListener('click', () => {
          goToSlide(Number(btn.getAttribute('data-slide-goto')) || 0);
        });
      });

      const hashToSlide = { '#top': 0, '#track': 0, '#services': 1, '#operator-apply': 2 };
      document.querySelectorAll('a[href^="/#"], a[href^="#"]').forEach((link) => {
        const href = link.getAttribute('href') || '';
        const hash = href.includes('#') ? '#' + href.split('#')[1] : '';
        if (Object.prototype.hasOwnProperty.call(hashToSlide, hash)) {
          link.addEventListener('click', (ev) => {
            ev.preventDefault();
            goToSlide(hashToSlide[hash]);
            if (hash === '#track') setTimeout(() => input?.focus(), 420);
          });
        }
      });

      deck.addEventListener('wheel', (ev) => {
        if (ev.ctrlKey || ev.metaKey) return;
        ev.preventDefault();
        const now = performance.now();
        if (now < wheelLockedUntil || Math.abs(ev.deltaY) < 14) return;
        wheelLockedUntil = now + 620;
        goToSlide(currentIdx + (ev.deltaY > 0 ? 1 : -1));
      }, { passive: false });

      window.addEventListener('keydown', (ev) => {
        const tag = (ev.target?.tagName || '').toLowerCase();
        if (tag === 'input' || tag === 'textarea' || tag === 'select' || ev.target?.isContentEditable) {
          return;
        }
        if (ev.key === 'ArrowDown' || ev.key === 'PageDown') {
          ev.preventDefault();
          goToSlide(currentIdx + 1);
        } else if (ev.key === 'ArrowUp' || ev.key === 'PageUp') {
          ev.preventDefault();
          goToSlide(currentIdx - 1);
        } else if (ev.key === 'Home') {
          ev.preventDefault();
          goToSlide(0);
        } else if (ev.key === 'End') {
          ev.preventDefault();
          goToSlide(slides.length - 1);
        }
      });

      let scrollTicking = false;
      deck.addEventListener('scroll', () => {
        if (scrollTicking) return;
        scrollTicking = true;
        requestAnimationFrame(() => {
          const mid = deck.scrollTop + deck.clientHeight * 0.45;
          const foundIdx = slides.findIndex((s) => mid >= s.offsetTop && mid < s.offsetTop + s.offsetHeight);
          if (foundIdx !== -1 && foundIdx !== currentIdx) {
            updateHud(foundIdx);
          }
          scrollTicking = false;
        });
      }, { passive: true });

      const initialHash = window.location.hash;
      const hasOperatorFeedback = @json(session()->has('success') || $errors->any());
      if (hasOperatorFeedback) {
        goToSlide(2, false);
      } else if (initialHash && Object.prototype.hasOwnProperty.call(hashToSlide, initialHash)) {
        goToSlide(hashToSlide[initialHash], false);
      } else {
        updateHud(0);
      }
    };

    if (document.readyState === 'loading') {
      document.addEventListener('DOMContentLoaded', initLandingDeck, { once: true });
    } else {
      initLandingDeck();
    }
  })();
</script>

