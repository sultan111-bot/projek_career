/* ===========================
   NAVBAR & DROPDOWN
=========================== */
document.addEventListener('DOMContentLoaded', () => {
  const nav = document.querySelector('.site-nav');
  const navToggle = document.getElementById('navToggle');
  const navMenu = document.getElementById('navMenu');

  // sticky shrink shadow
  const onScroll = () => {
    if (!nav) return;
    if (window.scrollY > 12) nav.classList.add('nav--scrolled');
    else nav.classList.remove('nav--scrolled');
  };
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });


  // dropdown (desktop hover → css; mobile click → js)
  const dropdownToggles = document.querySelectorAll('.dropdown-toggle');
  dropdownToggles.forEach((btn) => {
    btn.addEventListener('click', (e) => {
      // mobile only behavior
      if (window.matchMedia('(max-width: 992px)').matches) {
        e.preventDefault();
        const parent = btn.closest('.dropdown');
        parent?.classList.toggle('open');
        const expanded = parent?.classList.contains('open');
        btn.setAttribute('aria-expanded', String(!!expanded));
      }
    });
  });

  // smooth scroll links
  document.querySelectorAll('a.js-scroll[href^="#"]').forEach((a) => {
    a.addEventListener('click', (e) => {
      const id = a.getAttribute('href');
      const target = id && document.querySelector(id);
      if (target) {
        e.preventDefault();
        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        // close mobile menu after navigate
        navMenu?.classList.remove('open');
        navToggle?.classList.remove('is-active');
        navToggle?.setAttribute('aria-expanded', 'false');
      }
    });
  });
});

/* ===========================
   SLIDER – crossfade smooth
=========================== */


(function () {
  const el = document.getElementById('heroSlider');
  if (!el) return;

  // Atur durasi ganti foto di HTML: data-autoplay="3000" (ms)
  const AUTOPLAY = Math.max(parseInt(el.dataset.autoplay || '3000', 10), 1000);

  let slides = [];
  try { slides = JSON.parse(el.dataset.slides || '[]'); } catch { slides = []; }
  if (!slides.length) return;

  const imgA     = el.querySelector('.slider-image.top');
  const imgB     = el.querySelector('.slider-image.bottom');
  const overlay  = el.querySelector('.slider-overlay');
  const titleEl  = el.querySelector('.slider-title');
  const dotsWrap = el.querySelector('.slider-dots');
  if (!imgA || !imgB || !overlay || !titleEl || !dotsWrap) return;

  // bangun dots
  dotsWrap.innerHTML = '';
  slides.forEach((_, i) => {
    const b = document.createElement('button');
    b.type = 'button'; b.className = 'dot';
    b.setAttribute('aria-label', `Slide ${i+1}`);
    b.addEventListener('click', () => go(i, true));
    dotsWrap.appendChild(b);
  });
  const setActiveDot = i => [...dotsWrap.children]
    .forEach((d,n)=>d.classList.toggle('active', n===i));

  // preload
  slides.forEach(s => { const im = new Image(); im.src = s.img; });

  let idx = 0;
  let showingA = true;   // layer aktif: true = imgA, false = imgB
  let timer = null;

  function crossfadeTo(nextSrc, nextTitle){
    const incoming = showingA ? imgB : imgA;
    const leaving  = showingA ? imgA : imgB;

    // reset kelas
    incoming.classList.remove('active','leaving');
    leaving.classList.remove('active','leaving');

    // set sumber baru
    if (incoming.src !== nextSrc) incoming.src = nextSrc;

    // gelapkan overlay sebentar
    overlay.classList.add('darken');

    // paksa reflow agar transition pasti jalan
    void incoming.offsetWidth;

    // jalankan animasi
    incoming.classList.add('active');
    leaving.classList.add('leaving');

    titleEl.textContent = nextTitle || 'Career Center';

    setTimeout(() => overlay.classList.remove('darken'), 900);
    showingA = !showingA;
  }

  function show(i){
    const s = slides[i];
    if (!s) return;
    crossfadeTo(s.img, s.title);
    setActiveDot(i);
  }

  function go(i, manual=false){
    if (slides.length < 2) return;        // kalau cuma 1 gambar, tidak perlu autoplay
    idx = (i + slides.length) % slides.length;
    show(idx);
    if (manual) restart();
  }

  function next(){ go(idx + 1); }

  function restart(){
    if (timer) clearInterval(timer);
    if (slides.length > 1) timer = setInterval(next, AUTOPLAY);
  }

  // INIT: tampilkan slide pertama di imgA, lalu mulai interval
  imgA.src = slides[0].img;
  imgA.classList.add('active');
  imgB.classList.remove('active','leaving');
  titleEl.textContent = slides[0].title || 'Career Center';
  setActiveDot(0);
  restart();

  // (Sengaja TIDAK pause-on-hover supaya tidak berhenti diam di slide pertama)
  // Jika nanti ingin diaktifkan kembali, tambahkan:
  // el.addEventListener('mouseenter', () => timer && clearInterval(timer));
  // el.addEventListener('mouseleave', restart);

  // pause saat tab tidak aktif
  document.addEventListener('visibilitychange', () => {
    if (document.hidden) { if (timer) clearInterval(timer); }
    else { restart(); }
  });
})();


/* ===========================
   REVEAL ANIM (IntersectionObserver)
=========================== */
(function () {
  const items = document.querySelectorAll('.reveal');
  if (!items.length) return;

  if (!('IntersectionObserver' in window)) {
    items.forEach((el) => el.classList.add('in'));
    return;
  }
  const io = new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        const el = entry.target;
        const delay = el.dataset.delay ? parseInt(el.dataset.delay, 10) : 0;
        el.style.transitionDelay = `${delay}ms`;
        el.classList.add('in');
        io.unobserve(el);
      }
    });
  }, { threshold: 0.15, rootMargin: '0px 0px -40px 0px' });

  items.forEach((el) => io.observe(el));
})();

/* ===========================
   CARD BEHAVIOR (career + news)
=========================== */
document.addEventListener('click', (e) => {
  const career = e.target.closest('.career-box');
  const news   = e.target.closest('.news-card');
  const isInsideLink = !!e.target.closest('a');

  if (career && !isInsideLink) {
    const href = career.dataset.href;
    if (href) window.location.href = href;
  }
  if (news && !isInsideLink) {
    const href = news.dataset.href;
    if (href) window.location.href = href;
  }
});

document.addEventListener('keydown', (e) => {
  const el = document.activeElement;
  if ((e.key === 'Enter' || e.key === ' ') && el?.classList.contains('career-box')) {
    e.preventDefault();
    const href = el.dataset.href;
    if (href) window.location.href = href;
  }
});

/* ===========================
   SCROLL HELPERS (yang dulu inline)
=========================== */
window.scrollCarousel = function (direction) {
  const track = document.getElementById('carouselTrack');
  if (!track) return;
  const scrollAmount = 400;
  track.scrollBy({ left: direction * scrollAmount, behavior: 'smooth' });
};

window.scrollEvent = function (direction) {
  const track = document.getElementById('eventCarousel');
  if (!track) return;
  const scrollAmount = 320;
  track.scrollBy({ left: direction * scrollAmount, behavior: 'smooth' });
};






document.addEventListener('DOMContentLoaded', () => {
  const body      = document.body;
  const navToggle = document.getElementById('navToggle');
  const navMenu   = document.getElementById('navMenu');

  if (!navToggle || !navMenu) return;

  const syncBodyLock = () => {
    const isOpen = navMenu.classList.contains('open');
    body.classList.toggle('body--lock', isOpen);
  };

  navToggle.addEventListener('click', () => {
    const isOpen = navMenu.classList.toggle('open');
    navToggle.classList.toggle('is-active', isOpen);
    navToggle.setAttribute('aria-expanded', String(isOpen));
    syncBodyLock();
  });

  document.addEventListener('click', (e) => {
    if (!navMenu.classList.contains('open')) return;
    if (!e.target.closest('.site-nav')) {
      navMenu.classList.remove('open');
      navToggle.classList.remove('is-active');
      navToggle.setAttribute('aria-expanded', 'false');
      syncBodyLock();
    }
  });
});
