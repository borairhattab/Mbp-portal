<?php
/**
 * Engelsk startsida (/en/). Kondenserad spegling av front-page.php —
 * samma varumärke/klasser, översatt copy. Kassan (CTA) leder till den
 * befintliga svenska /kassa/ (se plan: ägarbeslut att hålla betalflödet
 * svenskt för nu). Interna länkar till djupare innehåll pekar vidare
 * till de svenska sidorna, precis som footern gör.
 */
$nipt_en_faq = [
  'What is NIPT?' => 'NIPT (Non-Invasive Prenatal Testing) is a blood test that analyzes cell-free fetal DNA in the pregnant person\'s blood to assess the probability of certain chromosomal variations in the fetus.',
  'When can I take the test?' => 'The test can be taken from pregnancy week 10+0. We recommend ordering a few days before you want to take the sample, so the kit arrives in time.',
  'What does NIPT cost?' => 'From 4,290 SEK. The price includes the test kit delivered to your home, shipping, the blood draw, the analysis and the result from a doctor — no further fees apply.',
  'Where is my sample analyzed?' => 'In Gothenburg, at our partner laboratory Life Genomics — a laboratory accredited by Swedac according to ISO 15189.',
  'Is the test dangerous for me or my baby?' => 'No. NIPT is a standard blood draw from the arm and carries no risk of miscarriage, unlike invasive tests such as amniocentesis.',
  'How long until I get my result?' => 'Your result is normally delivered within 6–10 working days via your encrypted patient portal.',
  'What is the difference between the packages?' => 'Basic covers the three most common trisomies. Standard adds sex chromosome variations. Pro is our most comprehensive analysis, covering more chromosomal variations and microdeletion syndromes. If you are expecting twins, choose Twins Basic or Twins Pro instead.',
  'Do I need to have an ultrasound?' => 'We recommend having an early ultrasound before NIPT, since it confirms your exact gestational age and the number of fetuses — both important for an accurate result. That said, it is not a requirement, and the choice is entirely yours: you can order NIPT either way. An early ultrasound is normally done as part of your regular prenatal care, not something you need to book specially for this test.',
  'What happens if the test shows an increased probability?' => 'Our staff will contact you and help you with information about next steps, such as a referral for follow-up testing.',
];
get_header(); ?>

  <!-- HERO -->
  <section style="padding:40px 0 60px;">
    <div class="wrap hero-grid" style="display:grid;grid-template-columns:1.05fr 0.95fr;grid-template-areas:'heading photo' 'rest photo';column-gap:64px;row-gap:0;align-items:center;">
      <div class="hero-heading">
        <div class="eyebrow hero-anim-1" style="margin-bottom:20px;">From pregnancy week 10+0</div>
        <h1 class="display-h hero-h1-duo hero-anim-2">
          NIPT gives you peace of mind.<br class="hero-br">Peace of mind should be accessible.
        </h1>
      </div>

      <div class="hero-photo-col reveal" style="border-radius:var(--r-card);overflow:hidden;height:560px;">
        <div class="hero-video-loop" data-fade="0.55">
          <video class="hvl-v is-active" muted playsinline preload="auto" poster="<?php echo NIPT_THEME_URL; ?>/assets/images/hero-video-poster.jpg"><source src="<?php echo NIPT_THEME_URL; ?>/assets/hero-video.mp4" type="video/mp4"></video>
          <video class="hvl-v" muted playsinline preload="auto" aria-hidden="true"><source src="<?php echo NIPT_THEME_URL; ?>/assets/hero-video.mp4" type="video/mp4"></video>
        </div>
        <script>
        (function(){
          var box=document.querySelector(".hero-video-loop"); if(!box) return;
          var v=box.querySelectorAll(".hvl-v"); if(v.length<2) return;
          var FADE=parseFloat(box.getAttribute("data-fade"))||0.55, cur=0;
          var reduce=window.matchMedia&&window.matchMedia("(prefers-reduced-motion: reduce)").matches;
          for(var i=0;i<v.length;i++){ v[i].muted=true; arm(v[i]); }
          function other(){ return cur===0?1:0; }
          function arm(el){
            el.addEventListener("timeupdate",function(){
              if(el.getAttribute("data-handoff")==="1") return;
              var d=el.duration; if(!d||isNaN(d)||d===Infinity) return;
              if(el.currentTime>=d-FADE){
                el.setAttribute("data-handoff","1");
                var nx=v[other()];
                try{ nx.currentTime=0; }catch(e){}
                var p=nx.play(); if(p&&p.catch) p.catch(function(){});
                nx.classList.add("is-active"); el.classList.remove("is-active"); cur=other();
                setTimeout(function(){ el.pause(); try{ el.currentTime=0; }catch(e){} el.setAttribute("data-handoff","0"); }, FADE*1000+80);
              }
            });
          }
          if(reduce) return;
          var start=function(){ var p=v[0].play(); if(p&&p.catch) p.catch(function(){}); };
          if(v[0].readyState>=2) start(); else v[0].addEventListener("loadeddata",start,{once:true});
        })();
        </script>
      </div>

      <div class="hero-rest">
        <p class="hero-anim-3" style="margin-top:22px;font-size:17px;line-height:1.6;max-width:460px;">
          <strong>A simple, safe blood test</strong> from pregnancy week 10+0. Testing available at over <?php echo (int) niptonline_n_total(); ?> locations across Sweden, with analysis at a Swedac-accredited laboratory in Gothenburg.
        </p>

        <div class="hero-anim-3 trust-bar" style="margin-top:36px;">
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="4" y="5.5" width="16" height="15" rx="2" stroke-width="1.7"/><path d="M4 9.5H20" stroke-width="1.7"/><path d="M8 3.5V7" stroke-width="1.7" stroke-linecap="round"/><path d="M16 3.5V7" stroke-width="1.7" stroke-linecap="round"/></svg></div>
            <span>From week 10+0</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M7 3C7 3 7 8 12 12C17 16 17 21 17 21" stroke-width="1.7" stroke-linecap="round"/><path d="M17 3C17 3 17 8 12 12C7 16 7 21 7 21" stroke-width="1.7" stroke-linecap="round"/><path d="M8.3 7H15.7" stroke-width="1.4" stroke-linecap="round"/><path d="M8.3 17H15.7" stroke-width="1.4" stroke-linecap="round"/></svg></div>
            <span>Up to 102 markers</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 21C12 21 19 14.1 19 9.5C19 5.36 15.87 2 12 2C8.13 2 5 5.36 5 9.5C5 14.1 12 21 12 21Z" stroke-width="1.6" stroke-linejoin="round"/><circle cx="12" cy="9.3" r="2.6" stroke-width="1.5"/></svg></div>
            <span><?php echo (int) niptonline_n_total(); ?>+ locations</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M20 4.5V9.7a1 1 0 0 1-.29.7l-8.5 8.5a1 1 0 0 1-1.42 0l-5.19-5.19a1 1 0 0 1 0-1.42l8.5-8.5a1 1 0 0 1 .7-.29H19a1 1 0 0 1 1 1Z" stroke-width="1.6" stroke-linejoin="round"/><circle cx="15.5" cy="8.5" r="1.2" stroke-width="1.4"/></svg></div>
            <span>From 4,290 SEK</span>
          </div>
        </div>

        <div class="hero-anim-3" style="display:flex;align-items:center;gap:26px;margin-top:38px;flex-wrap:wrap;">
          <a href="#packages" class="pill-btn pill-rose">Order your test</a>
          <a href="#how-it-works" class="text-link">How it works <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        </div>
      </div>
    </div>
  </section>

  <!-- PACKAGES -->
  <section id="packages" style="padding:40px 0 90px;">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:48px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Packages &amp; pricing</div>
        <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;">Five packages, for you and your pregnancy</h2>
        <p class="reveal" style="margin-top:16px;font-size:15px;line-height:1.6;">Every tier analyzes cell-free fetal DNA from the same blood sample. The higher the tier, the more chromosomal variations it covers.</p>
      </div>

      <?php niptonline_tier_switch( 'en' ); ?>
      <div class="tier-grid" data-active="single">
        <?php niptonline_tier_cards( 'en' ); ?>
      </div>

      <div class="reveal nipt-guide" style="margin-top:40px;">
        <h3>Not sure which package to choose?</h3>
        <p>All packages analyze the same blood sample at the same laboratory. The difference is how many chromosomal variations the analysis covers.</p>
        <ul>
          <li><strong>Basic</strong> — you want to know about the three most common trisomies: Down, Edwards and Patau syndrome.</li>
          <li><strong>Standard</strong> — you also want to know about sex chromosome variations, such as Turner and Klinefelter syndrome.</li>
          <li><strong>Pro</strong> — you want the most comprehensive analysis, covering trisomy 9, 16 and 22 and 92 microdeletion syndromes.</li>
          <li><strong>Twins Basic or Twins Pro</strong> — you are expecting twins. The analysis works differently in that case, and sex chromosome variations cannot be assessed.</li>
        </ul>
        <p class="nipt-guide-f">You can change your package right up until payment at checkout.</p>
      </div>

      <div class="reveal nipt-incl-grid" style="margin-top:40px;">
        <?php niptonline_included_block( 'en' ); ?>
      </div>
    </div>
  </section>

  <!-- HOW IT WORKS -->
  <section id="how-it-works" style="background:var(--blush);padding:90px 0;">
    <div class="wrap" style="text-align:center;">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:18px;">How it works</div>
      <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;margin-bottom:20px;">Simple, from start to result</h2>
      <p class="reveal" style="max-width:520px;margin:0 auto 56px;font-size:15px;line-height:1.6;">Three key moments on your journey, from order to result.</p>

      <div class="steps-photo-row reveal" style="display:flex;align-items:flex-start;justify-content:center;gap:20px;max-width:820px;margin:0 auto 24px;">
        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-provkit.jpg" alt="Test kit" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">1</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">Order your test kit</h3>
        </div>
        <div class="step-arrow" style="padding-top:60px;flex-shrink:0;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="var(--mist)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-provtagning.jpg" alt="Blood draw at a clinic" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">2</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">Take your blood sample</h3>
        </div>
        <div class="step-arrow" style="padding-top:60px;flex-shrink:0;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="var(--mist)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-svar.jpg" alt="Result in the patient portal" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">3</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">Get your result</h3>
        </div>
      </div>

      <div class="reveal" style="margin-top:12px;">
        <a href="#packages" class="pill-btn pill-rose">Order your test</a>
      </div>
    </div>
  </section>

  <!-- WHERE WE ARE -->
  <section style="padding:70px 0;">
    <div class="wrap" style="max-width:640px;text-align:center;">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:16px;">Where we are</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.2;margin-bottom:16px;">We're present at over 150 locations in Sweden</h2>
      <p class="reveal" style="font-size:15px;line-height:1.65;margin-bottom:22px;">From Malmö in the south to Luleå in the north — testing is available in more than 100 towns and cities across the country.</p>
      <p class="reveal">
        <a href="<?php echo esc_url( home_url( '/har-finns-vi/' ) ); ?>" class="text-link">See all testing locations (page in Swedish) <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      </p>
    </div>
  </section>

  <!-- BOTTOM CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap bottom-grid reveal" style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:56px;align-items:center;">
      <div>
        <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;">You deserve peace of mind</div>
        <h2 class="heading-lg" style="font-size:34px;line-height:1.2;color:var(--white);">For a calmer mind throughout your pregnancy</h2>
        <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);max-width:440px;">Knowledge gives you the ability to make decisions that feel right for you and your family. We're here to support you.</p>
        <a href="#packages" class="pill-btn pill-white" style="margin-top:30px;">Order your test</a>
      </div>
      <div class="bottom-photo-col" style="position:relative;width:340px;height:340px;margin-left:auto;">
        <div style="width:100%;height:100%;border-radius:50%;overflow:hidden;">
          <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/break-gravid.jpg" alt="Pregnant woman" style="width:100%;height:100%;object-fit:cover;object-position:85% 30%;display:block;">
        </div>
        <div style="position:absolute;bottom:-6px;right:-10px;background:var(--rose-pale);border-radius:50%;width:120px;height:120px;display:flex;align-items:center;justify-content:center;text-align:center;padding:14px;">
          <span style="font-family:var(--font-sans);font-weight:700;font-size:11px;letter-spacing:0.06em;text-transform:uppercase;color:var(--rose-deep);line-height:1.4;">Supported through your whole pregnancy</span>
        </div>
      </div>
    </div>
  </section>

  <!-- FAQ -->
  <section id="faq" style="background:var(--blush);padding:90px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Frequently asked questions</div>
      <h2 class="heading-lg reveal" style="font-size:34px;margin-bottom:44px;">Answers to what you're wondering</h2>

      <div class="reveal">
        <div id="faq-list">
          <?php foreach ( $nipt_en_faq as $q => $a ) : ?>
            <div class="faq-item" style="border-top:1px solid var(--mist);">
              <div class="faq-q" style="display:flex;align-items:center;justify-content:space-between;padding:22px 2px;cursor:pointer;">
                <h3 style="font-size:16px;font-family:var(--font-sans);font-weight:600;color:var(--ink);margin:0;padding-right:20px;"><?php echo esc_html( $q ); ?></h3>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" style="flex-shrink:0;transition:transform 200ms ease;"><path d="M6 9L12 15L18 9" stroke="var(--body-text)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
              </div>
              <div class="faq-answer" style="overflow:hidden;max-height:0;transition:max-height 280ms ease;">
                <p style="padding:0 2px 24px;font-size:14px;line-height:1.6;max-width:640px;"><?php echo esc_html( $a ); ?></p>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </section>

<?php niptonline_faq_schema( $nipt_en_faq ); ?>
<script>
  (function () {
    var list = document.getElementById('faq-list');
    if (!list) return;
    var items = list.querySelectorAll('.faq-item');
    function closeAll() {
      items.forEach(function (it) {
        it.querySelector('.faq-answer').style.maxHeight = '0px';
        var c = it.querySelector('svg');
        c.style.transform = ''; c.style.stroke = 'var(--body-text)';
      });
    }
    items.forEach(function (it, i) {
      var q = it.querySelector('.faq-q');
      var answer = it.querySelector('.faq-answer');
      var chevron = it.querySelector('svg');
      q.style.userSelect = 'none';
      if (i === 0) { answer.style.maxHeight = answer.scrollHeight + 'px'; chevron.style.transform = 'rotate(180deg)'; chevron.style.stroke = 'var(--rose)'; }
      q.addEventListener('click', function () {
        var isOpen = answer.style.maxHeight && answer.style.maxHeight !== '0px';
        closeAll();
        if (!isOpen) { answer.style.maxHeight = answer.scrollHeight + 'px'; chevron.style.transform = 'rotate(180deg)'; chevron.style.stroke = 'var(--rose)'; }
      });
    });
  })();
</script>
<?php get_footer(); ?>
