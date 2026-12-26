<?php
/**
 * Startsidans FAQ. Renderas server-side (i HTML) sedan 2026-09-29 – den låg
 * tidigare bara i JavaScript och fanns därför inte i sidkällan alls, vilket
 * gjorde den osynlig för sökmotorer och språkmodeller. Samma array matar
 * även FAQPage-schemat längst ned.
 */
$nipt_front_faq = [
  'Hva er NIPT?' => 'NIPT (Non-Invasive Prenatal Testing) er en blodprøve som analyserer fritt føtalt DNA i den gravides blod for å vurdere sannsynligheten for visse kromosomavvik hos fosteret.',
  'Når kan jeg ta testen?' => 'Testen kan tas fra svangerskapsuke 10+0. Bestill gjerne noen dager før du vil ta prøven, så rekker prøvesettet fram i tide.',
  'Hva koster NIPT?' => 'Fra 5 290 NOK. Prisen inkluderer prøvetaking, analyse og prøvesvar via lege. Prøvesettet ligger klart på klinikken i Strömstad, eller sendes gratis hjem til deg i Norge. Får du det hjem, må du ta det med til prøvetakingen i Sverige.',
  'Hvor analyseres prøven min?' => 'I Gøteborg i Sverige, hos vår samarbeidspartner Life Genomics – et laboratorium akkreditert av Swedac etter ISO 15189.',
  'Er testen farlig for meg eller barnet mitt?' => 'Nei. NIPT er en vanlig blodprøve fra armen og innebærer ingen risiko for spontanabort, i motsetning til invasive tester som fostervannsprøve.',
  'Hvor lang tid tar det før jeg får svar?' => 'Testresultatet leveres normalt innen 6–10 virkedager via din krypterte pasientportal.',
  'Hva er forskjellen mellom prøvepakkene?' => 'Basic dekker de tre vanligste trisomiene. Standard legger til kjønnskromosomavvik. Pro er vår mest dyptgående analyse, med flere kromosomavvik og mikrodelesjonssyndromer. Venter du tvillinger, velger du Twins Basic eller Twins Pro i stedet.',
  'Hva skjer hvis testen viser økt sannsynlighet?' => niptonline_text_avvikande_svar(),
];
// Leveranslöfte (kit inom 24 h) och jämförande siffror: se docs/niptonline-no-oversettelse.md.
get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 60px;">
    <div class="wrap hero-grid" style="display:grid;grid-template-columns:1.05fr 0.95fr;grid-template-areas:'heading photo' 'rest photo';column-gap:64px;row-gap:0;align-items:center;">
      <div class="hero-heading">
        <div class="eyebrow hero-anim-1" style="margin-bottom:20px;">Fra svangerskapsuke 10+0</div>
        <h1 class="display-h hero-h1-duo hero-anim-2">
          Nå kan vi endelig tilby utvidet NIPT også til gravide kvinner i Norge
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
          <strong>En enkel og trygg blodprøve</strong> fra svangerskapsuke 10+0. Prøvetaking på over <?php echo (int) niptonline_n_total(); ?> steder i Sverige, analyse på Swedac-akkreditert laboratorium i Gøteborg.
        </p>

        <!-- Velkomstkort for norske pasienter (ägaren 2026-12-26: kort text, detaljer senare på sidan) -->
        <div class="hero-anim-3 nor-welcome">
          <div class="nor-welcome-ico" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 21C12 21 19 14.1 19 9.5C19 5.36 15.87 2 12 2C8.13 2 5 5.36 5 9.5C5 14.1 12 21 12 21Z" stroke-linejoin="round"/><circle cx="12" cy="9.3" r="2.6"/></svg></div>
          <div>
            <span class="nor-welcome-tag">Ny i Norge</span>
            <p class="nor-welcome-h">Nå tilbyr vi utvidet NIPT i Strömstad, en kort kjøretur fra Oslo</p>
          </div>
        </div>

        <div class="hero-anim-3 trust-bar" style="margin-top:36px;">
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="4" y="5.5" width="16" height="15" rx="2" stroke-width="1.7"/><path d="M4 9.5H20" stroke-width="1.7"/><path d="M8 3.5V7" stroke-width="1.7" stroke-linecap="round"/><path d="M16 3.5V7" stroke-width="1.7" stroke-linecap="round"/></svg></div>
            <span>Fra uke 10+0</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M7 3C7 3 7 8 12 12C17 16 17 21 17 21" stroke-width="1.7" stroke-linecap="round"/><path d="M17 3C17 3 17 8 12 12C7 16 7 21 7 21" stroke-width="1.7" stroke-linecap="round"/><path d="M8.3 7H15.7" stroke-width="1.4" stroke-linecap="round"/><path d="M8.3 17H15.7" stroke-width="1.4" stroke-linecap="round"/></svg></div>
            <span>Opptil 102 markører</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 21C12 21 19 14.1 19 9.5C19 5.36 15.87 2 12 2C8.13 2 5 5.36 5 9.5C5 14.1 12 21 12 21Z" stroke-width="1.6" stroke-linejoin="round"/><circle cx="12" cy="9.3" r="2.6" stroke-width="1.5"/></svg></div>
            <span>Over <?php echo (int) niptonline_n_total(); ?> steder i Sverige</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M20 4.5V9.7a1 1 0 0 1-.29.7l-8.5 8.5a1 1 0 0 1-1.42 0l-5.19-5.19a1 1 0 0 1 0-1.42l8.5-8.5a1 1 0 0 1 .7-.29H19a1 1 0 0 1 1 1Z" stroke-width="1.6" stroke-linejoin="round"/><circle cx="15.5" cy="8.5" r="1.2" stroke-width="1.4"/></svg></div>
            <span>Fra 5 290 NOK</span>
          </div>
        </div>

        <div class="hero-anim-3" style="display:flex;align-items:center;gap:26px;margin-top:38px;flex-wrap:wrap;">
          <a href="#priser" class="pill-btn pill-rose">Bestill din test</a>
          <a href="#hur-funkar" class="text-link">Slik fungerer det <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        </div>
      </div>
    </div>
  </section>

  <?php niptonline_steps_section(); ?>

  <!-- HVORFOR NIPT I SVERIGE -->
  <section id="hvorfor-sverige" style="padding:70px 0 20px;">
    <div class="wrap" style="max-width:980px;">
      <div class="reveal" style="max-width:680px;">
        <div class="eyebrow" style="margin-bottom:14px;">For gravide i Norge</div>
        <h2 class="heading-lg" style="font-size:36px;line-height:1.2;">Hvorfor NIPT i Sverige?</h2>
        <p style="margin-top:18px;font-size:16px;line-height:1.65;color:var(--body-text);">I Norge er NIPT til gravide flest godkjent for trisomi 13, 18 og 21. Utvidet NIPT med analyse av kjønnskromosomer, kjønnsbestemmelse og mikrodelesjonene som inngår i prøvepakkene våre, er ikke tillatt som tilbud til gravide flest i Norge.</p>
        <p style="margin-top:14px;font-size:16px;line-height:1.65;color:var(--body-text);">Du kan likevel ta testen hos en svensk helsetjenesteyter, etter svensk lovgivning. <a href="https://eur-lex.europa.eu/legal-content/SV/TXT/?uri=CELEX:32011L0024" target="_blank" rel="noopener">EUs pasientrettighetsdirektiv</a>, som også gjelder i Norge, gir deg rett til å søke helsehjelp i et annet EØS-land. Da er det reglene i behandlingslandet, altså Sverige, som gjelder. Når helsetjenesteyteren er registrert i Sverige og blodprøven tas i Sverige, er det helt lovlig.</p>
      </div>
      <div class="reveal" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:30px;">
          <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
            <h3 style="font-size:16px;line-height:1.35;">Registrert i Sverige</h3>
            <p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">NiptOnline er en del av Galenius Health AB, registrert som helsetjenesteyter hos Inspektionen för vård och omsorg (IVO), den svenske tilsynsmyndigheten for helsetjenester.</p>
          </div>
          <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
            <h3 style="font-size:16px;line-height:1.35;">Prøven tas i Sverige</h3>
            <p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">Du velger klinikk, i Strömstad (mandager) eller et annet sted i Sverige.</p>
          </div>
          <div style="background:var(--white);border:1px solid var(--mist);border-radius:var(--r-card-sm);padding:22px;">
            <h3 style="font-size:16px;line-height:1.35;">Analysen gjøres i Sverige</h3>
            <p style="margin-top:8px;font-size:14px;line-height:1.6;color:var(--body-text);">Blodprøven analyseres hos Life Genomics i Göteborg.</p>
          </div>
      </div>
    </div>
  </section>

  <!-- SAMMENLIGNING NORGE / SVERIGE -->
  <section id="sammenligning" style="padding:30px 0 10px;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Sammenligning</div>
      <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;margin-bottom:24px;">Dette er forskjellen</h2>
      <?php niptonline_jamforelse_tabell(); ?>
    </div>
  </section>

  <!-- PROVPAKET & PRIS -->
  <section id="priser" style="padding:90px 0;">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:48px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Prøvepakker &amp; priser</div>
        <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;">Fem prøvepakker, for deg og ditt svangerskap</h2>
        <p class="reveal" style="margin-top:16px;font-size:15px;line-height:1.6;">Alle nivåer analyserer fritt føtalt DNA fra samme blodprøve. Jo høyere nivå, desto flere kromosomavvik dekkes og desto høyere oppløsning.</p>
      </div>

      <div class="reveal" style="margin-bottom:34px;"><?php niptonline_trust_row(); ?></div>

      <?php niptonline_price_block(); ?>

      <p class="reveal" style="max-width:720px;margin-top:12px;font-size:13px;line-height:1.6;color:var(--body-text);">
        NIPT er en screeningtest, ikke en diagnostisk test, og erstatter ikke medisinsk rådgivning, diagnose, ultralyd eller behandling. Prøvetakingen utføres på en av våre samarbeidende prøvetakingsklinikker, og analysen gjøres hos vår samarbeidspartner Life Genomics i Gøteborg. Ved økt sannsynlighet går vi gjennom svaret i et legemøte og gir deg støtte til neste steg i kontakten med helsetjenesten der du bor.
      </p>

      <div class="reveal nipt-incl-grid" style="display:grid;grid-template-columns:1.25fr 0.75fr;gap:24px;align-items:start;margin-top:40px;">
        <?php niptonline_included_block(); ?>
        <?php niptonline_pricematch_box(); ?>
      </div>

      <p class="reveal" style="margin-top:26px;">
        <a href="<?php echo esc_url( home_url( '/nipt-pris/' ) ); ?>" class="text-link">Alt om priser og hva som er inkludert <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      </p>
    </div>
  </section>

  <!-- JÄMFÖR PROVPAKET — full comparison table -->
  <section style="padding:10px 0 60px;">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:32px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">Sammenlign pakker</div>
        <h2 class="heading-lg reveal" style="font-size:32px;line-height:1.2;">Hva er med i hver prøvepakke?</h2>
      </div>

      <div class="reveal cmp-wrap">
        <div class="cmp-cols">
          <div class="cmp-col cmp-col-fixed"><div class="cmp-col-head"></div><div class="cmp-row cmp-row-section" style="height:54px;">Vanligste trisomier</div><div class="cmp-row cmp-row-label" style="height:54px;">Downs syndrom (trisomi 21)</div><div class="cmp-row cmp-row-label" style="height:54px;">Edwards syndrom (trisomi 18)</div><div class="cmp-row cmp-row-label" style="height:54px;">Pataus syndrom (trisomi 13)</div><div class="cmp-row cmp-row-section" style="height:54px;">Kjønnskromosomavvik</div><div class="cmp-row cmp-row-label" style="height:54px;">Turners syndrom (monosomi X)</div><div class="cmp-row cmp-row-label" style="height:54px;">Klinefelters syndrom (XXY)</div><div class="cmp-row cmp-row-label" style="height:54px;">Trippel X-syndrom (XXX)</div><div class="cmp-row cmp-row-label" style="height:54px;">Jacobs syndrom (XYY)</div><div class="cmp-row cmp-row-section" style="height:71px;">Andre trisomier</div><div class="cmp-row cmp-row-label" style="height:52px;">Trisomi 9, 16, 22</div><div class="cmp-row cmp-row-section" style="height:54px;">Delesjoner / duplikasjoner</div><div class="cmp-row cmp-row-label" style="height:54px;">92 syndromer (inkl. DiGeorge)</div><div class="cmp-row cmp-row-section" style="height:40px;">Tillegg</div><div class="cmp-row cmp-row-label" style="height:54px;">Kjønnsidentifisering**</div></div>
          <div class="cmp-col"><div class="cmp-col-head"><div class="cmp-tier-name">Basic</div><div class="cmp-price">5 290 NOK</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row " style="height:52px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div></div><div class="cmp-col"><div class="cmp-col-head"><div class="cmp-tier-name">Standard</div><div class="cmp-price">5 990 NOK</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row " style="height:52px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div></div><div class="cmp-col featured cmp-col-callout"><div class="cmp-col-head"><div class="cmp-tier-name">Pro</div><div class="cmp-price">7 490 NOK</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row featured" style="height:52px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div></div><div class="cmp-col"><div class="cmp-col-head"><div class="cmp-tier-name">Twins Basic</div><div class="cmp-sub">Tvilling</div><div class="cmp-price">5 290 NOK</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row " style="height:52px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row " style="height:54px;"><span class="cmp-check">✓</span></div></div><div class="cmp-col featured"><div class="cmp-col-head"><div class="cmp-tier-name">Twins Pro</div><div class="cmp-sub">Tvilling</div><div class="cmp-price">7 490 NOK</div></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-dash">–</span></div><div class="cmp-row cmp-row-section" style="height:71px;"></div><div class="cmp-row featured" style="height:52px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:54px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div><div class="cmp-row cmp-row-section" style="height:40px;"></div><div class="cmp-row featured" style="height:54px;"><span class="cmp-check">✓</span></div></div>
        </div>
      </div>
      <?php niptonline_guide_box(); ?>

      <div class="reveal cmp-foot" style="max-width:720px;margin-top:18px;">
        <p style="font-size:12px;line-height:1.6;color:var(--body-text);">** Påvisning av Y-kromosom angir «minst én gutt» eller «bare jenter». Ved tvillingsvangerskap kan kjønnet ikke bestemmes for hvert foster, og kjønnskromosomavvik er ikke med. Tilbys på forespørsel.</p>
      </div>
    </div>
  </section>

  <!-- USP ROW -->
  <section style="padding:50px 0 90px;">
    <div class="wrap" style="text-align:center;">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:18px;">Derfor velger kvinner utvidet NIPT</div>
      <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;">Mer enn en test — det er trygghet</h2>
      <p class="reveal" style="max-width:600px;margin:18px auto 0;font-size:16px;line-height:1.6;">Vår utvidede NIPT analyserer fritt føtalt DNA i blodet ditt og undersøker mer enn de tre vanligste trisomiene.</p>

      <div class="usp-grid reveal" style="display:grid;grid-template-columns:repeat(4,1fr);gap:32px;margin-top:56px;">
        <div>
          <div class="icon-chip" style="margin:0 auto 20px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12.5" r="8.2" stroke="var(--rose)" stroke-width="1.7"/><path d="M12 8V12.5L15 14.5" stroke="var(--rose)" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"/></svg>
          </div>
          <h3 class="h-benefit" style="font-size:17px;">Tidlig og trygt</h3>
          <p style="margin-top:10px;font-size:14px;line-height:1.55;">Tas fra svangerskapsuke 10+0 med en enkel blodprøve.</p>
        </div>
        <div>
          <div class="icon-chip" style="margin:0 auto 20px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><circle cx="12" cy="12.5" r="8" stroke="var(--rose)" stroke-width="1.7"/><circle cx="12" cy="12.5" r="4" stroke="var(--rose)" stroke-width="1.7"/><circle cx="12" cy="12.5" r="0.9" fill="var(--rose)"/></svg>
          </div>
          <h3 class="h-benefit" style="font-size:17px;">Svært høy sikkerhet</h3>
          <p style="margin-top:10px;font-size:14px;line-height:1.55;">&gt;99 % treffsikkerhet for trisomi 21, og svært få falske positive svar.</p>
        </div>
        <div>
          <div class="icon-chip" style="margin:0 auto 20px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><rect x="5" y="10.5" width="14" height="10" rx="2" stroke="var(--rose)" stroke-width="1.7"/><path d="M8 10.5V7.5C8 5.6 9.6 4 12 4C14.4 4 16 5.6 16 7.5V10.5" stroke="var(--rose)" stroke-width="1.7"/></svg>
          </div>
          <h3 class="h-benefit" style="font-size:17px;">Diskret og enkelt</h3>
          <p style="margin-top:10px;font-size:14px;line-height:1.55;">Bestill testen og velg klinikk i Sverige.</p>
        </div>
        <div>
          <div class="icon-chip" style="margin:0 auto 20px;">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none"><path d="M7 3.5H15L19 8V20.5H7Z" stroke="var(--rose)" stroke-width="1.7" stroke-linejoin="round"/><path d="M15 3.5V8H19" stroke="var(--rose)" stroke-width="1.7" stroke-linejoin="round"/><path d="M9.5 13H16.5M9.5 16.5H16.5" stroke="var(--rose)" stroke-width="1.5" stroke-linecap="round"/></svg>
          </div>
          <h3 class="h-benefit" style="font-size:17px;">Tydelige svar</h3>
          <p style="margin-top:10px;font-size:14px;line-height:1.55;">Du får et lettfattelig svar og personlig støtte hele veien.</p>
        </div>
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
        <h3 class="usp-p-t">Akkreditert laboratorium</h3>
        <p class="usp-p-b">Analyseres hos vår samarbeidspartner Life Genomics i Gøteborg — Sveriges eneste privateide akkrediterte NIPT-laboratorium.</p>
      </div>
      <div class="usp-p-item">
        <span class="usp-p-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 21.5s7-6 7-11.5a7 7 0 1 0-14 0c0 5.5 7 11.5 7 11.5Z"/><circle cx="12" cy="10" r="2.6"/></svg></span>
        <h3 class="usp-p-t">Over <?php echo (int) niptonline_n_total(); ?> prøvetakingssteder</h3>
        <p class="usp-p-b">På over <?php echo (int) niptonline_n_orter(); ?> steder i hele Sverige. Finner du ingen klinikk som passer, hjelper vi deg.</p>
      </div>
      <div class="usp-p-item">
        <span class="usp-p-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 5h16v11.5H9.5L5 20.5V5Z"/><path d="M12 8v5M9.5 10.5h5"/></svg></span>
        <h3 class="usp-p-t">Personlig støtte</h3>
        <p class="usp-p-b">Du får din egen faste lege som er tilgjengelig gjennom hele prosessen. Du når legen enkelt via pasientportalen.</p>
      </div>
      <div class="usp-p-item">
        <span class="usp-p-ic"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8 10.5V7.5a4 4 0 0 1 8 0v3"/><circle cx="12" cy="15.5" r="1.2"/></svg></span>
        <h3 class="usp-p-t">Opplysningene dine er trygge</h3>
        <p class="usp-p-b">Vi følger GDPR og behandler dataene dine med høyeste grad av fortrolighet.</p>
      </div>
    </div>
  </section>

  <!-- BOTTOM CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap bottom-grid reveal" style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:56px;align-items:center;">
      <div>
        <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;">Du fortjener trygghet</div>
        <h2 class="heading-lg" style="font-size:34px;line-height:1.2;color:var(--white);">For en roligere hverdag gjennom hele svangerskapet</h2>
        <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);max-width:440px;">Kunnskap gir deg mulighet til å ta valg som kjennes riktige for deg og familien din. Vi er her for å støtte deg.</p>
        <a href="#priser" class="pill-btn pill-white" style="margin-top:30px;">Bestill din test</a>
      </div>
      <div class="bottom-photo-col" style="position:relative;width:340px;height:340px;margin-left:auto;">
        <div style="width:100%;height:100%;border-radius:50%;overflow:hidden;">
          <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/break-gravid.jpg" alt="Gravid kvinne" style="width:100%;height:100%;object-fit:cover;object-position:85% 30%;display:block;">
        </div>
        <div style="position:absolute;bottom:-6px;right:-10px;background:var(--rose-pale);border-radius:50%;width:120px;height:120px;display:flex;align-items:center;justify-content:center;text-align:center;padding:14px;">
          <span style="font-family:var(--font-sans);font-weight:700;font-size:11px;letter-spacing:0.06em;text-transform:uppercase;color:var(--rose-deep);line-height:1.4;">Trygt gjennom hele svangerskapet</span>
        </div>
      </div>
    </div>
  </section>

  <!-- DITT PROVKIT — scroll-driven unboxing (real product photography) -->
  <section id="kit-scroll-wrapper" style="position:relative;height:1800px;">
    <div class="kit-sticky" style="position:sticky;top:92px;height:calc(100vh - 92px);min-height:600px;max-height:660px;display:flex;flex-direction:column;align-items:center;justify-content:center;overflow:hidden;background:var(--cream);padding:0 20px;box-sizing:border-box;">
      <div class="eyebrow" style="justify-content:center;display:flex;margin-bottom:16px;">Prøvesettet ditt</div>
      <h2 class="heading-lg" style="font-size:34px;line-height:1.2;text-align:center;margin-bottom:10px;">Alt du trenger, i én og samme eske</h2>
      <p style="max-width:480px;text-align:center;font-size:15px;line-height:1.6;margin-bottom:8px;color:var(--body-text);">Prøvesettet inneholder alt som trengs til prøvetakingen.</p>

      <div class="kit-stage" style="position:relative;width:100%;max-width:820px;aspect-ratio:16/9;margin-top:20px;">
        <canvas id="kit-canvas" style="position:absolute;inset:0;width:100%;height:100%;display:block;background-image:url(<?php echo NIPT_THEME_URL; ?>/assets/images/box-closed.jpg);background-size:cover;background-position:center;-webkit-mask-image:radial-gradient(ellipse 62% 62% at center, black 45%, transparent 92%);mask-image:radial-gradient(ellipse 62% 62% at center, black 45%, transparent 92%);"></canvas>
      </div>
    </div>
  </section>

  <?php if ( niptonline_has_page( 'faktakollen' ) ) : ?>
  <!-- FAKTAKOLLEN TEASER -->
  <section style="padding:90px 0 70px;">
    <div class="wrap">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Faktasjekken</div>
      <h2 class="heading-lg reveal" style="font-size:34px;margin-bottom:12px;max-width:640px;">Les om NIPT og tilstandene testen screener for</h2>
      <p class="reveal" style="font-size:15px;line-height:1.6;color:var(--body-text);max-width:560px;margin-bottom:40px;">Saklige, rolige fakta på vanlig norsk om syndromene og kromosomavvikene NIPT Pro kan oppdage.</p>
      <div class="fkl-carousel reveal">
        <button type="button" class="fkl-car-btn fkl-car-prev" id="fkl-car-prev" aria-label="Forrige"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M15 18L9 12L15 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
        <div class="fkl-carousel-track" id="fkl-carousel-track">
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/downs-syndrom-trisomi-21/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/downs-syndrom-trisomi-21.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Downs syndrom</span>
            <span class="fkl-card-b">Trisomi 21 — det vanligste kromosomavviket.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/edwards-syndrom-trisomi-18/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/edwards-syndrom-trisomi-18.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Edwards syndrom</span>
            <span class="fkl-card-b">Trisomi 18 — fakta og støtte.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/pataus-syndrom-trisomi-13/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/pataus-syndrom-trisomi-13.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Pataus syndrom</span>
            <span class="fkl-card-b">Trisomi 13 — hva det er og hva et resultat betyr.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/turners-syndrom/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/turners-syndrom.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Turners syndrom</span>
            <span class="fkl-card-b">45,X — ofte med god prognose.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/klinefelters-syndrom/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/klinefelters-syndrom.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Klinefelters syndrom</span>
            <span class="fkl-card-b">47,XXY — ofte milde symptomer.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/xyy-47-xyy/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/xyy-47-xyy.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">XYY</span>
            <span class="fkl-card-b">47,XYY — ofte udiagnostisert.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/22q11-deletionssyndrom-digeorge/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/22q11-deletionssyndrom-digeorge.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">22q11.2 (DiGeorge)</span>
            <span class="fkl-card-b">Den vanligste mikrodelesjonen.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/prader-willis-syndrom/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/prader-willis-syndrom.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Prader-Willis syndrom</span>
            <span class="fkl-card-b">Kan ha flere forskjellige årsaker.</span>
          </a>
          <a class="fkl-card" href="<?php echo esc_url( home_url( '/faktakollen/trisomi-16/' ) ); ?>">
            <span class="fkl-card-img"><img src="<?php echo NIPT_THEME_URL; ?>/assets/images/faktakollen/trisomi-16.jpg" alt="" loading="lazy" width="300" height="300"></span>
            <span class="fkl-card-t">Trisomi 16</span>
            <span class="fkl-card-b">Vanlig ved tidlige spontanaborter.</span>
          </a>
        </div>
        <button type="button" class="fkl-car-btn fkl-car-next" id="fkl-car-next" aria-label="Neste"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M9 18L15 12L9 6" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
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
              b.setAttribute("aria-label", "Side " + (i + 1));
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
        <a href="<?php echo esc_url( home_url( '/faktakollen/' ) ); ?>" class="pill-btn pill-rose">Se hele Faktasjekken</a>
      </p>
    </div>
  </section>

  <?php endif; ?>

  <!-- FAQ -->
  <section id="faq" style="background:var(--blush);padding:90px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">Vanlige spørsmål</div>
      <h2 class="heading-lg reveal" style="font-size:34px;margin-bottom:44px;">Det du lurer på, samlet</h2>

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
        <a href="<?php echo esc_url( home_url( '/vanliga-fragor/' ) ); ?>" class="pill-btn pill-rose">Flere vanlige spørsmål</a>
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
