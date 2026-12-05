<?php get_header(); ?>

<?php
niptonline_landing_hero( [
  'eyebrow'         => 'NIPT i Kiruna',
  'h1'              => 'NIPT i Kiruna — provtagning hos Kirunahälsan',
  'lead'            => 'Beställ hem provkitet, lämna blodprovet i Kiruna och få svar i patientportalen inom 6–10 arbetsdagar. Från 4 290 kr.',
  'h1_size'         => '38px',
  'secondary_label' => 'Till provtagningsstället',
  'secondary_href'  => '#provtagningsstallen',
  'secondary_event' => 'till_provtagningsstallen',
] );
niptonline_landing_prices();
niptonline_steps_section( 'hur-funkar', '64px' );
niptonline_guide_section();

/* Öppettiderna hämtas från Provio-synken (samma som i klinikkortet) så texten aldrig går ur fas med kartan. */
$nipt_kiruna = niptonline_clinics( 'kiruna' );
$nipt_kiruna_h = ! empty( $nipt_kiruna[0]['hours'] ) ? $nipt_kiruna[0]['hours'] : '';
?>

  <!-- SAMARBETSPARTNERN -->
  <section id="provtagningsstallen" style="padding:0 0 56px;">
    <div class="wrap" style="max-width:820px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Vår partner i Kiruna</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">Kirunahälsan på Kaserngatan 6</h2>
      <p class="reveal" style="font-size:15px;line-height:1.7;max-width:680px;margin-bottom:24px;">Kirunahälsan är vårt anslutna provtagningsställe i Kiruna och det nordligaste i landet. Provtagningen sker på bestämda tider<?php echo $nipt_kiruna_h !== '' ? ' (just nu: ' . esc_html( $nipt_kiruna_h ) . ')' : ''; ?> och du bokar tid i förväg — bokningslänken finns under &rdquo;Visa på kartan&rdquo; nedan. Blodprovet tas, och du betalar ingenting på plats.</p>
      <div class="reveal"><?php niptonline_clinic_list( 'kiruna' ); ?></div>
      <div class="reveal" style="margin-top:34px;"><?php niptonline_no_slots_notice( 'Kiruna', true ); ?></div>
    </div>
  </section>

  <!-- UPPTAGNINGSOMRÅDE -->
  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Upptagningsområde</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:18px;">Även för dig som bor utanför Kiruna</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Avstånden är långa i norr, och Kirunahälsan är närmaste anslutna provtagningsställe för dig som bor i Kiruna kommun — till exempel Jukkasjärvi, Abisko, Svappavaara och Vittangi — och för dig i Gällivare med omnejd.</p>
        <p>Du behöver inte bo i Kiruna för att använda mottagningen. Provkitet skickas hem till dig var du än bor, och du tar med det dit när det passar dig. Eftersom provtagningen sker på bestämda tider är det bra att beställa i god tid, så att kitet hinner fram och du kan boka en tid som passar.</p>
      </div>
    </div>
  </section>

  <!-- SÅ GÅR DET TILL -->
  <section style="padding:60px 0;">
    <div class="wrap" style="max-width:760px;">
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">Så går det till</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Du beställer NIPT direkt här på niptonline.se — ingen remiss från barnmorska eller vårdcentral behövs. Vi skickar provkitet inom 24 timmar efter beställningen, och det innehåller allt som behövs: provrör, märkning, instruktion till provtagaren och förbetald returfrakt.</p>
        <p>Sedan bokar du tid hos Kirunahälsan på Kaserngatan 6 (tidsbokning krävs — kontrollera gärna provtagningstiderna i listan ovan) och tar med kitet dit. Provtagningen tar några minuter och kan göras från graviditetsvecka 10+0.</p>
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
  'Var kan jag lämna blodprov för NIPT i Kiruna?' => 'Hos Kirunahälsan på Kaserngatan 6 i Kiruna. Provtagningen sker på bestämda tider och kräver tidsbokning — se provtagningstider och bokningslänk i listan på sidan.',
  'Behöver jag boka tid?' => 'Ja. Kirunahälsan tar emot prov på bokade tider, och bokningslänken hittar du under "Visa på kartan" i listan på sidan. Boka gärna så snart du fått provkitet.',
  'Jag bor inte i Kiruna — kan jag ändå använda stället?' => 'Ja. Kirunahälsan är närmaste anslutna provtagningsställe för gravida från bland annat Jukkasjärvi, Abisko, Svappavaara, Vittangi och Gällivare. Provkitet skickas hem till dig, och du tar med det till mottagningen på din bokade tid.',
  'Vad kostar NIPT i Kiruna?' => 'Från 4 290 kr, samma pris som i hela landet. Provtagning, frakt, returfrakt, analys och provsvar via läkare ingår — inga avgifter tillkommer och du betalar ingenting till provtagningsstället.',
  'Behöver jag remiss?' => 'Nej. Privat NIPT beställer du direkt själv — ingen remiss behövs från läkare, barnmorska eller vårdcentral. NIPT ersätter inte den löpande mödravården, utan är ett tillägg du väljer själv.',
  'Var analyseras provet?' => 'I Göteborg, hos vår samarbetspartner Life Genomics — ett laboratorium ackrediterat av Swedac enligt ISO 15189.',
  'Från vilken graviditetsvecka kan jag ta NIPT?' => 'Från vecka 10+0. Beställ gärna i god tid, så att provkitet hinner komma hem och du kan boka en provtagningstid som passar.',
  'Hur snabbt får jag svar?' => 'Normalt 6–10 arbetsdagar från att provet kommit fram till laboratoriet. Svaret levereras i din krypterade patientportal.',
];
niptonline_places_schema( [ 'kiruna' ], 'Kiruna' );
niptonline_faq_section( $nipt_local_faq );
?>

<?php niptonline_landing_cta(); ?>
<?php get_footer(); ?>
