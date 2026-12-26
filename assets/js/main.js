/* TRINITY — спільний скрипт для всіх сторінок (UA / EN)
   Анімації: motion.dev (поява блоків, паралакс, пружний нахил картки)
             anime.js   (малювання логотипа, літери заголовка, рамка) */

const MOTION_URL = 'https://cdn.jsdelivr.net/npm/motion@14.11.1/+esm';
const ANIME_URL = 'https://cdn.jsdelivr.net/npm/animejs@4.5.0/+esm';
const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const $ = (s, r = document) => r.querySelector(s);
const $$ = (s, r = document) => [...r.querySelectorAll(s)];
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/* ---------- шляхи та мова ---------- */
const ROOT = document.body.dataset.root || '';   // шлях до кореня сайту
const LROOT = document.body.dataset.lroot || ''; // шлях до кореня поточної мови
const LANG = document.documentElement.lang === 'en' ? 'en' : 'uk';
// відносний шлях з content.json / адмінки → від поточної сторінки
const asset = (p) => (!p ? '' : /^(https?:)?\/\//.test(p) || p.startsWith('/') || p.startsWith('data:') ? p : ROOT + p);

const T = {
  uk: {
    locale: 'uk-UA', register: 'Зареєструватися', read: 'Читати', allArticles: 'Усі статті', book: 'Записатися на візит',
    noEvents: 'Нові події з\'являться зовсім скоро. Залиште заявку, і ми запросимо вас першими.',
    noArticles: 'Скоро тут з\'являться перші статті.', notFound: 'Статтю не знайдено. Ось усі наші матеріали:',
    sending: 'Надсилаємо…', submit: 'Записатися', site: 'Сайт', fromArticle: 'Сторінка статті',
    eventCard: 'Картка події',
    error: 'Не вдалося надіслати заявку. Будь ласка, зателефонуйте нам: <a href="tel:+380932635329">+38 (093) 263-53-29</a>'
  },
  en: {
    locale: 'en-GB', register: 'Register', read: 'Read', allArticles: 'All articles', book: 'Book a visit',
    noEvents: 'New events are coming soon. Leave a request and we will invite you first.',
    noArticles: 'The first articles are coming soon.', notFound: 'Article not found. Here are all our articles:',
    sending: 'Sending…', submit: 'Book', site: 'Website (EN)', fromArticle: 'Article page (EN)',
    eventCard: 'Event card (EN)',
    error: 'We could not send your request. Please call us: <a href="tel:+380932635329">+38 (093) 263-53-29</a>'
  }
}[LANG];

let M = null; // motion
let A = null; // anime.js

/* ---------- бібліотеки (сайт працює і без них) ---------- */
async function loadLibs() {
  if (reduced) return;
  try {
    [M, A] = await Promise.all([import(MOTION_URL), import(ANIME_URL)]);
  } catch (e) {
    console.warn('Animation libraries unavailable', e);
    M = A = null;
  }
}
function showAllStatic() {
  document.documentElement.classList.remove('js');
}

/* ---------- шапка ---------- */
function initHeader() {
  const header = $('#header');
  const sticky = $('#stickyCta');
  const solidTop = !!document.querySelector('[data-solid-header]');
  const onScroll = () => {
    const y = window.scrollY;
    header?.classList.toggle('is-solid', y > 40 || solidTop);
    sticky?.classList.toggle('is-on', y > window.innerHeight * 0.6);
  };
  onScroll();
  window.addEventListener('scroll', onScroll, { passive: true });

  const burger = $('#burger'), mnav = $('#mnav'), close = $('#mnavClose');
  if (burger && mnav) {
    const setMenu = (open) => {
      mnav.classList.toggle('is-open', open);
      mnav.setAttribute('aria-hidden', String(!open));
      burger.setAttribute('aria-expanded', String(open));
      document.body.style.overflow = open ? 'hidden' : '';
    };
    burger.addEventListener('click', () => setMenu(true));
    close?.addEventListener('click', () => setMenu(false));
    $$('a', mnav).forEach((a) => a.addEventListener('click', () => setMenu(false)));
  }
  const year = $('#year');
  if (year) year.textContent = new Date().getFullYear();
}

/* ---------- промо-ролик (коли з'явиться) ---------- */
function initHeroVideo() {
  const v = $('#heroVideo');
  const src = v?.dataset.src;
  if (!src) return;
  v.src = asset(src);
  v.addEventListener('canplay', () => { v.classList.add('is-ready'); v.play().catch(() => {}); }, { once: true });
  v.load();
}

/* ---------- HERO головної: anime.js ---------- */
function splitChars(el) {
  const text = el.textContent.trim();
  el.setAttribute('aria-label', text);
  el.innerHTML = text.split(' ').map((w) =>
    `<span class="word" aria-hidden="true">${w.split('').map((c) => `<span class="ch">${esc(c)}</span>`).join('')}</span>`
  ).join(' ');
}

function heroIntro() {
  const title = $('#heroTitle');
  const root = document.documentElement;
  if (!title) { $('#preloader')?.remove(); root.classList.remove('intro-on'); return; }
  splitChars(title);
  if (!A) {
    $('#preloader')?.remove();
    root.classList.remove('intro-on');
    $$('.hero__title .ch, .hero__eyebrow, .hero__actions').forEach((el) => { el.style.opacity = 1; });
    return;
  }
  const { animate, stagger, svg } = A;
  let t0 = 0;
  const pre = $('#preloader');
  if (pre && root.classList.contains('intro-on')) {
    // заставка: знак малюється лінією, заливається і розчиняється
    t0 = 2300;
    const polys = $$('polygon', pre);
    animate(svg.createDrawable(polys), { draw: ['0 0', '0 1'], duration: 1300, delay: stagger(160), ease: 'inOutQuad' });
    animate(polys, { fillOpacity: [0, 1], duration: 600, delay: stagger(120, { start: 1100 }), ease: 'outQuad' });
    animate(pre, {
      opacity: [1, 0], duration: 700, delay: 1900, ease: 'inOutQuad',
      onComplete: () => { root.classList.remove('intro-on'); pre.remove(); }
    });
    try { sessionStorage.setItem('tcIntro', '1'); } catch (e) {}
  } else {
    pre?.remove();
    root.classList.remove('intro-on');
  }
  animate('.hero__eyebrow', { opacity: [0, 1], translateY: [14, 0], duration: 1000, delay: t0 + 200, ease: 'outExpo' });
  animate('.hero__title .ch', {
    opacity: [0, 1],
    translateY: ['0.6em', '0em'],
    rotate: [8, 0],
    duration: 1100,
    delay: stagger(38, { start: t0 + 400 }),
    ease: 'outExpo'
  });
  animate('.hero__actions', { opacity: [0, 1], translateY: [16, 0], duration: 1000, delay: t0 + 1300, ease: 'outExpo' });
}

/* ---------- поява блоків: motion inView ---------- */
function initReveal(root = document) {
  const items = $$('[data-reveal]', root).filter((el) => !el.dataset.revealed);
  if (!M) { items.forEach((el) => { el.style.opacity = 1; el.style.transform = 'none'; }); return; }
  const { animate, inView } = M;
  items.forEach((el) => {
    el.dataset.revealed = '1';
    inView(el, () => {
      // невелика затримка для сусідів у сітці
      const siblings = el.parentElement ? $$(':scope > [data-reveal]', el.parentElement) : [el];
      const i = Math.max(0, siblings.indexOf(el)) % 3;
      animate(el, { opacity: [0, 1], y: [28, 0] }, { duration: 0.9, delay: i * 0.12, ease: [0.22, 0.61, 0.36, 1] });
    }, { amount: 0.2 });
  });
}

/* ---------- паралакс: motion scroll ---------- */
function initParallax() {
  if (!M) return;
  const { animate, scroll } = M;
  const hero = $('.hero');
  if (hero && $('#heroMedia')) {
    scroll(animate('#heroMedia', { y: ['0%', '12%'] }, { ease: 'linear' }), { target: hero, offset: ['start start', 'end start'] });
    scroll(animate('.hero__content', { opacity: [1, 0], y: [0, -60] }, { ease: 'linear' }), { target: hero, offset: ['start start', 'end start'] });
  }
  const acad = $('#academy');
  if (acad && $('#academyImg')) {
    scroll(animate('#academyImg', { y: ['-8%', '0%'] }, { ease: 'linear' }), { target: acad, offset: ['start end', 'end start'] });
  }
  // шапки внутрішніх сторінок
  $$('[data-parallax]').forEach((el) => {
    const box = el.parentElement;
    scroll(animate(el, { y: ['0%', '14%'] }, { ease: 'linear' }), { target: box, offset: ['start start', 'end start'] });
  });
}

/* ---------- рамка «Здоров'я · Гармонія · Розвиток»: anime.js ---------- */
function initFrame() {
  if (!A || !M) return;
  $$('.intro__frame').forEach((frame) => {
    const path = $('svg.frame path', frame);
    if (!path) return;
    const [d] = A.svg.createDrawable(path);
    d.setAttribute('draw', '0 0');
    M.inView(path, () => {
      A.animate(d, { draw: ['0 0', '0 1'], duration: 1800, ease: 'inOutCubic' });
      A.animate($$('.intro__words span', frame), { opacity: [0, 1], translateX: [-24, 0], delay: A.stagger(180, { start: 300 }), duration: 1000, ease: 'outExpo' });
    }, { amount: 0.5 });
  });
}

/* ---------- клубна картка: motion (пружний нахил) + anime.js (плавання) ---------- */
function initClubCard() {
  const card = $('#clubCard'), box = $('#clubVisual');
  if (!card || !box || !M) return;
  const { animate } = M;
  const spring = { type: 'spring', stiffness: 160, damping: 18 };
  box.addEventListener('pointermove', (e) => {
    const r = box.getBoundingClientRect();
    const x = (e.clientX - r.left) / r.width - 0.5;
    const y = (e.clientY - r.top) / r.height - 0.5;
    animate(card, { rotateY: x * 22, rotateX: -y * 18 }, spring);
    card.style.setProperty('--shine', `${(0.5 - x) * 200}%`);
  });
  box.addEventListener('pointerleave', () => animate(card, { rotateY: -8, rotateX: 6 }, spring));
  animate(card, { rotateY: -8, rotateX: 6 }, { duration: 0 });
  if (A) A.animate('.club-card__top svg', { translateY: [0, -4], duration: 2600, alternate: true, loop: true, ease: 'inOutSine' });
}

/* ---------- контент з адмінки: афіша та статті ---------- */
const fmtDay = new Intl.DateTimeFormat(T.locale, { day: 'numeric', month: 'long' });
const fmtFull = new Intl.DateTimeFormat(T.locale, { day: 'numeric', month: 'long', year: 'numeric' });
const fmtTime = new Intl.DateTimeFormat(T.locale, { hour: '2-digit', minute: '2-digit' });
const FALLBACK_EVENT = 'assets/img/event-sunday.jpg';
const FALLBACK_ARTICLE = 'assets/img/article-cosmetology.jpg';

function eventCard(ev) {
  const d = new Date(ev.date);
  const valid = !isNaN(d);
  const when = valid ? `${fmtDay.format(d)}${String(ev.date).includes('T') ? ', ' + fmtTime.format(d) : ''}` : esc(ev.date);
  return `
    <article class="card" data-reveal>
      <div class="card__img">
        <img src="${esc(asset(ev.image || FALLBACK_EVENT))}" alt="" loading="lazy">
        ${ev.tag ? `<span class="card__tag">${esc(ev.tag)}</span>` : ''}
      </div>
      <div class="card__body">
        <span class="card__date">${when}</span>
        <h3 class="card__title">${esc(ev.title)}</h3>
        ${ev.text ? `<p class="card__text">${esc(ev.text)}</p>` : ''}
        <div class="card__foot">
          <button class="btn btn--sm btn--ghost" data-book data-direction="Подія з афіші" data-event="${esc(ev.title)}" data-source="${esc(T.eventCard)}">${T.register}</button>
        </div>
      </div>
    </article>`;
}

function articleCard(a) {
  const d = new Date(a.date);
  return `
    <a class="card" href="${LROOT}article.html?id=${encodeURIComponent(a.id)}" data-reveal>
      <div class="card__img">
        <img src="${esc(asset(a.image || FALLBACK_ARTICLE))}" alt="" loading="lazy">
        ${a.category ? `<span class="card__tag">${esc(a.category)}</span>` : ''}
      </div>
      <div class="card__body">
        ${!isNaN(d) ? `<span class="card__date">${fmtDay.format(d)}</span>` : ''}
        <h3 class="card__title">${esc(a.title)}</h3>
        ${a.excerpt ? `<p class="card__text">${esc(a.excerpt)}</p>` : ''}
        <span class="card__foot link-arrow">${T.read} <svg aria-hidden="true"><use href="#i-arrow"/></svg></span>
      </div>
    </a>`;
}

const sortedArticles = (data) => (data.articles || [])
  .filter((a) => !a.hidden)
  .sort((a, b) => (Date.parse(b.date) || 0) - (Date.parse(a.date) || 0));

async function fetchContent() {
  try {
    const res = await fetch(ROOT + 'data/content.json?v=' + Date.now(), { cache: 'no-store' });
    if (res.ok) return await res.json();
  } catch (e) { console.warn('content.json not loaded', e); }
  return { articles: [], events: [] };
}

// текст статті: порожній рядок = новий абзац, рядок з "## " = підзаголовок
const renderBody = (txt) => String(txt || '').split(/\n{2,}|\n(?=## )/).map((block) =>
  block.split('\n').map((l) => l.startsWith('## ')
    ? `<h3>${esc(l.slice(3))}</h3>`
    : (l.trim() ? `<p>${esc(l)}</p>` : '')).join('')
).join('');

function renderArticlePage(box, data) {
  const list = sortedArticles(data);
  const id = new URLSearchParams(location.search).get('id');
  const art = id && list.find((a) => a.id === id);
  const listHtml = list.length
    ? `<div class="cards">${list.map(articleCard).join('')}</div>`
    : `<p class="cards__empty">${T.noArticles}</p>`;

  if (art) {
    document.title = `${art.title} — TRINITY`;
    $('#pageTitle').textContent = art.title;
    const d = new Date(art.date);
    $('#pageMeta').textContent = [art.category, isNaN(d) ? '' : fmtFull.format(d)].filter(Boolean).join(' · ');
    const hero = $('#articleHeroImg');
    if (hero && art.image) hero.src = asset(art.image);
    box.innerHTML = `
      <article class="article" data-reveal>
        <div class="article__body">${renderBody(art.body || art.excerpt)}</div>
        <div class="btn-row">
          <button class="btn" data-book data-source="${esc(T.fromArticle)}: ${esc(art.title)}">${T.book}</button>
          <a class="btn btn--ghost" href="${LROOT}article.html">${T.allArticles}</a>
        </div>
      </article>`;
  } else {
    box.innerHTML = (id ? `<p class="cards__empty">${T.notFound}</p>` : '') + listHtml;
  }
  initReveal(box);
}

async function loadContent() {
  const evBox = $('#eventsList'), arBox = $('#articlesList'), page = $('#articlePage');
  if (!evBox && !arBox && !page) return;
  const data = await fetchContent();

  if (evBox) {
    const now = Date.now() - 12 * 3600e3;
    const events = (data.events || [])
      .filter((e) => { const t = Date.parse(e.date); return isNaN(t) || t >= now; })
      .sort((a, b) => (Date.parse(a.date) || 0) - (Date.parse(b.date) || 0))
      .slice(0, 3);
    evBox.innerHTML = events.length ? events.map(eventCard).join('') : ($('.go-feature') ? '' : `<p class="cards__empty">${T.noEvents}</p>`);
    initReveal(evBox);
  }
  if (arBox) {
    const articles = sortedArticles(data).slice(0, 3);
    arBox.innerHTML = articles.length ? articles.map(articleCard).join('') : `<p class="cards__empty">${T.noArticles}</p>`;
    initReveal(arBox);
  }
  if (page) renderArticlePage(page, data);
}

/* ---------- форма запису ---------- */
function initBooking() {
  const modal = $('#bookModal');
  if (!modal) return;
  const box = $('.modal__box', modal), bg = $('.modal__backdrop', modal);
  const form = $('#bookForm'), done = $('#bookDone'), err = $('#bookError'), submit = $('#bookSubmit');
  const dir = $('#fDir'), src = $('#fSource');
  let lastFocus = null;
  let eventTitle = '';
  let programName = '';

  const open = (btn) => {
    lastFocus = btn;
    form.hidden = false; done.classList.remove('is-on'); err.classList.remove('is-on');
    const want = btn?.dataset.direction || '';
    dir.value = [...dir.options].some((o) => o.value === want) ? want : '';
    eventTitle = btn?.dataset.event || '';
    programName = btn?.dataset.program || '';
    src.value = (btn?.dataset.source || T.site) + (eventTitle ? ` — ${eventTitle}` : '');
    modal.classList.add('is-open'); modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    if (M) {
      M.animate(bg, { opacity: [0, 1] }, { duration: 0.35 });
      M.animate(box, { opacity: [0, 1], y: [40, 0], scale: [0.97, 1] }, { type: 'spring', stiffness: 220, damping: 24 });
    } else { bg.style.opacity = 1; box.style.opacity = 1; }
    setTimeout(() => $('#fName').focus(), 120);
  };
  const close = async () => {
    if (M) {
      M.animate(bg, { opacity: 0 }, { duration: 0.25 });
      await M.animate(box, { opacity: 0, y: 24 }, { duration: 0.25 });
    }
    modal.classList.remove('is-open'); modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    lastFocus?.focus?.();
  };

  document.addEventListener('click', (e) => {
    const b = e.target.closest('[data-book]');
    if (b) {
      e.preventDefault();
      const lead = $('[data-lead-form]');
      // на рекламних сторінках загальні кнопки шапки ведуть до форми на самій сторінці
      if (lead && !b.dataset.direction) toLeadForm(lead, b); else open(b);
      return;
    }
    if (e.target.closest('[data-close]') && modal.classList.contains('is-open')) close();
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && modal.classList.contains('is-open')) close(); });
  // перехід з інших сторінок: index.html?book=1
  if (new URLSearchParams(location.search).has('book')) {
    setTimeout(() => open({ dataset: { source: T.site } }), 600);
  }

  const phone = $('#fPhone');
  phone.addEventListener('input', () => { phone.value = phone.value.replace(/[^\d+()\-\s]/g, ''); });

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    err.classList.remove('is-on');
    const name = $('#fName'), digits = phone.value.replace(/\D/g, '');
    let ok = true;
    [[name, name.value.trim().length >= 2], [phone, digits.length >= 10 && digits.length <= 13]].forEach(([el, valid]) => {
      el.closest('.field').classList.toggle('has-error', !valid);
      if (!valid) ok = false;
    });
    if (!ok) {
      if (M) M.animate(box, { x: [0, -8, 8, -5, 5, 0] }, { duration: 0.4 });
      return;
    }
    submit.disabled = true; submit.textContent = T.sending;
    try {
      const fd = new FormData(form);
      if (eventTitle) fd.append('event', eventTitle);
      if (programName) fd.append('program', programName);
      fd.append('page', location.href);
      const res = await fetch(ROOT + 'api/send.php', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.error || 'send failed');
      form.hidden = true; done.classList.add('is-on');
      if (M) M.animate(done, { opacity: [0, 1], y: [16, 0] }, { duration: 0.5 });
      form.reset(); phone.value = '+380';
    } catch (ex) {
      err.innerHTML = T.error;
      err.classList.add('is-on');
    } finally {
      submit.disabled = false; submit.textContent = T.submit;
    }
  });
}

/* ---------- форма на рекламній сторінці (Пілатес, Йога) ---------- */
function toLeadForm(form, btn) {
  form.dataset.via = btn.dataset.source || '';
  if (btn.dataset.pick) form.elements.detail.value = btn.dataset.pick;
  form.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'center' });
  form.elements.name.focus({ preventScroll: true });
}

function initLeadForm() {
  const form = $('[data-lead-form]');
  if (!form) return;
  const { name, phone } = form.elements;
  const err = $('.form-error', form), done = form.nextElementSibling, submit = $('[type="submit"]', form);
  const label = submit.textContent;

  $$('a[href="#signup"]').forEach((a) => a.addEventListener('click', (e) => { e.preventDefault(); toLeadForm(form, a); }));
  phone.addEventListener('input', () => { phone.value = phone.value.replace(/[^\d+()\-\s]/g, ''); });

  // плаваюча кнопка не має закривати саму форму
  const sticky = $('#stickyCta');
  if (sticky && 'IntersectionObserver' in window) {
    new IntersectionObserver(([en]) => { sticky.hidden = en.isIntersecting; }).observe(form.parentElement);
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    err.classList.remove('is-on');
    const digits = phone.value.replace(/\D/g, '');
    const bad = [[name, name.value.trim().length >= 2], [phone, digits.length >= 10 && digits.length <= 13]].filter(([el, valid]) => {
      el.closest('.field').classList.toggle('has-error', !valid);
      el.setAttribute('aria-invalid', String(!valid));
      return !valid;
    });
    if (bad.length) { bad[0][0].focus(); return; }
    submit.disabled = true; submit.textContent = T.sending;
    try {
      const fd = new FormData(form);
      const detail = fd.get('detail');
      fd.delete('detail');
      fd.append('direction', form.dataset.direction + (detail ? ` — ${detail}` : ''));
      fd.append('source', form.dataset.via || form.dataset.source);
      fd.append('page', location.href);
      const res = await fetch(ROOT + 'api/send.php', { method: 'POST', body: fd, headers: { Accept: 'application/json' } });
      const json = await res.json().catch(() => ({}));
      if (!res.ok || !json.ok) throw new Error(json.error || 'send failed');
      form.hidden = true; done.classList.add('is-on'); done.focus();
    } catch (ex) {
      err.innerHTML = T.error;
      err.classList.add('is-on');
    } finally {
      submit.disabled = false; submit.textContent = label;
    }
  });
}

/* ---------- старт ---------- */
initHeader();
initBooking();
initLeadForm();
initHeroVideo();
await loadLibs();
if (!M && !A) showAllStatic();
heroIntro();
initReveal();
initParallax();
initFrame();
initClubCard();
loadContent();
