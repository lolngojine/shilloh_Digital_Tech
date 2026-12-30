/* Shilloh Digital Tech: front-end behaviour, shared by every page */

// The top bar turns see-through once the page is scrolled (the look is in the CSS)
const darkParts = document.querySelectorAll('.hero, .banner, .site-footer');
const markScrolled = () => {
  const page = document.documentElement.classList;
  page.toggle('scrolled', window.scrollY > 20);
  // Is a dark section behind the middle of the bar? Then its text has to be white.
  page.toggle('over-dark', [...darkParts].some(part => {
    const box = part.getBoundingClientRect();
    return box.top <= 32 && box.bottom > 32;
  }));
};
window.addEventListener('scroll', markScrolled, { passive: true });
window.addEventListener('resize', markScrolled);
markScrolled();

// Mobile menu
const menuBtn = document.querySelector('.menu-btn');
const nav = document.getElementById('nav');
if (menuBtn) {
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
}

// Signed-in side menu: opens and closes, and larger screens remember the choice
const sideBtn = document.querySelector('.side-btn');
if (sideBtn) {
  const showState = () => {
    const open = !document.body.classList.contains('side-closed');
    sideBtn.setAttribute('aria-expanded', open);
    return open;
  };
  showState();
  sideBtn.addEventListener('click', () => {
    document.body.classList.toggle('side-closed');
    const open = showState();
    if (window.matchMedia('(max-width: 860px)').matches) return;
    try {
      localStorage.setItem('menu', open ? 'open' : 'closed');
    } catch { /* storage is blocked: the menu still works, it just is not remembered */ }
  });
}

// Hero terminal: types once on load, shows everything at once if motion is reduced
(function () {
  const el = document.getElementById('term');
  if (!el) return;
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
      render(line + 1);
      line++;
      setTimeout(tick, 350);
    } else {
      line++; char = 0;
      render(line);
      setTimeout(tick, 400);
    }
  })();
})();

// Hero background: rotates photos, plays the video, and honours the pause button
// and the visitor's reduced-motion setting.
(function () {
  const hero = document.querySelector('.hero');
  const btn = hero && hero.querySelector('.hero-pause');
  if (!btn) return;
  const video = hero.querySelector('.hero-video');
  const slides = Array.from(hero.querySelectorAll('.hero-slide'));
  const reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const hasMotion = video || slides.length > 1 || hero.querySelector('.hero-fx');
  if (!hasMotion) { btn.hidden = true; return; }

  // Load a slide's photo only when it is about to be shown
  const load = s => {
    if (s && s.dataset.bg) { s.style.backgroundImage = "url('" + s.dataset.bg + "')"; delete s.dataset.bg; }
  };
  const SLIDE_TIME = 7000;
  let current = 0, timer = null, dots = [];
  const show = i => {
    if (i === current) return;
    load(slides[i]);
    slides[current].classList.remove('is-active');
    dots[current] && dots[current].setAttribute('aria-current', 'false');
    current = i;
    slides[current].classList.add('is-active');
    dots[current] && dots[current].setAttribute('aria-current', 'true');
    load(slides[(current + 1) % slides.length]);
  };
  const next = () => show((current + 1) % slides.length);
  load(slides[1]);

  // One indicator per photo; clicking jumps there and restarts the timer
  if (slides.length > 1) {
    const nav = document.createElement('div');
    nav.className = 'hero-dots';
    nav.style.setProperty('--slide-time', SLIDE_TIME / 1000 + 's');
    dots = slides.map((s, i) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.setAttribute('aria-label', 'Show background photo ' + (i + 1) + ' of ' + slides.length);
      b.setAttribute('aria-current', String(i === 0));
      b.addEventListener('click', () => {
        show(i);
        if (!hero.classList.contains('is-paused')) setPaused(false); // restart the timer
      });
      nav.appendChild(b);
      return b;
    });
    btn.after(nav);
  }

  const setPaused = paused => {
    hero.classList.toggle('is-paused', paused);
    btn.setAttribute('aria-pressed', String(paused));
    btn.textContent = paused ? 'Play background' : 'Pause background';
    if (video) {
      if (paused) video.pause();
      else video.play().catch(() => {});
    }
    clearInterval(timer);
    if (!paused && slides.length > 1) timer = setInterval(next, SLIDE_TIME);
  };

  btn.addEventListener('click', () => setPaused(!hero.classList.contains('is-paused')));
  // Do not burn battery on a background nobody can see
  document.addEventListener('visibilitychange', () => {
    if (video && !hero.classList.contains('is-paused')) document.hidden ? video.pause() : video.play().catch(() => {});
  });
  setPaused(reduce);
})();

// Video cards use their YouTube IDs for thumbnail images; the links open YouTube.
document.querySelectorAll('.video').forEach(card => {
  card.style.backgroundImage =
    'linear-gradient(to top, rgba(6,28,26,.88), rgba(6,28,26,.15)), ' +
    'url(https://i.ytimg.com/vi/' + card.dataset.video + '/hqdefault.jpg)';
});

// "Enquire" links preselect the enquiry type in the contact form
document.querySelectorAll('[data-type]').forEach(a => {
  a.addEventListener('click', () => {
    document.getElementById('type').value = a.dataset.type;
  });
});

// Escape closes whichever menu is open on a phone
document.addEventListener('keydown', e => {
  if (e.key !== 'Escape') return;
  if (nav && nav.classList.contains('open')) { menuBtn.click(); menuBtn.focus(); }
  if (sideBtn && window.matchMedia('(max-width: 860px)').matches && !document.body.classList.contains('side-closed')) {
    sideBtn.click();
    sideBtn.focus();
  }
});

// Tables become a list of cards on phones; each cell needs its column name for that
document.querySelectorAll('.table-wrap table').forEach(table => {
  const names = [...table.querySelectorAll('thead th')].map(th => th.textContent.trim());
  table.querySelectorAll('tbody tr').forEach(tr => {
    [...tr.cells].forEach((td, i) => { if (names[i]) td.dataset.label = names[i]; });
  });
  table.classList.add('stack');
});

// Show or hide what was typed in a password box
document.querySelectorAll('input[type="password"]').forEach(input => {
  const box = document.createElement('span');
  const button = document.createElement('button');
  box.className = 'password';
  button.type = 'button';
  button.textContent = 'Show';
  button.setAttribute('aria-label', 'Show password');
  input.replaceWith(box);
  box.append(input, button);
  button.addEventListener('click', () => {
    const show = input.type === 'password';
    input.type = show ? 'text' : 'password';
    button.textContent = show ? 'Hide' : 'Show';
    button.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
  });
});


/* ---------- Forms: errors beside each field, confirmation, no double sending ----------
   The server checks everything again. Without JavaScript the forms still work. */

function problemWith(input) {
  const v = input.validity;
  if (input.name === 'password2' && input.value !== '' && input.value !== input.form.elements.password.value) return 'The two passwords do not match.';
  if (input.type !== 'radio' && input.required && input.value.trim() === '') return 'Please fill in this field.';
  if (v.valid) return '';
  if (v.valueMissing) return input.type === 'radio' ? (input.name === 'slot_id' ? 'Choose a time.' : 'Choose one of these.') : 'Please fill in this field.';
  if (v.typeMismatch && input.type === 'email') return 'Enter a valid email address, for example name@example.com.';
  if (v.typeMismatch && input.type === 'url') return 'Enter a full link that starts with https://.';
  if (v.tooShort) return 'Use at least ' + input.minLength + ' characters.';
  if (v.rangeUnderflow) return 'This must be ' + input.min + ' or more.';
  if (v.rangeOverflow) return 'This must be ' + input.max + ' or less.';
  return input.validationMessage;
}

let errorCount = 0;
function showProblem(input, message) {
  const holder = input.type === 'radio' ? input.closest('.slot-days, fieldset') : input.closest('label');
  if (!holder) return;
  const old = input.type === 'radio' ? holder.previousElementSibling : holder.querySelector('.field-error');
  if (old && old.classList.contains('field-error')) old.remove();
  input.removeAttribute('aria-invalid');
  input.removeAttribute('aria-describedby');
  if (!message) return;
  const note = document.createElement('small');
  note.className = 'field-error';
  note.id = 'js-error-' + (++errorCount);
  note.textContent = message;
  if (input.type === 'radio') holder.before(note); else holder.append(note);
  input.setAttribute('aria-invalid', 'true');
  input.setAttribute('aria-describedby', note.id);
}

// Returns the fields to check: one radio button stands for its whole group.
function fieldsOf(form) {
  const groups = new Set();
  return [...form.elements].filter(el => {
    if (!el.willValidate || !el.name || el.type === 'submit' || el.tagName === 'BUTTON') return false;
    if (el.type !== 'radio') return true;
    if (groups.has(el.name)) return false;
    return groups.add(el.name);
  });
}

// The site's own "are you sure?" box. Calls yes() if the person agrees.
function ask(question, label, danger, yes) {
  const box = document.createElement('dialog');
  if (!box.showModal) { if (confirm(question)) yes(); return; }
  box.className = 'ask';
  box.setAttribute('aria-labelledby', 'ask-text');
  box.innerHTML = '<p id="ask-text"></p><div class="button-row"><button type="button" class="btn btn-outline">Go back</button><button type="button" class="btn"></button></div>';
  const [back, go] = box.querySelectorAll('button');
  box.querySelector('p').textContent = question;
  go.textContent = label;
  if (danger) go.classList.add('btn-danger');
  back.addEventListener('click', () => box.close());
  go.addEventListener('click', () => { box.close(); yes(); });
  box.addEventListener('close', () => box.remove());
  document.body.append(box);
  box.showModal();
}

const onThisComputer = ['localhost', '127.0.0.1', '[::1]'].includes(location.hostname);

document.querySelectorAll('form').forEach(form => {
  if (form.method !== 'post') return;
  form.noValidate = true; // our messages replace the browser's pop-ups

  form.addEventListener('submit', e => {
    if (form.dataset.busy) { e.preventDefault(); return; }

    let first = null;
    fieldsOf(form).forEach(input => {
      const message = problemWith(input);
      showProblem(input, message);
      if (message && !first) first = input;
    });
    if (first) {
      e.preventDefault();
      first.focus();
      return;
    }

    const button = e.submitter;
    if (form.dataset.confirm && !form.dataset.agreed) {
      e.preventDefault();
      const label = button ? button.textContent.trim() : 'Continue';
      ask(form.dataset.confirm, label === 'Cancel' ? 'Yes, cancel it' : label, button && button.classList.contains('danger'), () => {
        form.dataset.agreed = '1';
        form.requestSubmit(button);
      });
      return;
    }

    let offline = form.querySelector('.offline');
    if (!navigator.onLine && !onThisComputer) { // sending now would lose what was typed
      e.preventDefault();
      delete form.dataset.agreed;
      if (!offline) {
        offline = document.createElement('p');
        offline.className = 'notice error offline';
        offline.setAttribute('role', 'alert');
        form.append(offline);
      }
      offline.textContent = 'You are offline. Nothing is lost: reconnect, then try again.';
      return;
    }
    if (offline) offline.remove();

    // Not "disabled", because a disabled button's name and value are not sent.
    form.dataset.busy = '1';
    if (button) button.setAttribute('aria-busy', 'true');
  });

  // Once a field is marked wrong, clear the message as soon as it is right
  form.addEventListener('input', e => {
    const input = e.target;
    if (input.type === 'radio') showProblem(fieldsOf(form).find(f => f.name === input.name), '');
    else if (input.getAttribute('aria-invalid') === 'true' && input.willValidate) showProblem(input, problemWith(input));
  });
});

// Coming back with the Back button can restore a page whose form still looks busy
window.addEventListener('pageshow', () => {
  document.querySelectorAll('form[data-busy]').forEach(form => {
    delete form.dataset.busy;
    delete form.dataset.agreed;
    form.querySelectorAll('[aria-busy]').forEach(b => b.removeAttribute('aria-busy'));
  });
});

// After the server finds a problem, take the person straight to the list of errors
const errorList = document.querySelector('[data-errors]');
if (errorList) errorList.focus();

// Copy one-time codes
document.querySelectorAll('[data-copy]').forEach(b => {
  b.addEventListener('click', async () => {
    const input = b.parentElement.querySelector('textarea');
    input.select();
    try {
      await navigator.clipboard.writeText(b.dataset.copy);
    } catch {
      document.execCommand('copy'); // clipboard API needs https
    }
    b.textContent = 'Copied';
  });
});

// Show a chosen profile photo before it is uploaded
document.querySelectorAll('[data-photo-input]').forEach(input => {
  input.addEventListener('change', () => {
    const file = input.files[0];
    const old = input.form.querySelector('.avatar-lg');
    if (!file || !old || !file.type.startsWith('image/')) return;
    const img = document.createElement('img');
    img.className = old.className;
    img.alt = '';
    img.src = URL.createObjectURL(file);
    old.replaceWith(img);
  });
});

// Sign in: the Password and SMS code tabs switch without reloading the page
const authTabs = document.querySelectorAll('.auth-tabs a');
document.querySelectorAll('a[data-by]').forEach(link => {
  link.addEventListener('click', e => {
    e.preventDefault();
    const by = link.dataset.by;
    authTabs.forEach(t => (t.dataset.by === by ? t.setAttribute('aria-current', 'true') : t.removeAttribute('aria-current')));
    document.querySelectorAll('[data-pane]').forEach(pane => { pane.hidden = pane.dataset.pane !== by; });
    const address = new URL(location.href);
    address.searchParams.set('by', by);
    history.replaceState(null, '', address);
    const first = document.querySelector(`[data-pane="${by}"] input:not([type="hidden"])`);
    if (first) first.focus();
  });
});

// "Get code" texts a code without leaving the page, then counts down before another can be asked for
function waitToResend(button, seconds) {
  const label = button.dataset.label || (button.dataset.label = button.textContent);
  clearInterval(button.timer);
  button.disabled = true;
  const tick = () => {
    if (seconds <= 0) {
      clearInterval(button.timer);
      button.disabled = false;
      button.textContent = label;
      return;
    }
    button.textContent = `Resend in ${seconds--}s`;
  };
  tick();
  button.timer = setInterval(tick, 1000);
}
document.querySelectorAll('[data-send-code]').forEach(button => {
  const form = button.form;
  const status = form.querySelector('[data-code-status]');
  button.type = 'button'; // so pressing Enter in a box signs in, instead of asking for a code
  if (+button.dataset.wait > 0) waitToResend(button, +button.dataset.wait);

  button.addEventListener('click', async () => {
    const phone = form.elements.phone;
    const problem = problemWith(phone);
    showProblem(phone, problem);
    if (problem) { phone.focus(); return; }

    const data = new FormData(form);
    data.set('action', 'send');
    data.set('ajax', '1');
    button.disabled = true;
    button.setAttribute('aria-busy', 'true');
    try {
      const answer = await (await fetch(location.href, { method: 'POST', body: data, headers: { Accept: 'application/json' } })).json();
      status.textContent = answer.message;
      status.className = 'code-status ' + (answer.ok ? 'ok' : 'error');
      button.removeAttribute('aria-busy');
      if (answer.wait > 0) waitToResend(button, answer.wait);
      else button.disabled = false;
      if (answer.ok) form.elements.code.focus();
    } catch {
      // No answer we understand (the form may have timed out): send the form the ordinary way
      const send = document.createElement('input');
      send.type = 'hidden';
      send.name = 'action';
      send.value = 'send';
      form.append(send);
      form.submit();
    }
  });
});

// Lesson form: show only the fields that suit the kind of lesson chosen
document.querySelectorAll('[data-lesson-form]').forEach(form => {
  const kind = form.elements.kind;
  const show = () => form.querySelectorAll('[data-kinds]').forEach(el => {
    el.hidden = !el.dataset.kinds.split(' ').includes(kind.value);
  });
  kind.addEventListener('change', show);
  show();
});

// After a quiz is marked, take the learner to their score
const quizResult = document.getElementById('result');
if (quizResult && location.hash === '#result') quizResult.focus();

// Online classroom: the video room inside the page, when the site has its own Jitsi server
const room = document.getElementById('room');
if (room && window.JitsiMeetExternalAPI) {
  room.textContent = '';
  new JitsiMeetExternalAPI(room.dataset.domain, {
    roomName: room.dataset.room,
    parentNode: room,
    width: '100%',
    height: '100%',
    userInfo: { displayName: room.dataset.name },
    configOverwrite: { subject: room.dataset.subject },
  });
}

// A classroom that is not open yet reloads itself when it opens
document.querySelectorAll('[data-reload-at]').forEach(el => {
  const wait = el.dataset.reloadAt * 1000 - Date.now();
  if (wait < 24 * 3600 * 1000) setTimeout(() => location.reload(), Math.max(wait, 0) + 2000);
});
