<?php get_header(); ?>

<style>
  /* Pin the timeline below the sticky site header (92px) so the heading is
     never clipped as it becomes sticky. */
  .timeline-sticky{
    position:sticky;
    top:92px;
    height:calc(100vh - 92px);
    min-height:480px;
    max-height:640px;
    display:flex;
    flex-direction:column;
    justify-content:flex-start;
    padding:32px 20px 28px;
    box-sizing:border-box;
  }
  /* Steps are clickable jump targets. */
  .timeline-step{ cursor:pointer; }
  .timeline-step:hover .timeline-circle,
  .timeline-step:focus-visible .timeline-circle{
    transform:scale(1.12);
    box-shadow:0 4px 14px rgba(181,103,122,0.35);
  }
  .timeline-step:focus-visible{ outline:none; }
  .timeline-step:focus-visible .timeline-label{ color:var(--rose-deep); }
</style>

<!-- SCROLL-DRIVEN TIMELINE (heading stays pinned alongside it) -->
  <section id="timeline-scroll-wrapper" style="position:relative;height:2880px;">
    <div class="timeline-sticky">
      <div class="wrap" style="width:100%;">

        <div style="max-width:640px;margin:0 auto;text-align:center;">
          <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:14px;">Så går det till</div>
          <h1 class="display-h hero-anim-2" style="font-size:34px;line-height:1.15;letter-spacing:-0.01em;">
            Sex enkla steg, från beställning till svar
          </h1>
          <p class="hero-anim-3 timeline-lead" style="margin-top:10px;font-size:15px;line-height:1.5;">
            Scrolla dig igenom hela resan — vi visar exakt vad som händer, och när.
          </p>
        </div>

        <div class="mobile-carousel" style="display:none;margin-top:20px;">
          <div class="mobile-carousel-track" id="mobile-carousel-track" style="display:flex;gap:14px;overflow-x:auto;scroll-snap-type:x mandatory;-webkit-overflow-scrolling:touch;margin:0 -20px;padding:4px 20px 10px;">
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">1</div>
            <div style="display:none;">Steg1 av 6</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step1.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Välj provpaket och betala</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Läs igenom provpaketen och välj det som passar dig. Betala enkelt med kort, Klarna eller Swish. Beställ gärna några dagar innan du vill ta provet, så hinner kitet fram i tid.</p>
        </div>
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">2</div>
            <div style="display:none;">Steg2 av 6</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step2-real.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Ditt provkit skickas hem</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Ett provtagningskit med allt du behöver — inklusive en förbetald retursedel — skickas till dig inom 24 timmar efter din beställning.</p>
        </div>
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">3</div>
            <div style="display:none;">Steg3 av 6</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step3.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Hitta din närmaste klinik</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Sök upp en av våra samarbetande kliniker. Många tar emot drop-in, men vissa kräver tidsbokning — kontrollera det innan du åker. Blodprovet tas enkelt och tryggt, från graviditetsvecka 10+0.</p>
        </div>
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">4</div>
            <div style="display:none;">Steg4 av 6</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step4-real.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Skicka tillbaka provkit</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Provkitet med innehållet skickas tillbaka till labbet i Göteborg med förbetald fraktsedel.</p>
        </div>
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">5</div>
            <div style="display:none;">Steg5 av 6</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step5.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Provet analyseras</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Väl framme analyseras ditt blodprov hos vår samarbetspartner Life Genomics med senaste NIPT-tekniken.</p>
        </div>
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">6</div>
            <div style="display:none;">Steg6 av 6</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-svar.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Du får ditt svar</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Svaret levereras i din krypterade patientportal inom 6–10 arbetsdagar. Vid förhöjd sannolikhet bokar vi in ett digitalt läkarmöte för att gå igenom resultatet.</p>
        </div>
          </div>
          <div class="mobile-dots" style="display:flex;justify-content:center;gap:6px;margin-top:12px;"><span class="mobile-dot active" data-index="0"></span><span class="mobile-dot" data-index="1"></span><span class="mobile-dot" data-index="2"></span><span class="mobile-dot" data-index="3"></span><span class="mobile-dot" data-index="4"></span><span class="mobile-dot" data-index="5"></span></div>
        </div>

        <div class="timeline-row" style="position:relative;display:grid;grid-template-columns:repeat(6,1fr);max-width:900px;margin:32px auto 0;">
          <div class="timeline-line-base" style="position:absolute;top:24px;left:8.333%;right:8.333%;height:3px;background:var(--mist);z-index:0;"></div>
          <div class="timeline-line-fill" id="timeline-fill" style="position:absolute;top:24px;left:8.333%;width:0%;height:3px;background:var(--rose);z-index:1;"></div>
          
        <div class="timeline-step" data-index="0" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">1</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Välj &amp; betala</div>
        </div>
        <div class="timeline-step" data-index="1" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">2</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Provkit hemskickat</div>
        </div>
        <div class="timeline-step" data-index="2" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">3</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Hitta klinik</div>
        </div>
        <div class="timeline-step" data-index="3" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">4</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Skicka tillbaka</div>
        </div>
        <div class="timeline-step" data-index="4" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">5</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Analys i labbet</div>
        </div>
        <div class="timeline-step" data-index="5" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">6</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Få ditt svar</div>
        </div>
        </div>

        <div class="timeline-panel" style="margin-top:32px;max-width:900px;margin-left:auto;margin-right:auto;display:grid;grid-template-columns:0.9fr 1.1fr;gap:40px;align-items:center;">
          <div class="timeline-panel-img panel-fade" id="panel-img-wrap" style="border-radius:var(--r-card);overflow:hidden;height:220px;">
            <img id="panel-img" src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step1.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <div class="panel-fade" id="panel-text-wrap">
            <div class="eyebrow" id="panel-eyebrow">Steg 1 av 6</div>
            <h2 style="font-size:24px;line-height:1.25;margin-top:8px;" id="panel-title">Välj provpaket och betala</h2>
            <p style="margin-top:10px;font-size:14px;line-height:1.6;color:var(--body-text);" id="panel-desc">Läs igenom provpaketen och välj det som passar dig. Betala enkelt med kort, Klarna eller Swish.</p>
          </div>
        </div>

      </div>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Redo?</div>
      <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Beställ NIPT idag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Tryggt, enkelt och tillförlitligt — hela vägen till svaret.</p>
      <a href="<?php echo esc_url( home_url( '/' ) ); ?>#priser" class="pill-btn pill-white" style="margin-top:30px;">Se provpaket &amp; pris</a>
    </div>
  </section>
<script>
var steps = [{"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step1.jpg", "title": "V\u00e4lj provpaket och betala", "desc": "L\u00e4s igenom provpaketen och v\u00e4lj det som passar dig. Betala enkelt med kort, Klarna eller Swish. Best\u00e4ll g\u00e4rna n\u00e5gra dagar innan du vill ta provet, s\u00e5 hinner kitet fram i tid.", "label": "V\u00e4lj & betala"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step2-real.jpg", "title": "Ditt provkit skickas hem", "desc": "Ett provtagningskit med allt du beh\u00f6ver \u2014 inklusive en f\u00f6rbetald retursedel \u2014 skickas till dig inom 24 timmar efter din beställning.", "label": "Provkit hemskickat"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step3.jpg", "title": "Hitta din n\u00e4rmaste klinik", "desc": "S\u00f6k upp en av v\u00e5ra samarbetande kliniker. M\u00e5nga tar emot drop-in, men vissa kr\u00e4ver tidsbokning \u2014 kontrollera det innan du \u00e5ker. Blodprovet tas enkelt och tryggt, fr\u00e5n graviditetsvecka 10+0.", "label": "Hitta klinik"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step4-real.jpg", "title": "Skicka tillbaka provkit", "desc": "Provkitet med inneh\u00e5llet skickas tillbaka till labbet i G\u00f6teborg med f\u00f6rbetald fraktsedel.", "label": "Skicka tillbaka"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step5.jpg", "title": "Provet analyseras", "desc": "V\u00e4l framme analyseras ditt blodprov hos v\u00e5r samarbetspartner Life Genomics med senaste NIPT-tekniken.", "label": "Analys i labbet"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/ai-svar.jpg", "title": "Du f\u00e5r ditt svar", "desc": "Svaret levereras i din krypterade patientportal inom 6\u201310 arbetsdagar. Vid f\u00f6rh\u00f6jd sannolikhet bokar vi in ett digitalt l\u00e4karm\u00f6te f\u00f6r att g\u00e5 igenom resultatet.", "label": "F\u00e5 ditt svar"}];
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

  // Click / keyboard: jump to a step by scrolling to the matching progress point.
  function goToStep(i) {
    var total = wrapper.offsetHeight - (window.innerHeight || document.documentElement.clientHeight);
    if (total <= 0) return;
    var wrapperTopDoc = wrapper.getBoundingClientRect().top + window.pageYOffset;
    var target = wrapperTopDoc + (i / (N - 1)) * total;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    window.scrollTo({ top: Math.round(target), behavior: reduce ? 'auto' : 'smooth' });
  }
  stepEls.forEach(function(el, i) {
    el.setAttribute('role', 'button');
    el.setAttribute('tabindex', '0');
    el.setAttribute('aria-label', 'Gå till steg ' + (i + 1) + ': ' + steps[i].label);
    el.addEventListener('click', function() { goToStep(i); });
    el.addEventListener('keydown', function(e) {
      if (e.key === 'Enter' || e.key === ' ' || e.key === 'Spacebar') { e.preventDefault(); goToStep(i); }
    });
  });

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
</script>

<?php get_footer(); ?>
