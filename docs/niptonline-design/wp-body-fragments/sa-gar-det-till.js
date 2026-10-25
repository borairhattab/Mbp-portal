var steps = [{"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step1.jpg", "title": "V\u00e4lj provpaket och betala", "desc": "L\u00e4s igenom provpaketen och v\u00e4lj det som passar dig. Betala enkelt med kort, Klarna eller Swish.", "label": "V\u00e4lj & betala"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step2-real.jpg", "title": "Ditt provkit skickas hem", "desc": "Ett provtagningskit med allt du beh\u00f6ver \u2014 inklusive en f\u00f6rbetald retursedel \u2014 skickas hem till dig.", "label": "Provkit hemskickat"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step3.jpg", "title": "Hitta din n\u00e4rmaste klinik", "desc": "S\u00f6k upp en av v\u00e5ra samarbetande kliniker. M\u00e5nga tar emot drop-in, men vissa kr\u00e4ver tidsbokning \u2014 kontrollera det innan du \u00e5ker. En legitimerad v\u00e5rdgivare tar ditt blodprov \u2014 enkelt och tryggt, fr\u00e5n graviditetsvecka 10+0.", "label": "Hitta klinik"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step4-real.jpg", "title": "Skicka tillbaka provkit", "desc": "Provkitet med inneh\u00e5llet skickas tillbaka till labbet i G\u00f6teborg med f\u00f6rbetald fraktsedel.", "label": "Skicka tillbaka"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step5.jpg", "title": "Provet analyseras", "desc": "V\u00e4l framme analyseras ditt blodprov i v\u00e5rt ackrediterade laboratorium med senaste NIPT-tekniken.", "label": "Analys i labbet"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/ai-svar.jpg", "title": "Du f\u00e5r ditt svar", "desc": "Svaret levereras i din krypterade patientportal inom 6\u201310 arbetsdagar. Vid f\u00f6rh\u00f6jd sannolikhet bokar vi in ett digitalt l\u00e4karm\u00f6te f\u00f6r att g\u00e5 igenom resultatet.", "label": "F\u00e5 ditt svar"}];
  var wrapper = document.getElementById('timeline-scroll-wrapper');
  var fill = document.getElementById('timeline-fill');
  var stepEls = Array.prototype.slice.call(document.querySelectorAll('.timeline-step'));
  var panelImg = document.getElementById('panel-img');
  var panelEyebrow = document.getElementById('panel-eyebrow');
  var panelTitle = document.getElementById('panel-title');
  var panelDesc = document.getElementById('panel-desc');
  var imgWrap = document.getElementById('panel-img-wrap');
  var textWrap = document.getElementById('panel-text-wrap');
  var N = steps.length;
  var lastActive = 0;

  function applyStep(i) {
    imgWrap.style.opacity = '0';
    textWrap.style.opacity = '0';
    setTimeout(function() {
      panelImg.src = steps[i].img;
      panelEyebrow.textContent = 'Steg ' + (i + 1) + ' av ' + N;
      panelTitle.textContent = steps[i].title;
      panelDesc.textContent = steps[i].desc;
      imgWrap.style.opacity = '1';
      textWrap.style.opacity = '1';
    }, 180);
  }

  function update() {
    var rect = wrapper.getBoundingClientRect();
    var vh = window.innerHeight || document.documentElement.clientHeight;
    var total = rect.height - vh;
    var p = total > 0 ? (-rect.top) / total : 0;
    p = Math.max(0, Math.min(1, p));

    fill.style.width = (p * 83.333) + '%';

    var active = Math.round(p * (N - 1));
    active = Math.max(0, Math.min(N - 1, active));

    stepEls.forEach(function(el, i) {
      el.classList.remove('completed', 'active');
      var circle = el.querySelector('.circle-num');
      if (i < active) el.classList.add('completed');
      else if (i === active) el.classList.add('active');
      circle.textContent = (i < active) ? '✓' : String(i + 1);
    });

    if (active !== lastActive || (imgWrap.style.opacity === '' )) {
      lastActive = active;
      applyStep(active);
    }
  }

  var ticking = false;
  function onScroll() {
    if (ticking) return;
    ticking = true;
    requestAnimationFrame(function() { update(); ticking = false; });
  }

  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);
  update();

  (function() {
    var track = document.getElementById('mobile-carousel-track');
    if (!track) return;
    var dots = Array.prototype.slice.call(track.parentElement.querySelectorAll('.mobile-dot'));
    var cards = Array.prototype.slice.call(track.querySelectorAll('.mobile-step-card'));
    if (!dots.length || !cards.length) return;

    var ticking2 = false;
    var updateDots = function() {
      var trackCenter = track.scrollLeft + track.clientWidth / 2;
      var closest = 0;
      var closestDist = Infinity;
      cards.forEach(function(card, i) {
        var cardCenter = card.offsetLeft + card.offsetWidth / 2;
        var dist = Math.abs(cardCenter - trackCenter);
        if (dist < closestDist) { closestDist = dist; closest = i; }
      });
      dots.forEach(function(d, i) { d.classList.toggle('active', i === closest); });
    };
    track.addEventListener('scroll', function() {
      if (ticking2) return;
      ticking2 = true;
      requestAnimationFrame(function() { updateDots(); ticking2 = false; });
    }, { passive: true });
    updateDots();
  })();