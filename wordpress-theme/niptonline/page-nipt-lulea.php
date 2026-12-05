<?php get_header(); ?>

<?php
niptonline_landing_hero( [
  'eyebrow'         => 'NIPT i Luleå',
  'h1'              => 'NIPT i Luleå och Piteå — provtagning i Norrbotten',
  'lead'            => 'Beställ hem provkitet, lämna blodprovet i Luleå eller Piteå och få svar i patientportalen inom 6–10 arbetsdagar. Från 4 290 kr.',
  'h1_size'         => '38px',
  'secondary_label' => 'Till provtagningsställen',
  'secondary_href'  => '#provtagningsstallen',
  'secondary_event' => 'till_provtagningsstallen',
] );
niptonline_landing_prices();
niptonline_steps_section( 'hur-funkar', '64px' );
niptonline_guide_section();
?>

  <!-- SAMARBETSPARTNERN -->
  <section id="provtagningsstallen" style="padding:0 0 56px;">
    <div class="wrap" style="max-width:820px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Våra partners i Norrbotten</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">byKrona och Visida i Luleå, Avonova i Piteå</h2>
      <p class="reveal" style="font-size:15px;line-height:1.7;max-width:680px;margin-bottom:24px;">I Norrbotten samarbetar vi med byKrona på Storgatan och Visida på Spantgatan i Luleå samt Avonova på Aronsgatan i Piteå. Du väljer själv vilken som passar dig bäst. Blodprovet tas, och du betalar ingenting på plats.</p>
      <div class="reveal"><?php niptonline_clinic_list( 'lulea' ); ?></div>
      <div class="reveal" style="margin-top:34px;"><?php niptonline_no_slots_notice( 'Luleå', true ); ?></div>
    </div>
  </section>

  <!-- UPPTAGNINGSOMRÅDE -->
  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Upptagningsområde</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:18px;">Hit kommer gravida från stora delar av Norrbotten</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Avstånden är långa i Norrbotten, och mottagningarna i Luleå och Piteå tar emot gravida från Boden, Älvsbyn, Kalix, Råneå, Haparanda, Överkalix, Arvidsjaur, Arjeplog, Jokkmokk och Gällivare. Bor du längre norrut finns en egen mottagning i Kiruna — se <a href="<?php echo esc_url( home_url( '/nipt-kiruna/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">NIPT i Kiruna</a>.</p>
        <p>Du behöver inte bo i Luleå för att använda mottagningarna i Norrbotten. Provkitet skickas hem till din adress var du än bor, och du tar med det dit när det passar dig.</p>
      </div>
    </div>
  </section>

  <!-- SÅ GÅR DET TILL -->
  <section style="padding:60px 0;">
    <div class="wrap" style="max-width:760px;">
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">Så går det till</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Du beställer NIPT direkt här på niptonline.se — ingen remiss från barnmorska eller vårdcentral behövs. Vi skickar provkitet inom 24 timmar efter beställningen, och det innehåller allt som behövs: provrör, märkning, instruktion till provtagaren och förbetald returfrakt.</p>
        <p>Sedan tar du med kitet till byKrona på Storgatan 48 eller Visida på Spantgatan 2 i Luleå, eller Avonova på Aronsgatan 5 i Piteå. Provtagningen tar några minuter och kan göras från graviditetsvecka 10+0.</p>
        <p>Provet analyseras i Göteborg på ett laboratorium ackrediterat av Swedac enligt ISO 15189. Svaret levereras i din krypterade patientportal inom 6–10 arbetsdagar, och du har en egen ansvarig läkare genom hela processen.</p>
        <p style="font-size:14px;color:var(--body-text);">Skulle du föredra att lämna provet någon annanstans går det också bra — allt som behövs finns i kitet, så din vårdcentral kan ta blodprovet. Se <a href="<?php echo esc_url( home_url( '/har-finns-vi/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">kartan</a> för samtliga provtagningsställen i landet.</p>
      </div>
    </div>
  </section>

  <!-- ALLT INGÅR -->
  <section style="padding:0 0 60px;">
    <div class="wrap" style="max-width:820px;"><div class="reveal"><?php niptonline_included_block(); ?></div></div>
  </section>


<?php
$nipt_local_faq = [
  'Var kan jag lämna blodprov för NIPT i Luleå?' => 'Hos byKrona på Storgatan 48 eller Visida på Spantgatan 2 i Luleå, eller Avonova på Aronsgatan 5 i Piteå.',
  'Jag bor inte i Luleå — kan jag ändå använda stället?' => 'Ja, och det är vanligt. Mottagningarna i Luleå och Piteå tar emot gravida från Boden, Älvsbyn, Kalix, Haparanda, Gällivare och övriga Norrbotten. Bor du i Kiruna finns en egen mottagning där.',
  'Vad kostar NIPT i Luleå?' => 'Från 4 290 kr, samma pris som i hela landet. Provtagning, frakt, returfrakt, analys och provsvar via läkare ingår — inga avgifter tillkommer och du betalar ingenting till provtagningsstället.',
  'Behöver jag remiss?' => 'Nej. Privat NIPT beställer du direkt själv — ingen remiss behövs från läkare, barnmorska eller vårdcentral. NIPT ersätter inte den löpande mödravården, utan är ett tillägg du väljer själv.',
  'Var analyseras provet?' => 'I Göteborg, hos vår samarbetspartner Life Genomics — ett laboratorium ackrediterat av Swedac enligt ISO 15189.',
  'Från vilken graviditetsvecka kan jag ta NIPT?' => 'Från vecka 10+0. Beställ gärna några dagar innan, så att provkitet hinner komma hem.',
  'Hur snabbt får jag svar?' => 'Normalt 6–10 arbetsdagar från att provet kommit fram till laboratoriet. Svaret levereras i din krypterade patientportal.',
];
niptonline_places_schema( [ 'lulea' ], 'Luleå' );
niptonline_faq_section( $nipt_local_faq );
?>

<?php niptonline_landing_cta(); ?>
<?php get_footer(); ?>
