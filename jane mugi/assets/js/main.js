/* Shilloh Digital Tech: front-end behaviour (no PHP yet) */

// Footer year
document.getElementById('year').textContent = new Date().getFullYear();

// Mobile menu
const menuBtn = document.querySelector('.menu-btn');
const nav = document.getElementById('nav');
menuBtn.addEventListener('click', () => {
  const open = nav.classList.toggle('open');
  menuBtn.setAttribute('aria-expanded', open);
});
nav.addEventListener('click', e => {
  if (e.target.tagName === 'A') {
    nav.classList.remove('open');
    menuBtn.setAttribute('aria-expanded', 'false');
  }
});

// Hero terminal: types once on load, shows everything at once if motion is reduced
(function () {
  const el = document.getElementById('term');
  const lines = JSON.parse(el.dataset.lines);
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const render = (done, partial) => {
    const all = lines.slice(0, done).concat(partial !== undefined ? [partial] : []);
    el.innerHTML = all
      .map(l => l.startsWith('$') ? '<span class="cmd">' + l + '</span>' : l)
      .join('\n');
  };
  if (reduce) { render(lines.length); return; }
  let line = 0, char = 0;
  (function tick() {
    if (line >= lines.length) return;
    const text = lines[line];
    const isCmd = text.startsWith('$');
    if (isCmd && char < text.length) {
      char++;
      render(line, text.slice(0, char));
      setTimeout(tick, 55);
    } else if (!isCmd && char === 0) {
      char = 1;
      render(line + 1);
      line++; char = 0;
      setTimeout(tick, 350);
    } else {
      line++; char = 0;
      render(line);
      setTimeout(tick, 400);
    }
  })();
})();

// Video cards use their YouTube IDs for thumbnail images; the links open YouTube.
document.querySelectorAll('.video').forEach(card => {
  // Use the real YouTube thumbnail as the card background (skipped while the ID is still a placeholder)
  if (!card.dataset.video.startsWith('YOUTUBE_ID')) {
    card.style.backgroundImage =
      'linear-gradient(to top, rgba(20,18,60,.88), rgba(20,18,60,.15)), ' +
      'url(https://i.ytimg.com/vi/' + card.dataset.video + '/hqdefault.jpg)';
  }
});

// "Enquire" and "Apply" links preselect the enquiry type
document.querySelectorAll('[data-type]').forEach(a => {
  a.addEventListener('click', () => {
    document.getElementById('type').value = a.dataset.type;
  });
});

// Contact form: client-side checks only. Later, post to contact.php with fetch().
const form = document.getElementById('contact-form');
const status = document.getElementById('form-status');
form.addEventListener('submit', e => {
  e.preventDefault();
  let ok = true;
  form.querySelectorAll('[required]').forEach(f => {
    const bad = !f.value.trim() || (f.type === 'email' && !/^\S+@\S+\.\S+$/.test(f.value));
    f.setAttribute('aria-invalid', bad);
    if (bad) ok = false;
  });
  status.className = ok ? 'ok' : 'error';
  status.textContent = ok
    ? 'Thanks, your message is sent successfully.'
    : 'Please fill in your name, a valid email and a message.';
  if (ok) form.reset();
});