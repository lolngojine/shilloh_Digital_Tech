<?php
// Home page.
declare(strict_types=1);
require __DIR__ . '/includes/bootstrap.php';
require __DIR__ . '/includes/layout.php';
require __DIR__ . '/includes/cards.php';

$types = ['Training', 'Enrolment', 'Help choosing a course', 'Mentorship', 'Speaking or workshop', 'Password reset', 'Something else'];
$errors = [];
if (is_post()) { // contact form
    if (post('name') === '') $errors['name'] = 'Enter your name.';
    if (!filter_var(post('email'), FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';
    if (post('message', 4000) === '') $errors['message'] = 'Write a message.';
    if (time() - ($_SESSION['last_message'] ?? 0) < 30) $errors[] = 'You have just sent a message. Please wait a moment before sending another.';
    if (!$errors) {
        if (post('website') === '') { // the hidden field is only ever filled in by bots
            q('INSERT INTO messages (name, email, phone, type, message) VALUES (?, ?, ?, ?, ?)',
                [post('name', 120), post('email'), post('phone', 30) ?: null, in_array(post('type'), $types, true) ? post('type') : 'Something else', post('message', 4000)]);
        }
        $_SESSION['last_message'] = time();
        $_SESSION['sent'] = true;
        header('Location: ' . url() . '#contact');
        exit;
    }
}
$sent = !empty($_SESSION['sent']);
unset($_SESSION['sent']);
$trainings = open_trainings(4);
$sessions = open_sessions(4);

// Hero background: any video (mp4/webm) or photos (jpg/png/webp) dropped into Images/hero/.
// A video wins over photos (the first photo becomes its poster); several photos rotate as a slideshow.
$heroVideos = $heroImages = [];
foreach (is_dir(__DIR__ . '/Images/hero') ? scandir(__DIR__ . '/Images/hero') : [] as $f) {
    $ext = strtolower(pathinfo($f, PATHINFO_EXTENSION));
    $src = url('Images/hero/' . rawurlencode($f));
    if (in_array($ext, ['mp4', 'webm'], true)) $heroVideos[$ext === 'webm' ? 'video/webm' : 'video/mp4'] = $src;
    elseif (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'avif'], true)) $heroImages[] = $src;
}
public_header('Cybersecurity, AI and Linux training with Jane Mugi'); ?>

<section class="hero">
  <div class="hero-bg" aria-hidden="true">
    <?php if ($heroVideos): ?>
      <video class="hero-video" autoplay muted loop playsinline preload="metadata"<?= $heroImages ? ' poster="' . e($heroImages[0]) . '"' : '' ?>>
        <?php ksort($heroVideos); /* webm before mp4 */ foreach (array_reverse($heroVideos) as $type => $src): ?>
          <source src="<?= e($src) ?>" type="<?= $type ?>">
        <?php endforeach; ?>
      </video>
    <?php elseif ($heroImages): ?>
      <?php foreach ($heroImages as $i => $src): ?>
        <div class="hero-slide<?= $i === 0 ? ' is-active' : '' ?>" <?= $i === 0 ? 'style' : 'data-bg' ?>="<?= $i === 0 ? e("background-image:url('$src')") : e($src) ?>"></div>
      <?php endforeach; ?>
    <?php else: ?>
      <div class="hero-fx"><span></span><span></span><span></span></div>
    <?php endif; ?>
  </div>
  <button class="hero-pause" type="button" aria-pressed="false">Pause background</button>
  <div class="wrap hero-grid">
    <div>
      <h1>Learn cybersecurity, AI and Linux by doing it, with Jane Mugi.</h1>
      <p class="lead">Jane is an IBM SkillsBuild trainer, a Red Hat Academy instructor and a student mentor at JKUAT. Join a training, or book time with her one to one.</p>
      <div class="actions">
        <a class="btn" href="<?= url('student/book.php') ?>">Book an appointment</a>
        <a class="btn btn-ghost" href="<?= url('trainings.php') ?>">See open trainings</a>
      </div>
    </div>
    <div class="terminal" role="img" aria-label="Terminal window introducing the trainer">
      <div class="term-bar">shilloh@training: ~</div>
      <pre id="term" data-lines='["$ whoami", "jane-mugi: trainer, instructor, mentor", "$ ls skills/", "cybersecurity  ai  linux", "$ uname -a", "Linux shilloh-lab 5.14.0 x86_64 GNU/Linux", "$ sudo systemctl status firewalld", "Active: active (running)", "$ chmod 700 secrets.txt", "$ ls -l secrets.txt", "-rwx------ 1 jane students 0 secrets.txt", "$ cat teaching.txt", "Learn by doing. Break it, fix it, understand it.", "$ sudo mentor --start", "Ready when you are_"]'></pre>
    </div>
  </div>
</section>

<section id="roles" class="section alt">
  <div class="wrap">
    <h2>Who you will learn with</h2>
    <dl class="roles-row">
      <div><dt>IBM SkillsBuild trainer</dt><dd>Cybersecurity, AI and digital skills, taught through the IBM SkillsBuild programme.</dd></div>
      <div><dt>Red Hat Academy instructor</dt><dd>Linux and Red Hat pathways, taught through JKUAT.</dd></div>
      <div><dt>Student mentor at JKUAT</dt><dd>Guidance on courses, certifications, projects and first jobs in tech.</dd></div>
    </dl>
  </div>
</section>

<section id="open" class="section">
  <div class="wrap">
    <div class="section-head"><h2>Open for enrolment</h2><a class="link" href="<?= url('trainings.php') ?>">All trainings and sessions</a></div>
    <?php training_list($trainings) ?>
    <?php if ($sessions): ?>
      <h2 class="spaced">Single sessions you can join</h2>
      <?php session_list($sessions) ?>
    <?php endif ?>
  </div>
</section>

<section id="programs" class="section alt">
  <div class="wrap">
    <h2>What Jane teaches</h2>
    <p class="section-lead">Each program mixes short lessons with lab work. Pick one, or ask for a custom course for your team.</p>
    <ul class="cards">
      <li>
        <div>
          <h3>Cybersecurity</h3>
          <p>Threats, safe networks, ethical hacking basics and security awareness for staff.</p>
        </div>
        <p class="meta">4 to 8 weeks<br>Online or in person</p>
        <a class="link" href="#contact" data-type="Training">Enquire</a>
      </li>
      <li>
        <div>
          <h3>Artificial Intelligence</h3>
          <p>How AI works, using AI tools well at work and in study, and building first projects.</p>
        </div>
        <p class="meta">2 to 6 weeks<br>Online or in person</p>
        <a class="link" href="#contact" data-type="Training">Enquire</a>
      </li>
      <li>
        <div>
          <h3>Linux and Red Hat</h3>
          <p>Command line, users, permissions, services and servers, aligned to Red Hat Academy pathways.</p>
        </div>
        <p class="meta">6 to 10 weeks<br>Lab based</p>
        <a class="link" href="#contact" data-type="Training">Enquire</a>
      </li>
      <li>
        <div>
          <h3>Corporate and institutional training</h3>
          <p>Workshops and staff training for companies, NGOs, colleges and schools.</p>
        </div>
        <p class="meta">Custom length<br>On site or online</p>
        <a class="link" href="#contact" data-type="Training">Request a quote</a>
      </li>
    </ul>
  </div>
</section>

<section id="about" class="section">
  <div class="wrap about-grid">
    <img class="portrait" src="Images/jane-portrait.png" width="487" height="640" alt="Jane Mugi">
    <div>
      <h2>About Jane</h2>
      <p>Jane Mugi teaches cybersecurity, AI and Linux to university students and working professionals. She believes people learn technology fastest when they use it, so her sessions are built around labs, real scenarios and honest feedback.</p>
      <p>Shilloh Digital Tech is her training company. It brings the same practical approach to schools, businesses and individuals who want skills they can use on Monday morning.</p>
    </div>
  </div>
</section>

<section id="videos" class="section alt">
  <div class="wrap">
    <h2>What we do</h2>
    <p class="section-lead">Clips from classes, labs and mentoring sessions.</p>
    <div class="videos">
      <a class="video" data-video="sWbUDq4S6Y8" href="https://www.youtube.com/watch?v=sWbUDq4S6Y8&amp;autoplay=1" target="_blank" rel="noopener noreferrer" aria-label="Watch video: Linux lab session on YouTube"><span class="play" aria-hidden="true"></span><strong>Linux lab session</strong><small>JKUAT students</small></a>
      <a class="video" data-video="IVquJh3DXUA" href="https://www.youtube.com/watch?v=IVquJh3DXUA&amp;autoplay=1" target="_blank" rel="noopener noreferrer" aria-label="Watch video: Cybersecurity workshop on YouTube"><span class="play" aria-hidden="true"></span><strong>Cybersecurity workshop</strong><small>IBM SkillsBuild</small></a>
      <a class="video" data-video="GDPjY7DKpSQ" href="https://www.youtube.com/watch?v=GDPjY7DKpSQ&amp;autoplay=1" target="_blank" rel="noopener noreferrer" aria-label="Watch video: Mentoring students on YouTube"><span class="play" aria-hidden="true"></span><strong>Mentoring students</strong><small>Career guidance</small></a>
    </div>
    <p class="more"><a class="link" href="https://www.youtube.com/watch?v=xqKw7qsOc1Q" target="_blank" rel="noopener noreferrer">Watch another video on YouTube</a></p>
  </div>
</section>

<section id="mentorship" class="section">
  <div class="wrap mentor">
    <div>
      <h2>Mentorship</h2>
      <p>One-to-one guidance for students and early-career professionals who want a clear path into cybersecurity, AI or Linux administration.</p>
      <a class="btn" href="<?= url('student/book.php') ?>">Book a mentorship session</a>
    </div>
    <ul class="checks">
      <li>A learning plan built around your goals</li>
      <li>Regular sessions with feedback on your work</li>
      <li>Help choosing certifications and projects</li>
      <li>CV and interview preparation</li>
    </ul>
  </div>
</section>

<section class="section alt">
  <div class="wrap">
    <h2>What learners say</h2>
    <div class="quotes">
      <blockquote><p>I got more skills that landed me to a good paying work, through gaining more skills.</p><footer>Daniel <br> ICT Officer - NextGenTech</footer></blockquote>
      <blockquote><p>This is where experts are molded in safe hands of <b>Jane Mugi</b>.</p><footer>Lolngojine <br>Student - JKUAT</footer></blockquote>
    </div>
  </div>
</section>

<section id="contact" class="section contact">
  <div class="wrap contact-grid">
    <div>
      <h2>Start a conversation</h2>
      <p>Tell us what you need and we will reply as soon as possible.</p>
      <ul class="reach">
        <li><a href="mailto:info@shillohdigitaltech.com">info@shillohdigitaltech.com</a></li>
        <li><a href="https://wa.me/254742527442">WhatsApp: +254 742 527 442</a></li>
      </ul>
    </div>
    <form method="post" action="#contact" class="form-card">
      <?php
      if ($sent) echo '<p class="notice ok" role="status">Thank you. Your message has been received.</p>';
      errors_box($errors);
      echo csrf_field();
      field('name', 'Your name', post('name'), 'text', 'required maxlength="120" autocomplete="name"');
      field('email', 'Email', post('email'), 'email', 'required autocomplete="email"');
      field('phone', 'Phone (optional)', post('phone'), 'tel', 'maxlength="30" autocomplete="tel"');
      ?>
      <label>I am enquiring about
        <select name="type" id="type">
          <?php foreach ($types as $type): ?><option<?= post('type') === $type ? ' selected' : '' ?>><?= e($type) ?></option><?php endforeach ?>
        </select>
      </label>
      <?php area('message', 'Message', post('message', 4000), 4, 'required maxlength="4000"') ?>
      <div class="trap" aria-hidden="true"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
      <button class="btn" type="submit">Send message</button>
    </form>
  </div>
</section>

<?php public_footer();
