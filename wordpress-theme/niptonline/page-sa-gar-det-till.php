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
  <section id="timeline-scroll-wrapper" style="position:relative;height:1920px;">
    <div class="timeline-sticky">
      <div class="wrap" style="width:100%;">

        <div style="max-width:640px;margin:0 auto;text-align:center;">
          <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:14px;">Så går det till</div>
          <h1 class="display-h hero-anim-2" style="font-size:34px;line-height:1.15;letter-spacing:-0.01em;">
            Fyra enkla steg, från beställning till svar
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
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step2-real.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Beställ så skickas provkitet hem</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Välj provpaket och betala med kort, Klarna eller Swish. Provkitet, med allt du behöver och en förbetald fraktsedel, skickas inom 24 timmar. Beställ gärna några dagar innan du vill ta provet, så hinner kitet fram.</p>
        </div>
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">2</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step3.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Hitta din närmaste klinik</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Vi finns på över 160 platser från Ystad till Kiruna. Sök upp en av våra samarbetande kliniker. Många tar emot drop-in, men vissa kräver tidsbokning — kontrollera det innan du åker. Blodprovet tas enkelt och tryggt, från graviditetsvecka 10+0.</p>
          <a class="text-link" href="<?php echo esc_url( home_url( '/har-finns-vi/#karta' ) ); ?>" style="margin-top:12px;font-size:13.5px;">Se kartan över provtagningsställen →</a>
        </div>
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">3</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step4-postombud-v2.jpg" alt="" style="width:100%;height:100%;object-fit:cover;object-position:50% 25%;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Lämna in provkitet hos ett PostNord-ombud</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Efter provtagningen lämnar du in kitet hos närmaste PostNord-ombud. Fraktsedeln är redan betald, och provet skickas direkt till labbet i Göteborg.</p>
        </div>
        <div class="mobile-step-card" style="scroll-snap-align:center;flex:0 0 78%;max-width:300px;background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:18px;box-sizing:border-box;">
          <div style="display:flex;align-items:center;gap:10px;margin-bottom:12px;">
            <div style="width:30px;height:30px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;font-family:var(--font-sans);display:flex;align-items:center;justify-content:center;flex-shrink:0;">4</div>
          </div>
          <div style="border-radius:var(--r-card-sm);overflow:hidden;height:150px;margin-bottom:14px;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-svar.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <h3 class="h-benefit" style="font-size:17px;line-height:1.3;">Provet analyseras och du får ditt svar</h3>
          <p style="margin-top:8px;font-size:13.5px;line-height:1.55;color:var(--body-text);">Ditt blodprov analyseras hos vår samarbetspartner Life Genomics med senaste NIPT-tekniken. Svaret levereras i din krypterade patientportal inom 6–10 arbetsdagar. Vid förhöjd sannolikhet bokar vi in ett digitalt läkarmöte för att gå igenom resultatet och planera nästa steg.</p>
        </div>

          </div>
          <div class="mobile-dots" style="display:flex;justify-content:center;gap:6px;margin-top:12px;"><span class="mobile-dot active" data-index="0"></span><span class="mobile-dot" data-index="1"></span><span class="mobile-dot" data-index="2"></span><span class="mobile-dot" data-index="3"></span></div>
        </div>

        <div class="timeline-row" style="position:relative;display:grid;grid-template-columns:repeat(4,1fr);max-width:900px;margin:32px auto 0;">
          <div class="timeline-line-base" style="position:absolute;top:24px;left:12.5%;right:12.5%;height:3px;background:var(--mist);z-index:0;"></div>
          <div class="timeline-line-fill" id="timeline-fill" style="position:absolute;top:24px;left:12.5%;width:0%;height:3px;background:var(--rose);z-index:1;"></div>
          
        <div class="timeline-step" data-index="0" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">1</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Beställ &amp; få kit</div>
        </div>
        <div class="timeline-step" data-index="1" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">2</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Hitta klinik</div>
        </div>
        <div class="timeline-step" data-index="2" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">3</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Lämna in kitet</div>
        </div>
        <div class="timeline-step" data-index="3" style="position:relative;z-index:2;display:flex;flex-direction:column;align-items:center;">
          <div class="timeline-circle" style="width:48px;height:48px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:15px;font-family:var(--font-sans);transition:background-color 220ms ease, color 220ms ease, transform 220ms ease;">
            <span class="circle-num">4</span>
          </div>
          <div class="timeline-label" style="margin-top:12px;font-size:12px;font-weight:600;text-align:center;color:var(--body-text);max-width:110px;line-height:1.35;">Analys &amp; svar</div>
        </div>
        </div>

        <div class="timeline-panel" style="margin-top:32px;max-width:900px;margin-left:auto;margin-right:auto;display:grid;grid-template-columns:0.9fr 1.1fr;gap:40px;align-items:center;">
          <div class="timeline-panel-img panel-fade" id="panel-img-wrap" style="border-radius:var(--r-card);overflow:hidden;height:220px;">
            <img id="panel-img" src="<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step2-real.jpg" alt="" style="width:100%;height:100%;object-fit:cover;display:block;">
          </div>
          <div class="panel-fade" id="panel-text-wrap">
            <div class="eyebrow" id="panel-eyebrow">Steg 1 av 4</div>
            <h2 style="font-size:24px;line-height:1.25;margin-top:8px;" id="panel-title">Beställ så skickas provkitet hem</h2>
            <p style="margin-top:10px;font-size:14px;line-height:1.6;color:var(--body-text);" id="panel-desc">Välj provpaket och betala med kort, Klarna eller Swish. Provkitet, med allt du behöver och en förbetald fraktsedel, skickas inom 24 timmar. Beställ gärna några dagar innan du vill ta provet, så hinner kitet fram.</p>
            <a class="text-link" id="panel-link" href="<?php echo esc_url( home_url( '/har-finns-vi/#karta' ) ); ?>" style="margin-top:14px;display:none;">Se kartan över provtagningsställen →</a>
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
var steps = [{"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step2-real.jpg", "title": "Best\u00e4ll s\u00e5 skickas provkitet hem", "desc": "V\u00e4lj provpaket och betala med kort, Klarna eller Swish. Provkitet, med allt du beh\u00f6ver och en f\u00f6rbetald fraktsedel, skickas inom 24 timmar. Best\u00e4ll g\u00e4rna n\u00e5gra dagar innan du vill ta provet, s\u00e5 hinner kitet fram.", "label": "Best\u00e4ll & f\u00e5 kit", "pos": ""}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step3.jpg", "title": "Hitta din n\u00e4rmaste klinik", "desc": "Vi finns p\u00e5 \u00f6ver 160 platser fr\u00e5n Ystad till Kiruna. S\u00f6k upp en av v\u00e5ra samarbetande kliniker. M\u00e5nga tar emot drop-in, men vissa kr\u00e4ver tidsbokning \u2014 kontrollera det innan du \u00e5ker. Blodprovet tas enkelt och tryggt, fr\u00e5n graviditetsvecka 10+0.", "label": "Hitta klinik", "pos": ""}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/timeline-step4-postombud-v2.jpg", "title": "L\u00e4mna in provkitet hos ett PostNord-ombud", "desc": "Efter provtagningen l\u00e4mnar du in kitet hos n\u00e4rmaste PostNord-ombud. Fraktsedeln \u00e4r redan betald, och provet skickas direkt till labbet i G\u00f6teborg.", "label": "L\u00e4mna in kitet", "pos": "50% 25%"}, {"img": "<?php echo NIPT_THEME_URL; ?>/assets/images/ai-svar.jpg", "title": "Provet analyseras och du f\u00e5r ditt svar", "desc": "Ditt blodprov analyseras hos v\u00e5r samarbetspartner Life Genomics med senaste NIPT-tekniken. Svaret levereras i din krypterade patientportal inom 6\u201310 arbetsdagar. Vid f\u00f6rh\u00f6jd sannolikhet bokar vi in ett digitalt l\u00e4karm\u00f6te f\u00f6r att g\u00e5 igenom resultatet och planera n\u00e4sta steg.", "label": "Analys & svar", "pos": ""}];
  var wrapper = document.getElementById('timeline-scroll-wrapper');
  var fill = document.getElementById('timeline-fill');
  var stepEls = Array.prototype.slice.call(document.querySelectorAll('.timeline-step'));
  var panelImg = document.getElementById('panel-img');
  var panelEyebrow = document.getElementById('panel-eyebrow');
  var panelTitle = document.getElementById('panel-title');
  var panelDesc = document.getElementById('panel-desc');
  var panelLink = document.getElementById('panel-link');
  var imgWrap = document.getElementById('panel-img-wrap');
  var textWrap = document.getElementById('panel-text-wrap');
  var N = steps.length;
  var lastActive = 0;

  function applyStep(i) {
    imgWrap.style.opacity = '0';
    textWrap.style.opacity = '0';
    setTimeout(function() {
      panelImg.src = steps[i].img;
      panelImg.style.objectPosition = steps[i].pos || '';
      panelEyebrow.textContent = 'Steg ' + (i + 1) + ' av ' + N;
      panelTitle.textContent = steps[i].title;
      panelDesc.textContent = steps[i].desc;
      panelLink.style.display = (i === 1) ? 'inline-flex' : 'none';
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

    fill.style.width = (p * 75) + '%';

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
