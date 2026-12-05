<?php get_header(); ?>

<?php
niptonline_landing_hero( [
  'eyebrow'         => 'NIPT i Linköping',
  'h1'              => 'NIPT i Linköping — provtagning hos SYNLAB på två mottagningar',
  'lead'            => 'Beställ hem provkitet, lämna blodprovet i Linköping och få svar i patientportalen inom 6–10 arbetsdagar. Från 4 290 kr.',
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
      <div class="eyebrow reveal" style="margin-bottom:14px;">Våra partners i Linköping</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">SYNLAB @ Cordinator och SYNLAB @ Linköping health care</h2>
      <p class="reveal" style="font-size:15px;line-height:1.7;max-width:680px;margin-bottom:24px;">SYNLAB är ett av Europas största laboratorienätverk och en av våra partners för provtagning. I Linköping finns två mottagningar: SYNLAB @ Cordinator på Brigadgatan 26, som tar emot drop-in så du inte behöver boka tid, och SYNLAB @ Linköping health care på Torkelbergsgatan 14b. Öppettiderna skiljer sig åt, så kontrollera dem i listan nedan innan du åker. Blodprovet tas, och du betalar ingenting på plats.</p>
      <div class="reveal"><?php niptonline_clinic_list( 'linkoping' ); ?></div>
      <div class="reveal" style="margin-top:34px;"><?php niptonline_no_slots_notice( 'Linköping', true ); ?></div>
    </div>
  </section>

  <!-- UPPTAGNINGSOMRÅDE -->
  <section style="padding:56px 0;background:var(--blush);">
    <div class="wrap" style="max-width:760px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Upptagningsområde</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:18px;">Du behöver inte bo i Linköping</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Många som tar sitt NIPT här bor inte i Linköping. Mottagningarna är närmaste provtagningsställen för dig som bor i Motala, Mjölby, Åtvidaberg, Vadstena, Skänninge eller Kisa.</p>
        <p>Du behöver inte bo i Linköping för att använda mottagningarna i Linköping. Provkitet skickas hem till din adress var du än bor, och du tar med det dit när det passar dig.</p>
      </div>
    </div>
  </section>

  <!-- SÅ GÅR DET TILL -->
  <section style="padding:60px 0;">
    <div class="wrap" style="max-width:760px;">
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">Så går det till</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Du beställer NIPT direkt här på niptonline.se — ingen remiss från barnmorska eller vårdcentral behövs. Vi skickar provkitet inom 24 timmar efter beställningen, och det innehåller allt som behövs: provrör, märkning, instruktion till provtagaren och förbetald returfrakt.</p>
        <p>Sedan tar du med kitet till SYNLAB @ Cordinator på Brigadgatan 26 (drop-in, ingen tidsbokning behövs) eller SYNLAB @ Linköping health care på Torkelbergsgatan 14b. Öppettiderna skiljer sig åt, så kontrollera dem i listan ovan. Provtagningen tar några minuter och kan göras från graviditetsvecka 10+0.</p>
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
  'Var kan jag lämna blodprov för NIPT i Linköping?' => 'Hos SYNLAB @ Cordinator på Brigadgatan 26 (drop-in, ingen tidsbokning behövs) eller SYNLAB @ Linköping health care på Torkelbergsgatan 14b i Linköping. Öppettiderna skiljer sig åt – se listan på sidan.',
  'Jag bor inte i Linköping — kan jag ändå använda stället?' => 'Ja. Mottagningarna i Linköping är närmaste anslutna provtagningsställen för gravida från bland annat Motala, Mjölby, Åtvidaberg, Vadstena, Skänninge och Kisa. Provkitet skickas hem till dig, och du tar med det till en av mottagningarna när det passar.',
  'Vad kostar NIPT i Linköping?' => 'Från 4 290 kr, samma pris som i hela landet. Provtagning, frakt, returfrakt, analys och provsvar via läkare ingår — inga avgifter tillkommer och du betalar ingenting till provtagningsstället.',
  'Behöver jag remiss?' => 'Nej. Privat NIPT beställer du direkt själv — ingen remiss behövs från läkare, barnmorska eller vårdcentral. NIPT ersätter inte den löpande mödravården, utan är ett tillägg du väljer själv.',
  'Var analyseras provet?' => 'I Göteborg, hos vår samarbetspartner Life Genomics — ett laboratorium ackrediterat av Swedac enligt ISO 15189.',
  'Från vilken graviditetsvecka kan jag ta NIPT?' => 'Från vecka 10+0. Beställ gärna några dagar innan, så att provkitet hinner komma hem.',
  'Hur snabbt får jag svar?' => 'Normalt 6–10 arbetsdagar från att provet kommit fram till laboratoriet. Svaret levereras i din krypterade patientportal.',
];
niptonline_places_schema( [ 'linkoping' ], 'Linköping' );
niptonline_faq_section( $nipt_local_faq );
?>

<?php niptonline_landing_cta(); ?>
<?php get_footer(); ?>
