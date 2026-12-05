<?php
/**
 * Arabisk startsida (/ar/). Samma struktur som page-en.php, översatt till
 * arabiska. dir="rtl" sätts automatiskt via niptonline_html_lang_dir()
 * (header.php) för den här sidan. NOINDEX tills arabisk text granskats
 * av en arabisktalande — se niptonline_is_noindex() i functions.php.
 */
$nipt_ar_faq = [
  'ما هو تحليل NIPT؟' => 'تحليل NIPT (الفحص الجيني اللاتوغلي قبل الولادة) هو فحص دم يحلل الحمض النووي الجنيني الحر في دم الحامل لتقييم احتمالية وجود بعض اضطرابات الكروموسومات لدى الجنين.',
  'متى يمكنني إجراء الفحص؟' => 'يمكن إجراء الفحص ابتداءً من الأسبوع 10+0 من الحمل. يُفضَّل الطلب قبل أيام قليلة من موعد سحب العينة حتى يصلك الطقم في الوقت المناسب.',
  'كم تكلفة تحليل NIPT؟' => 'ابتداءً من 4,290 كرونة سويدية. يشمل السعر طقم الفحص المُرسل إلى منزلك، الشحن، سحب العينة، التحليل، والنتيجة عبر طبيب — دون أي رسوم إضافية.',
  'أين تُحلَّل عينتي؟' => 'في يوتوبوري، لدى شريكنا المختبري Life Genomics — مختبر معتمد من Swedac وفق معيار ISO 15189.',
  'هل الفحص خطير عليّ أو على طفلي؟' => 'لا. تحليل NIPT هو سحب دم عادي من الذراع ولا يحمل أي خطر للإجهاض، على عكس الفحوصات التداخلية مثل بزل السائل الأمنيوسي.',
  'كم يستغرق الحصول على النتيجة؟' => 'تصلك النتيجة عادةً خلال 6–10 أيام عمل عبر بوابة المريض المشفّرة الخاصة بك.',
  'ما الفرق بين الباقات؟' => 'تغطي باقة Basic أكثر حالات التثلث الصبغي شيوعاً. تضيف باقة Standard اضطرابات الكروموسومات الجنسية. أما Pro فهي التحليل الأكثر شمولاً، وتغطي المزيد من اضطرابات الكروموسومات ومتلازمات الحذف الدقيق. إذا كنتِ حاملاً بتوأم، اختاري Twins Basic أو Twins Pro بدلاً من ذلك.',
  'هل يجب إجراء موجات فوق صوتية؟' => 'نوصي بإجراء موجات فوق صوتية مبكرة قبل تحليل NIPT، لأنها تؤكد عمر الحمل بدقة وعدد الأجنة — وكلاهما مهم لدقة النتيجة. ومع ذلك، فهذا ليس شرطاً، والقرار يعود إليك بالكامل: يمكنك طلب التحليل في الحالتين. عادةً ما تُجرى الموجات فوق الصوتية المبكرة كجزء من متابعة الحمل الاعتيادية، وليست فحصاً تحتاجين لحجزه خصيصاً لهذا التحليل.',
  'هل يمكنني الحصول على نتيجتي باللغة العربية؟' => 'حالياً نقدم النتيجة باللغة السويدية أو الإنجليزية فقط. نحن نعمل على إتاحة النتائج باللغة العربية أيضاً في أقرب وقت ممكن.',
  'ماذا يحدث إذا أظهر الفحص احتمالية مرتفعة؟' => 'سيتواصل معك فريقنا ويساعدك بمعلومات حول الخطوات التالية، مثل إحالة لفحص تأكيدي.',
];
get_header(); ?>

  <!-- HERO -->
  <section style="padding:40px 0 60px;">
    <div class="wrap hero-grid" style="display:grid;grid-template-columns:1.05fr 0.95fr;grid-template-areas:'heading photo' 'rest photo';column-gap:64px;row-gap:0;align-items:center;">
      <div class="hero-heading">
        <div class="eyebrow hero-anim-1" style="margin-bottom:20px;">ابتداءً من الأسبوع 10+0 من الحمل</div>
        <h1 class="display-h hero-h1-duo hero-anim-2">
          تحليل NIPT يمنحك الطمأنينة.<br class="hero-br">والطمأنينة يجب أن تكون في متناول الجميع.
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
          <strong>فحص دم بسيط وآمن</strong> ابتداءً من الأسبوع 10+0 من الحمل. سحب العينة متاح في أكثر من <?php echo (int) niptonline_n_total(); ?> موقعاً في السويد، والتحليل في مختبر معتمد من Swedac في يوتوبوري.
        </p>

        <p class="hero-anim-3" style="margin-top:14px;font-size:13px;line-height:1.6;max-width:460px;color:var(--body-text);font-style:italic;">
          ملاحظة: حالياً يمكننا تقديم النتيجة باللغة السويدية أو الإنجليزية فقط، ونعمل على إتاحتها باللغة العربية أيضاً في أقرب وقت ممكن.
        </p>

        <div class="hero-anim-3 trust-bar" style="margin-top:36px;">
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><rect x="4" y="5.5" width="16" height="15" rx="2" stroke-width="1.7"/><path d="M4 9.5H20" stroke-width="1.7"/><path d="M8 3.5V7" stroke-width="1.7" stroke-linecap="round"/><path d="M16 3.5V7" stroke-width="1.7" stroke-linecap="round"/></svg></div>
            <span>من الأسبوع 10+0</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M7 3C7 3 7 8 12 12C17 16 17 21 17 21" stroke-width="1.7" stroke-linecap="round"/><path d="M17 3C17 3 17 8 12 12C7 16 7 21 7 21" stroke-width="1.7" stroke-linecap="round"/><path d="M8.3 7H15.7" stroke-width="1.4" stroke-linecap="round"/><path d="M8.3 17H15.7" stroke-width="1.4" stroke-linecap="round"/></svg></div>
            <span>حتى 102 واسم</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M12 21C12 21 19 14.1 19 9.5C19 5.36 15.87 2 12 2C8.13 2 5 5.36 5 9.5C5 14.1 12 21 12 21Z" stroke-width="1.6" stroke-linejoin="round"/><circle cx="12" cy="9.3" r="2.6" stroke-width="1.5"/></svg></div>
            <span>أكثر من <?php echo (int) niptonline_n_total(); ?> موقعاً</span>
          </div>
          <div class="trust-div"></div>
          <div class="trust-item">
            <div class="trust-icon"><svg width="16" height="16" viewBox="0 0 24 24" fill="none"><path d="M20 4.5V9.7a1 1 0 0 1-.29.7l-8.5 8.5a1 1 0 0 1-1.42 0l-5.19-5.19a1 1 0 0 1 0-1.42l8.5-8.5a1 1 0 0 1 .7-.29H19a1 1 0 0 1 1 1Z" stroke-width="1.6" stroke-linejoin="round"/><circle cx="15.5" cy="8.5" r="1.2" stroke-width="1.4"/></svg></div>
            <span>ابتداءً من 4,290 كرونة</span>
          </div>
        </div>

        <div class="hero-anim-3" style="display:flex;align-items:center;gap:26px;margin-top:38px;flex-wrap:wrap;">
          <a href="#packages" class="pill-btn pill-rose">اطلبي فحصك</a>
          <a href="#how-it-works" class="text-link">كيف يعمل الفحص <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
        </div>
      </div>
    </div>
  </section>

  <!-- PACKAGES -->
  <section id="packages" style="padding:40px 0 90px;">
    <div class="wrap">
      <div style="max-width:640px;margin-bottom:48px;">
        <div class="eyebrow reveal" style="margin-bottom:16px;">الباقات والأسعار</div>
        <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;">خمس باقات، لكِ ولحملك</h2>
        <p class="reveal" style="margin-top:16px;font-size:15px;line-height:1.6;">كل باقة تحلل نفس عينة الدم من نفس الفحص. كلما ارتفعت الباقة، زادت اضطرابات الكروموسومات التي يغطيها التحليل.</p>
      </div>

      <?php niptonline_tier_switch( 'ar' ); ?>
      <div class="tier-grid" data-active="single">
        <?php niptonline_tier_cards( 'ar' ); ?>
      </div>

      <div class="reveal nipt-guide" style="margin-top:40px;">
        <h3>غير متأكدة من الباقة المناسبة لكِ؟</h3>
        <p>تحلل جميع الباقات نفس عينة الدم في نفس المختبر. الفرق هو عدد اضطرابات الكروموسومات التي يغطيها التحليل.</p>
        <ul>
          <li><strong>Basic</strong> — تريدين معرفة أكثر ثلاث حالات تثلث صبغي شيوعاً: متلازمة داون وإدواردز وباتو.</li>
          <li><strong>Standard</strong> — تريدين أيضاً معرفة اضطرابات الكروموسومات الجنسية، مثل متلازمة تيرنر وكلاينفلتر.</li>
          <li><strong>Pro</strong> — تريدين التحليل الأكثر شمولاً، ويغطي التثلث الصبغي 9 و16 و22 و92 متلازمة حذف دقيق.</li>
          <li><strong>Twins Basic أو Twins Pro</strong> — أنتِ حامل بتوأم. يعمل التحليل بشكل مختلف في هذه الحالة، ولا يمكن تقييم اضطرابات الكروموسومات الجنسية.</li>
        </ul>
        <p class="nipt-guide-f">يمكنكِ تغيير الباقة حتى لحظة الدفع في صفحة الدفع.</p>
      </div>

      <div class="reveal nipt-incl-grid" style="margin-top:40px;">
        <?php niptonline_included_block( 'ar' ); ?>
      </div>
    </div>
  </section>

  <!-- HOW IT WORKS -->
  <section id="how-it-works" style="background:var(--blush);padding:90px 0;">
    <div class="wrap" style="text-align:center;">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:18px;">كيف يعمل الفحص</div>
      <h2 class="heading-lg reveal" style="font-size:36px;line-height:1.2;margin-bottom:20px;">بسيط، من البداية حتى النتيجة</h2>
      <p class="reveal" style="max-width:520px;margin:0 auto 56px;font-size:15px;line-height:1.6;">ثلاث خطوات رئيسية في رحلتك، من الطلب وحتى النتيجة.</p>

      <div class="steps-photo-row reveal" style="display:flex;align-items:flex-start;justify-content:center;gap:20px;max-width:820px;margin:0 auto 24px;">
        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-provkit.jpg" alt="طقم الفحص" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">١</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">اطلبي طقم الفحص</h3>
        </div>
        <div class="step-arrow" style="padding-top:60px;flex-shrink:0;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="var(--mist)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-provtagning.jpg" alt="سحب العينة في عيادة" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">٢</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">اسحبي عينة الدم</h3>
        </div>
        <div class="step-arrow" style="padding-top:60px;flex-shrink:0;">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="var(--mist)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
        </div>
        <div style="flex:1;min-width:0;">
          <div style="position:relative;border-radius:var(--r-card-sm);overflow:hidden;aspect-ratio:1/1;">
            <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/ai-svar.jpg" alt="النتيجة في بوابة المريض" style="width:100%;height:100%;object-fit:cover;display:block;">
            <span style="position:absolute;top:12px;left:12px;width:28px;height:28px;border-radius:50%;background:var(--rose);color:var(--white);font-weight:700;font-size:13px;display:flex;align-items:center;justify-content:center;">٣</span>
          </div>
          <h3 class="h-benefit" style="font-size:16px;margin-top:16px;text-align:center;">احصلي على نتيجتك</h3>
        </div>
      </div>

      <div class="reveal" style="margin-top:12px;">
        <a href="#packages" class="pill-btn pill-rose">اطلبي فحصك</a>
      </div>
    </div>
  </section>

  <!-- WHERE WE ARE -->
  <section style="padding:70px 0;">
    <div class="wrap" style="max-width:640px;text-align:center;">
      <div class="eyebrow reveal" style="justify-content:center;display:flex;margin-bottom:16px;">أين نحن</div>
      <h2 class="heading-lg reveal" style="font-size:30px;line-height:1.2;margin-bottom:16px;">نحن متواجدون في أكثر من 150 موقعاً في السويد</h2>
      <p class="reveal" style="font-size:15px;line-height:1.65;margin-bottom:22px;">من مالمو جنوباً إلى لوليا شمالاً — سحب العينة متاح في أكثر من 100 مدينة وبلدة في جميع أنحاء البلاد.</p>
      <p class="reveal">
        <a href="<?php echo esc_url( home_url( '/har-finns-vi/' ) ); ?>" class="text-link">عرض جميع مواقع سحب العينة (الصفحة باللغة السويدية) <svg width="13" height="13" viewBox="0 0 24 24" fill="none"><path d="M5 12H19M19 12L13 6M19 12L13 18" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg></a>
      </p>
    </div>
  </section>

  <!-- BOTTOM CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap bottom-grid reveal" style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:56px;align-items:center;">
      <div>
        <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;">تستحقين الطمأنينة</div>
        <h2 class="heading-lg" style="font-size:34px;line-height:1.2;color:var(--white);">لراحة بال أكبر طوال فترة حملك</h2>
        <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);max-width:440px;">المعرفة تمنحك القدرة على اتخاذ القرارات التي تناسبك أنتِ وعائلتك. نحن هنا لدعمك.</p>
        <a href="#packages" class="pill-btn pill-white" style="margin-top:30px;">اطلبي فحصك</a>
      </div>
      <div class="bottom-photo-col" style="position:relative;width:340px;height:340px;margin-left:auto;">
        <div style="width:100%;height:100%;border-radius:50%;overflow:hidden;">
          <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/break-gravid.jpg" alt="امرأة حامل" style="width:100%;height:100%;object-fit:cover;object-position:85% 30%;display:block;">
        </div>
        <div style="position:absolute;bottom:-6px;right:-10px;background:var(--rose-pale);border-radius:50%;width:120px;height:120px;display:flex;align-items:center;justify-content:center;text-align:center;padding:14px;">
          <span style="font-family:var(--font-sans);font-weight:700;font-size:11px;letter-spacing:0.06em;color:var(--rose-deep);line-height:1.4;">دعم طوال فترة الحمل</span>
        </div>
      </div>
    </div>
  </section>

  <!-- FAQ -->
  <section id="faq" style="background:var(--blush);padding:90px 0;">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:16px;">الأسئلة الشائعة</div>
      <h2 class="heading-lg reveal" style="font-size:34px;margin-bottom:44px;">إجابات على ما يشغل بالكِ</h2>

      <div class="reveal">
        <div id="faq-list">
          <?php foreach ( $nipt_ar_faq as $q => $a ) : ?>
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

<?php niptonline_faq_schema( $nipt_ar_faq ); ?>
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
