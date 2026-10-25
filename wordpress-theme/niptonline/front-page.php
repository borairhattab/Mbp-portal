<?php
/**
 * Startsidans FAQ. Renderas server-side (i HTML) sedan 2026-09-29 – den låg
 * tidigare bara i JavaScript och fanns därför inte i sidkällan alls, vilket
 * gjorde den osynlig för sökmotorer och språkmodeller. Samma array matar
 * även FAQPage-schemat längst ned.
 */
$nipt_front_faq = [
  'Vad är NIPT?' => 'NIPT (Non-Invasive Prenatal Testing) är ett blodprov som analyserar fritt fetalt DNA i den gravidas blod för att bedöma sannolikheten för vissa kromosomavvikelser hos fostret.',
  'När kan jag ta testet?' => 'Testet kan genomföras från graviditetsvecka 10. Beställ gärna några dagar innan du vill ta provet, så hinner provkitet fram i tid.',
  'Vad kostar NIPT?' => 'Från 3 990 kr. I priset ingår provkitet hemskickat, frakten, provtagningen, analysen och provsvaret via läkare – inga avgifter tillkommer.',
  'Var analyseras mitt prov?' => 'I Göteborg, hos vår samarbetspartner Life Genomics – ett laboratorium ackrediterat av Swedac enligt ISO 15189.',
  'Är testet farligt för mig eller mitt barn?' => 'Nej. NIPT är ett vanligt blodprov från armen och innebär ingen risk för missfall, till skillnad från invasiva tester som fostervattenprov.',
  'Hur lång tid tar det innan jag får svar?' => 'Testresultatet levereras normalt inom 6–10 arbetsdagar via din krypterade patientportal.',
  'Vad är skillnaden mellan provpaketen?' => 'Basic täcker de tre vanligaste trisomierna. Standard lägger till könskromosomavvikelser. Pro är vår mest djupgående analys, med fler kromosomavvikelser och mikrodeletionssyndrom. Väntar du tvillingar väljer du Twins Basic eller Twins Pro istället.',
  'Vad händer om testet visar förhöjd sannolikhet?' => 'Vår personal kontaktar dig och hjälper dig med information om nästa steg, till exempel remiss för uppföljande undersökning.',
];
get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 60px;">
    <div class="wrap hero-grid" style="display:grid;grid-template-columns:1.05fr 0.95fr;grid-template-areas:'heading photo' 'rest photo';column-gap:64px;row-gap:0;align-items:center;">
      <div class="hero-heading">
        <div class="eyebrow hero-anim-1" style="margin-bottom:20px;">Från graviditetsvecka 10</div>
        <h1 class="display-h hero-h1-duo hero-anim-2">
          NIPT ger trygghet.<br class="hero-br">Trygghet ska vara lättillgänglig.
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
          <strong>Ett enkelt och säkert blodprov</strong> från graviditetsvecka 10. Provtagning på över 150 ställen i landet, analys på Swedac-ackrediterat laboratorium i Göteborg.
        </p>

        <div class="hero-anim-3 trust-bar" style="margin-top:36px;">
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="4" y="5.5" width="16" height="15" rx="2" stroke-width="1.7"/><path d="M4 9.5H20" stroke-width="1.7"/><path d="M8 3.5V7" stroke-width="1.7" stroke-linecap="round"/><path d="M16 3.5V7" stroke-width="1.7" stroke-linecap="round"/></svg></div>
            <span>Från vecka 10</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M7 3C7 3 7 8 12 12C17 16 17 21 17 21" stroke-width="1.7" stroke-linecap="round"/><path d="M17 3C17 3 17 8 12 12C7 16 7 21 7 21" stroke-width="1.7" stroke-linecap="round"/><path d="M8.3 7H15.7" stroke-width="1.4" stroke-linecap="round"/><path d="M8.3 17H15.7" stroke-width="1.4" stroke-linecap="round"/></svg></div>
            <span>Upp till 102 markörer</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 21C12 21 19 14.1 19 9.5C19 5.36 15.87 2 12 2C8.13 2 5 5.36 5 9.5C5 14.1 12 21 12 21Z" stroke-width="1.6" stroke-linejoin="round"/><circle cx="12" cy="9.3" r="2.6" stroke-width="1.5"/></svg></div>
            <span>Vi finns på 150 platser</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M20 4.5V9.7a1 1 0 0 1-.29.7l-8.5 8.5a1 1 0 0 1-1.42 0l-5.19-5.19a1 1 0 0 1 0-1.42l8.5-8.5a1 1 0 0 1 .7-.29H19a1 1 0 0 1 1 1Z" stroke-width="1.6" stroke-linejoin="round"/><circle cx="15.5" cy="8.5" r="1.2" stroke-width="1.4"/></svg></div>
            <span>Från 3 990 kr</span>
          </div>
        </div>

        <div class="hero-anim-3" style="display:flex;align-items:center;gap:26px;margin-top:38px;flex-wrap:wrap;">
          <a href="#priser" class="pill-btn pill-rose">Beställ ditt test</a>
          <a href="#hur-funkar" class="text-link">Så fungerar det <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        </div>
      </div>
    </div>
  </section>

  <!-- USP ROW -->
  <section style="padding:50px 0 90px;">
    <div class="wrap" style="text-align:center;">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:18px;">Därför väljer kvinnor NIPT</div>
      <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;">Mer än ett test — det är trygghet</h2>
      <p class="reveal" style="max-width:600px;margin:18px auto 0;font-size:16px;line-height:1.6;">Vår NIPT analyserar fritt fetalt DNA i ditt blod och ger dig tillförlitlig information om vanliga kromosomavvikelser.</p>

      <div class="usp-grid reveal" style="display:grid;grid-template-columns:repeat(4,1fr);gap:32px;margin-top:56px;">
        <div>
          <div class="icon-chip" style="margin:0 auto 20px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12.5" r="8.2" stroke="var(--rose)" stroke-width="1.7"/><path d="M12 8V12.5L15 14.5" stroke="var(--rose)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </div>
          <h3 class="h-benefit" style="font-size:17px;">Tidig och säker</h3>
          <p style="margin-top:10px;font-size:14px;line-height:1.55;">Utförs från graviditetsvecka 10 genom ett enkelt blodprov.</p>
        </div>
        <div>
          <div class="icon-chip" style="margin:0 auto 20px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12.5" r="8" stroke="var(--rose)" stroke-width="1.7"/><circle cx="12" cy="12.5" r="4" stroke="var(--rose)" stroke-width="1.7"/><circle cx="12" cy="12.5" r="0.9" fill="var(--rose)"/></svg>
          </div>
          <h3 class="h-benefit" style="font-size:17px;">Mycket hög säkerhet</h3>
          <p style="margin-top:10px;font-size:14px;line-height:1.55;">&gt;99 % träffsäkerhet och 70 gånger lägre risk för falskt positivt svar än traditionell screening.</p>
        </div>
        <div>
          <div class="icon-chip" style="margin:0 auto 20px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><rect x="5" y="10.5" width="14" height="10" rx="2" stroke="var(--rose)" stroke-width="1.7"/><path d="M8 10.5V7.5C8 5.6 9.6 4 12 4C14.4 4 16 5.6 16 7.5V10.5" stroke="var(--rose)" stroke-width="1.7"/></svg>
          </div>
          <h3 class="h-benefit" style="font-size:17px;">Diskret och bekvämt</h3>
          <p style="margin-top:10px;font-size:14px;line-height:1.55;">Beställ hem ett provkit och boka in dig hos en av våra samarbetande kliniker nära dig.</p>
        </div>
        <div>
          <div class="icon-chip" style="margin:0 auto 20px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M7 3.5H15L19 8V20.5H7Z" stroke="var(--rose)" stroke-width="1.7" stroke-linejoin="round"/><path d="M15 3.5V8H19" stroke="var(--rose)" stroke-width="1.7" stroke-linejoin="round"/><path d="M9.5 13H16.5M9.5 16.5H16.5" stroke="var(--rose)" stroke-width="1.5" stroke-linecap="round"/></svg>
          </div>
          <h3 class="h-benefit" style="font-size:17px;">Tydliga svar</h3>
          <p style="margin-top:10px;font-size:14px;line-height:1.55;">Du får ett lättförståeligt svar och personlig support hela vägen.</p>
        </div>
      </div>
    </div>
  </section>

  <!-- SÅ FUNGERAR DET -->
  <section id="hur-funkar" style="background:var(--blush);padding:90px 0;">
    <div class="wrap" style="text-align:center;">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:18px;">Så fungerar det</div>
      <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;margin-bottom:20px;">Enkelt från start till svar</h2>
      <p class="reveal" style="max-width:520px;margin:0 auto 56px;font-size:15px;line-height:1.6;">Tre viktiga ögonblick i din resa, från beställning till svar.</p>

      <div class="steps-photo-row reveal" style="display:flex;align-items:flex-start;justify-content:center;gap:20px;max-width:820px;margin:0 auto 64px;">
        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-provkit.jpg" alt="Provkit" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">1</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">Beställ ditt provkit</h3>
        </div>

        <div class="step-arrow" style="padding-top:60px;flex-shrink:0;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="var(--mist)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>

        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-provtagning.jpg" alt="Provtagning på klinik" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">2</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">Ta ditt blodprov</h3>
        </div>

        <div class="step-arrow" style="padding-top:60px;flex-shrink:0;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="var(--mist)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>

        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-svar.jpg" alt="Svar i patientportalen" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">3</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">Få ditt svar</h3>
        </div>
      </div>

      <div class="reveal" style="display:flex;align-items:center;justify-content:center;gap:26px;margin-top:12px;flex-wrap:wrap;">
        <a href="#priser" class="pill-btn pill-rose">Beställ ditt test</a>
        <a href="<?php echo esc_url( home_url( '/sa-gar-det-till/' ) ); ?>" class="text-link">Se hela tidslinjen <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      </div>
    </div>
  </section>

  <!-- PROVPAKET & PRIS -->
  <section id="priser" style="padding:90px 0;">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:48px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Provpaket &amp; pris</div>
        <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;">Fem provpaket, för dig och din graviditet</h2>
        <p class="reveal" style="margin-top:16px;font-size:15px;line-height:1.6;">Alla nivåer analyserar fritt fetalt DNA från samma blodprov. Ju högre nivå, desto fler kromosomavvikelser täcks och desto högre upplösning.</p>
      </div>

      <div class="reveal" style="margin-bottom:34px;"><?php niptonline_trust_row(); ?></div>

      <?php niptonline_tier_switch(); ?>
      <div class="tier-grid" data-active="single">

        <div class="tier-card" data-group="single">
          <div class="tier-surface"><div class="tier-sheen" aria-hidden="true"></div></div>
          <div class="tier-content">
            <div class="tier-head">
              <div class="tier-eyebrow">NIPT-paket</div>
              <div class="tier-name">Basic</div>
            </div>
            <div class="tier-price">3 990 <span class="unit">kr</span></div>
            <div class="tier-inclusive">Allt ingår i priset</div>
            <div class="tier-rule"></div>
            <ul class="tier-checklist">
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Trisomi 21, 18 och 13 (Downs, Edwards, Patau)</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Valfri könsbestämning</li>
            </ul>
            <a href="<?php echo esc_url( home_url( "/kassa/?paket=basic" ) ); ?>" class="tier-cta">Beställ Basic<span class="tier-cta-arrow" aria-hidden="true">&rarr;</span></a>
          </div>
        </div>

        <div class="tier-card" data-group="single">
          <div class="tier-surface"><div class="tier-sheen" aria-hidden="true"></div></div>
          <div class="tier-content">
            <div class="tier-head">
              <div class="tier-eyebrow">NIPT-paket</div>
              <div class="tier-name">Standard</div>
            </div>
            <div class="tier-price">4 490 <span class="unit">kr</span></div>
            <div class="tier-inclusive">Allt ingår i priset</div>
            <div class="tier-rule"></div>
            <ul class="tier-checklist">
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Trisomi 21, 18 och 13</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Könskromosom&shy;avvikelser (Turner, Klinefelter m.fl.)</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Valfri könsbestämning</li>
            </ul>
            <a href="<?php echo esc_url( home_url( "/kassa/?paket=standard" ) ); ?>" class="tier-cta">Beställ Standard<span class="tier-cta-arrow" aria-hidden="true">&rarr;</span></a>
          </div>
        </div>

        <div class="tier-card featured" data-group="single">
          <div class="tier-surface"><svg class="tier-watermark" viewBox="0 0 200 200" width="180" height="180" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><path d="M92 20c-24 9-40 33-40 60 0 18 7 33 19 43-12 3-21 14-21 26 0 16 13 27 28 27h15c18 0 34-15 34-33v-10c16-5 28-20 28-38 0-22-18-40-40-40-5 0-11 1-15 4" /><circle cx="97" cy="52" r="10" fill="#ffffff" stroke="none" /></svg>
            <div class="tier-sheen" aria-hidden="true"></div></div>
          <span class="tier-badge">Mest omfattande</span>
          <div class="tier-content">
            <div class="tier-head">
              <div class="tier-eyebrow">NIPT-paket</div>
              <div class="tier-name">Pro</div>
            </div>
            <div class="tier-price">5 990 <span class="unit">kr</span></div>
            <div class="tier-inclusive">Allt ingår i priset</div>
            <div class="tier-rule"></div>
            <ul class="tier-checklist">
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Trisomi 21, 18, 13 &amp; könskromosom&shy;avvikelser</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>92 syndrom, inkl. DiGeorge</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Valfri könsbestämning</li>
            </ul>
            <a href="<?php echo esc_url( home_url( "/kassa/?paket=pro" ) ); ?>" class="tier-cta">Beställ Pro<span class="tier-cta-arrow" aria-hidden="true">&rarr;</span></a>
          </div>
        </div>

        <div class="tier-card" data-group="twins">
          <div class="tier-surface"><div class="tier-sheen" aria-hidden="true"></div></div>
          <span class="tier-badge">Tvillingar</span>
          <div class="tier-content">
            <div class="tier-head">
              <div class="tier-eyebrow">NIPT-paket</div>
              <div class="tier-name">Twins Basic</div>
            </div>
            <div class="tier-price">3 990 <span class="unit">kr</span></div>
            <div class="tier-inclusive">Allt ingår i priset</div>
            <div class="tier-rule"></div>
            <ul class="tier-checklist">
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Trisomi 21, 18 och 13</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Anpassad för tvillinggraviditet</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Valfri könsbestämning</li>
            </ul>
            <a href="<?php echo esc_url( home_url( "/kassa/?paket=twins-basic" ) ); ?>" class="tier-cta">Beställ Basic<span class="tier-cta-arrow" aria-hidden="true">&rarr;</span></a>
          </div>
        </div>

        <div class="tier-card featured" data-group="twins">
          <div class="tier-surface"><svg class="tier-watermark" viewBox="0 0 200 200" width="180" height="180" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"><path d="M92 20c-24 9-40 33-40 60 0 18 7 33 19 43-12 3-21 14-21 26 0 16 13 27 28 27h15c18 0 34-15 34-33v-10c16-5 28-20 28-38 0-22-18-40-40-40-5 0-11 1-15 4" /><circle cx="97" cy="52" r="10" fill="#ffffff" stroke="none" /></svg>
            <div class="tier-sheen" aria-hidden="true"></div></div>
          <span class="tier-badge badge-left">Tvillingar</span>
          <span class="tier-badge">Mest omfattande</span>
          <div class="tier-content">
            <div class="tier-head">
              <div class="tier-eyebrow">NIPT-paket</div>
              <div class="tier-name">Twins Pro</div>
            </div>
            <div class="tier-price">5 990 <span class="unit">kr</span></div>
            <div class="tier-inclusive">Allt ingår i priset</div>
            <div class="tier-rule"></div>
            <ul class="tier-checklist">
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Trisomi 21, 18 och 13</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>92 syndrom, inkl. DiGeorge</li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span><span>Y-kromosomdetektion (på begäran)<sup style="font-size:.75em;line-height:0;">*</sup></span></li>
              <li><span class="tier-icon"><svg viewBox="0 0 24 24" fill="none" stroke-width="3.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="4 12 9 17 20 6" /></svg></span>Anpassad för tvillinggraviditet</li>
            </ul>
            <a href="<?php echo esc_url( home_url( "/kassa/?paket=twins-pro" ) ); ?>" class="tier-cta">Beställ Pro<span class="tier-cta-arrow" aria-hidden="true">&rarr;</span></a>
          </div>
        </div>

      </div>

      <p class="reveal" style="max-width:720px;margin-top:24px;font-size:12px;line-height:1.5;color:var(--body-text);">
        * Y-kromosomdetektion anger ”minst en pojke” eller ”endast flickor”. Vid tvillinggraviditet kan könet inte bestämmas för varje foster, och könskromosomavvikelser ingår inte.
      </p>

      <p class="reveal" style="max-width:720px;margin-top:12px;font-size:13px;line-height:1.6;color:var(--body-text);">
        NIPT är ett screeningtest, inte ett diagnostiskt test, och ersätter inte medicinsk rådgivning, diagnos, ultraljud eller behandling. Provtagningen utförs på en av våra samarbetande provtagningskliniker och analysen genomförs hos vår samarbetspartner Life Genomics i Göteborg. Vid förhöjd sannolikhet erbjuds du alltid uppföljande rådgivning och remiss till diagnostisk testning.
      </p>

      <div class="reveal nipt-incl-grid" style="display:grid;grid-template-columns:1.25fr 0.75fr;gap:24px;align-items:start;margin-top:40px;">
        <?php niptonline_included_block(); ?>
        <?php niptonline_pricematch_box(); ?>
      </div>

      <p class="reveal" style="margin-top:26px;">
        <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="text-link">Allt om priser och vad som ingår <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      </p>
    </div>
  </section>

  <!-- JÄMFÖR PROVPAKET — full comparison table -->
  <section style="padding:10px 0 60px;">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:32px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Jämför provpaket</div>
        <h2 class="heading-lg reveal" style="font-size:32px;line-height:1.2;">Vad ingår i varje provpaket?</h2>
      </div>

      <div class="reveal cmp-wrap">
        <div class="cmp-cols">
          <div class="cmp-col cmp-col-fixed"><div class="cmp-col-head"></div><div class="cmp-row cmp-row-section" style="height:54px;">Vanligaste trisomierna</div><div class="cmp-row cmp-row-label" style="height:54px;">Downs syndrom (trisomi 21)</div><div class="cmp-row cmp-row-label" style="height:54px;">Edwards syndrom (trisomi 18)</div><div class="cmp-row cmp-row-label" style="height:54px;">Pataus syndrom (trisomi 13)</div><div class="cmp-row cmp-row-section" style="height:54px;">Könskromosomavvikelser</div><div class="cmp-row cmp-row-label" style="height:54px;">Turners syndrom (monosomi X)</div><div class="cmp-row cmp-row-label" style="height:54px;">Klinefelters syndrom (XXY)</div><div class="cmp-row cmp-row-label" style="height:54px;">Triple X-syndrom (XXX)</div><div class="cmp-row cmp-row-label" style="height:54px;">Jacobs syndrom (XYY)</div><div class="cmp-row cmp-row-section" style="height:71px;">Andra trisomier</div><div class="cmp-row cmp-row-label" style="height:52px;">Trisomi 9, 16, 22</div><div class="cmp-row cmp-row-section" style="height:54px;">Deletioner / duplikationer</div><div class="cmp-row cmp-row-label" style="height:54px;">92 syndrom (inkl. DiGeorge)</div><div class="cmp-row cmp-row-section" style="height:40px;">Tillägg</div><div class="cmp-row cmp-row-label" style="height:54px;">Könsidentifiering**</div></div>
          <div class="cmp-col"><div class="cmp-col-head"><div class="cmp-tier-name">Basic</div><div class="cmp-price">3 990 kr</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row " style="height:52px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div></div><div class="cmp-col"><div class="cmp-col-head"><div class="cmp-tier-name">Standard</div><div class="cmp-price">4 490 kr</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row " style="height:52px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div></div><div class="cmp-col featured cmp-col-callout"><div class="cmp-col-head"><div class="cmp-tier-name">Pro</div><div class="cmp-price">5 990 kr</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row featured" style="height:52px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div></div><div class="cmp-col"><div class="cmp-col-head"><div class="cmp-tier-name">Twins Basic</div><div class="cmp-sub">Tvilling</div><div class="cmp-price">3 990 kr</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row " style="height:52px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div></div><div class="cmp-col featured"><div class="cmp-col-head"><div class="cmp-tier-name">Twins Pro</div><div class="cmp-sub">Tvilling</div><div class="cmp-price">5 990 kr</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row featured" style="height:52px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div></div>
        </div>
      </div>
      <div class="reveal nipt-guide">
        <h3>Osäker på vilket paket du ska välja?</h3>
        <p>Alla paket analyserar samma blodprov på samma laboratorium. Skillnaden är hur många kromosomavvikelser analysen omfattar.</p>
        <ul>
          <li><strong>Basic</strong> — du vill veta om de tre vanligaste trisomierna: Downs, Edwards och Pataus syndrom.</li>
          <li><strong>Standard</strong> — du vill dessutom veta om könskromosomavvikelser, som Turners och Klinefelters syndrom.</li>
          <li><strong>Pro</strong> — du vill ha den mest omfattande analysen, med trisomi 9, 16 och 22 samt 92 mikrodeletionssyndrom.</li>
          <li><strong>Twins Basic eller Twins Pro</strong> — du väntar tvillingar. Analysen fungerar annorlunda då, och könskromosomavvikelser kan inte bedömas.</li>
        </ul>
        <p class="nipt-guide-f">Du kan byta paket ända fram till betalningen i kassan.</p>
      </div>

      <div class="reveal cmp-foot" style="max-width:720px;margin-top:18px;">
        <p style="font-size:12px;line-height:1.6;color:var(--body-text);">** Y-kromosomdetektion anger ”minst en pojke” eller ”endast flickor”. Vid tvillinggraviditet kan könet inte bestämmas för varje foster, och könskromosomavvikelser ingår inte. Erbjuds på begäran.</p>
      </div>
    </div>
  </section>

  <!-- VAR ANALYSERAS DITT PROV -->
  <section style="padding:70px 0;background:var(--blush);">
    <div class="wrap" style="max-width:980px;"><div class="reveal"><?php niptonline_lab_block(); ?></div></div>
  </section>

  <!-- TRUST ROW -->
  <section style="padding:70px 0;">
    <div class="wrap usp-grid usp-premium reveal">
      <div class="usp-p-item">
        <span class="usp-p-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l7.5 3.2v5.1c0 4.7-3.2 8.4-7.5 10.4-4.3-2-7.5-5.7-7.5-10.4V6.2L12 3Z"/><path d="M8.6 12.2l2.4 2.4 4.6-4.8"/></svg></span>
        <h3 class="usp-p-t">Ackrediterat laboratorium</h3>
        <p class="usp-p-b">Analyseras hos vår samarbetspartner Life Genomics — Sveriges enda privatägda ackrediterade NIPT-laboratorium, i Göteborg.</p>
      </div>
      <div class="usp-p-item">
        <span class="usp-p-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21.5s7-6 7-11.5a7 7 0 1 0-14 0c0 5.5 7 11.5 7 11.5Z"/><circle cx="12" cy="10" r="2.6"/></svg></span>
        <h3 class="usp-p-t">Över 150 provtagningsställen</h3>
        <p class="usp-p-b">I över 100 orter i hela Sverige. Finns inget nära dig kan din vårdcentral hjälpa till.</p>
      </div>
      <div class="usp-p-item">
        <span class="usp-p-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11.5H9.5L5 20.5V5Z"/><path d="M12 8v5M9.5 10.5h5"/></svg></span>
        <h3 class="usp-p-t">Personlig support</h3>
        <p class="usp-p-b">Du blir tilldelad en egen fast läkare som finns tillgänglig genom hela processen. Du når din läkare enkelt via patientportalen.</p>
      </div>
      <div class="usp-p-item">
        <span class="usp-p-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15.5" r="1.2"/></svg></span>
        <h3 class="usp-p-t">Dina uppgifter är trygga</h3>
        <p class="usp-p-b">Vi följer GDPR och hanterar din data med högsta sekretess.</p>
      </div>
    </div>
  </section>

  <!-- BOTTOM CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap bottom-grid reveal" style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:56px;align-items:center;">
      <div>
        <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;">Du förtjänar trygghet</div>
        <h2 class="heading-lg" style="font-size:34px;line-height:1.2;color:var(--white);">För ett lugnare sinne genom hela graviditeten</h2>
        <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);max-width:440px;">Kunskap ger dig möjlighet att fatta beslut som känns rätt för dig och din familj. Vi finns här för att stötta dig.</p>
        <a href="#priser" class="pill-btn pill-white" style="margin-top:30px;">Beställ ditt test</a>
      </div>
      <div class="bottom-photo-col" style="position:relative;width:340px;height:340px;margin-left:auto;">
        <div style="width:100%;height:100%;border-radius:50%;overflow:hidden;">
          <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/break-gravid.jpg" alt="Gravid kvinna" style="width:100%;height:100%;object-fit:cover;object-position:85% 30%;display:block;">
        </div>
        <div style="position:absolute;bottom:-6px;right:-10px;background:var(--rose-pale);border-radius:50%;width:120px;height:120px;display:flex;align-items:center;justify-content:center;text-align:center;padding:14px;">
          <span style="font-family:var(--font-sans);font-weight:700;font-size:11px;letter-spacing:0.06em;text-transform:uppercase;color:var(--rose-deep);line-height:1.4;">Tryggt genom hela graviditeten</span>
        </div>
      </div>
    </div>
  </section>

  <!-- DITT PROVKIT — scroll-driven unboxing (real product photography) -->
  <section id="kit-scroll-wrapper" style="position:relative;height:1800px;">
    <div class="kit-sticky" style="position:sticky;top:92px;height:calc(100vh - 92px);min-height:600px;max-height:660px;display:flex;flex-direction:column;align-items:center;justify-content:center;overflow:hidden;background:var(--cream);padding:0 20px;box-sizing:border-box;">
      <div class="eyebrow" style="justify-content:center;display:flex;margin-bottom:16px;">Ditt provkit</div>
      <h2 class="heading-lg" style="font-size:34px;line-height:1.2;text-align:center;margin-bottom:10px;">Allt du behöver, i en och samma låda</h2>
      <p style="max-width:480px;text-align:center;font-size:15px;line-height:1.6;margin-bottom:8px;color:var(--body-text);">Provkitet skickas hem diskret och innehåller allt som krävs för provtagningen.</p>

      <div class="kit-stage" style="position:relative;width:100%;max-width:820px;aspect-ratio:16/9;margin-top:20px;">
        <canvas id="kit-canvas" style="position:absolute;inset:0;width:100%;height:100%;display:block;background-image:url(<?php echo NIPT_THEME_URL; ?>/assets/images/box-closed.jpg);background-size:cover;background-position:center;-webkit-mask-image:radial-gradient(ellipse 62% 62% at center, black 45%, transparent 92%);mask-image:radial-gradient(ellipse 62% 62% at center, black 45%, transparent 92%);"></canvas>
      </div>
    </div>
  </section>

  <!-- FAKTAKOLLEN TEASER -->
  <section style="padding:90px 0 70px;">
    <div class="wrap">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Faktakollen</div>
      <h2 class="heading-lg reveal" style="font-size:34px;margin-bottom:12px;max-width:640px;">Läs på om NIPT och de tillstånd det screenar för</h2>
      <p class="reveal" style="font-size:15px;line-height:1.6;color:var(--body-text);max-width:560px;margin-bottom:40px;">Saklig, lugn fakta i vanligt språk om syndromen och kromosomavvikelserna NIPT Pro kan upptäcka.</p>
      <div class="fkl-carousel reveal">
        <button type="button" class="fkl-car-btn fkl-car-prev" id="fkl-car-prev" aria-label="Föregående"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M15 18L9 12L15 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
        <div class="fkl-carousel-track" id="fkl-carousel-track">
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/downs-syndrom-trisomi-21/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/downs-syndrom-trisomi-21.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Downs syndrom</span>
            <span class="fkl-card-b">Trisomi 21 — den vanligaste kromosomavvikelsen.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/edwards-syndrom-trisomi-18/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/edwards-syndrom-trisomi-18.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Edwards syndrom</span>
            <span class="fkl-card-b">Trisomi 18 — fakta och stöd.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/pataus-syndrom-trisomi-13/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/pataus-syndrom-trisomi-13.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Pataus syndrom</span>
            <span class="fkl-card-b">Trisomi 13 — vad det är och vad ett resultat betyder.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/turners-syndrom/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/turners-syndrom.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Turners syndrom</span>
            <span class="fkl-card-b">45,X — ofta med god prognos.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/klinefelters-syndrom/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/klinefelters-syndrom.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Klinefelters syndrom</span>
            <span class="fkl-card-b">47,XXY — ofta milda symtom.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/xyy-47-xyy/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/xyy-47-xyy.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">XYY</span>
            <span class="fkl-card-b">47,XYY — ofta odiagnostiserat.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/22q11-deletionssyndrom-digeorge/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/22q11-deletionssyndrom-digeorge.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">22q11.2 (DiGeorge)</span>
            <span class="fkl-card-b">Den vanligaste mikrodeletionen.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/prader-willis-syndrom/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/prader-willis-syndrom.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Prader-Willis syndrom</span>
            <span class="fkl-card-b">Kan orsakas på flera olika sätt.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/trisomi-16/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/trisomi-16.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Trisomi 16</span>
            <span class="fkl-card-b">Vanlig vid tidiga missfall.</span>
          </a>
        </div>
        <button type="button" class="fkl-car-btn fkl-car-next" id="fkl-car-next" aria-label="Nästa"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 18L15 12L9 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
      </div>
      <div class="fkl-carousel-dots" id="fkl-carousel-dots"></div>
      <script>
        (function(){
          var track = document.getElementById("fkl-carousel-track");
          if(!track) return;
          var prev = document.getElementById("fkl-car-prev");
          var next = document.getElementById("fkl-car-next");
          var dotsWrap = document.getElementById("fkl-carousel-dots");
          function step(dir){
            var card = track.querySelector(".fkl-card");
            var w = card ? card.getBoundingClientRect().width + 18 : 240;
            track.scrollBy({ left: dir * w * 2, behavior: "smooth" });
          }
          if(prev) prev.addEventListener("click", function(){ step(-1); });
          if(next) next.addEventListener("click", function(){ step(1); });

          function buildDots(){
            if(!dotsWrap) return;
            var card = track.querySelector(".fkl-card");
            if(!card) return;
            var cw = card.getBoundingClientRect().width + 18;
            var perPage = Math.max(1, Math.round(track.clientWidth / cw));
            var total = track.querySelectorAll(".fkl-card").length;
            var pages = Math.max(1, Math.ceil(total / perPage));
            dotsWrap.innerHTML = "";
            for (var i = 0; i < pages; i++){
              var b = document.createElement("button");
              b.type = "button";
              b.setAttribute("aria-label", "Sida " + (i + 1));
              (function(idx){
                b.addEventListener("click", function(){
                  track.scrollTo({ left: idx * track.clientWidth, behavior: "smooth" });
                });
              })(i);
              dotsWrap.appendChild(b);
            }
            updateActiveDot();
          }
          function updateActiveDot(){
            if(!dotsWrap || !track.clientWidth) return;
            var idx = Math.round(track.scrollLeft / track.clientWidth);
            var btns = dotsWrap.querySelectorAll("button");
            btns.forEach(function(b, i){ b.classList.toggle("active", i === idx); });
          }
          var scrollTimer;
          track.addEventListener("scroll", function(){
            clearTimeout(scrollTimer);
            scrollTimer = setTimeout(updateActiveDot, 80);
          });
          var resizeTimer;
          window.addEventListener("resize", function(){
            clearTimeout(resizeTimer);
            resizeTimer = setTimeout(buildDots, 150);
          });
          buildDots();
        })();
      </script>
      <p class="reveal" style="margin-top:36px;">
        <a href="<?php echo esc_url( home_url( '/faktakollen/' ) ); ?>" class="pill-btn pill-rose">Se hela Faktakollen</a>
      </p>
    </div>
  </section>

  <!-- FAQ -->
  <section id="faq" style="background:var(--blush);padding:90px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Vanliga frågor</div>
      <h2 class="heading-lg reveal" style="font-size:34px;margin-bottom:44px;">Det du undrar över, samlat</h2>

      <div class="reveal">
        <div id="faq-list">
          <?php foreach ( $nipt_front_faq as $q => $a ) : ?>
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
      <p class="reveal" style="margin-top:32px;">
        <a href="<?php echo esc_url( home_url( '/vanliga-fragor/' ) ); ?>" class="pill-btn pill-rose">Fler vanliga frågor</a>
      </p>
    </div>
  </section>

  <!-- FOOTER -->
<?php niptonline_faq_schema( $nipt_front_faq ); ?>
<script>
  // FAQ-accordion. Posterna renderas server-side (se $nipt_front_faq ovan);
  // det här binder bara klick till dem.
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

  // Kit box-opening: pre-decoded real frame files drawn to a <canvas> on scroll.
  (function() {
    var wrapper = document.getElementById('kit-scroll-wrapper');
    var canvas = document.getElementById('kit-canvas');
    if (!wrapper || !canvas) return;
    var ctx = canvas.getContext('2d');
    ctx.imageSmoothingEnabled = true; ctx.imageSmoothingQuality = 'high';
    var frameUrls = [<?php
      $frame_urls = [];
      for ( $i = 1; $i <= 108; $i++ ) {
        $frame_urls[] = "'" . NIPT_THEME_URL . '/assets/kit-frames/frame-' . str_pad( $i, 3, '0', STR_PAD_LEFT ) . ".jpg'";
      }
      echo implode( ',', $frame_urls );
    ?>];
    var images = new Array(frameUrls.length);
    var loadedCount = 0;
    var lastIndex = -1;
    var dpr = window.devicePixelRatio || 1;

    function sizeCanvas() {
      var rect = canvas.getBoundingClientRect();
      canvas.width = Math.max(1, Math.round(rect.width * dpr));
      canvas.height = Math.max(1, Math.round(rect.height * dpr));
    }

    function drawIndex(i) {
      var img = images[i];
      if (!img || !img.complete || img.naturalWidth === 0) return;
      var cw = canvas.width, ch = canvas.height;
      var iw = img.naturalWidth, ih = img.naturalHeight;
      var scale = Math.max(cw / iw, ch / ih);
      var dw = iw * scale, dh = ih * scale;
      var dx = (cw - dw) / 2, dy = (ch - dh) / 2;
      ctx.clearRect(0, 0, cw, ch);
      ctx.drawImage(img, dx, dy, dw, dh);
      lastIndex = i;
    }

    function update() {
      var rect = wrapper.getBoundingClientRect();
      var vh = window.innerHeight || document.documentElement.clientHeight;
      var total = rect.height - vh;
      // Sticky headern (92 px) ligger över sidan, så lådan fastnar vid top:92px.
      // Förskjut förloppet lika mycket så animationen startar när den fastnar.
      var hdr = (document.querySelector('header') || {}).offsetHeight || 92;
      var p = total > 0 ? (hdr - rect.top) / (total + hdr) : 0;
      p = Math.max(0, Math.min(1, p));
      var openness = p; // spela bara framat (1 -> sista), stanna pa oppen lada
      openness = Math.max(0, Math.min(1, openness));
      var eased = openness * openness * (3 - 2 * openness);
      var idx = Math.round(eased * (frameUrls.length - 1));
      if (idx !== lastIndex) drawIndex(idx);
    }

    var ticking = false;
    function onScroll() {
      if (ticking) return;
      ticking = true;
      requestAnimationFrame(function() { update(); ticking = false; });
    }

    sizeCanvas();
    frameUrls.forEach(function(url, i) {
      var img = new Image();
      img.onload = function() {
        loadedCount++;
        if (i === 0) drawIndex(0);
        if (loadedCount === frameUrls.length) update();
      };
      img.src = url;
      images[i] = img;
    });

    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', function() { sizeCanvas(); lastIndex = -1; onScroll(); });
  })();
</script>
<?php get_footer(); ?>
