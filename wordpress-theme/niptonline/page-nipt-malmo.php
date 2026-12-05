<?php get_header(); ?>

<?php
niptonline_landing_hero( [
  'eyebrow'         => 'NIPT i Malmö',
  'h1'              => 'NIPT i Malmö — provtagning i Malmö och sydvästra Skåne',
  'lead'            => 'Beställ hem provkitet, lämna blodprovet nära dig och få svar i patientportalen inom 6–10 arbetsdagar. Från 4 290 kr.',
  'h1_size'         => '38px',
  'secondary_label' => 'Till provtagningsställen',
  'secondary_href'  => '#provtagningsstallen',
  'secondary_event' => 'till_provtagningsstallen',
] );
niptonline_landing_prices();
niptonline_steps_section( 'hur-funkar', '64px' );
niptonline_guide_section();
?>

  <!-- PROVTAGNINGSSTÄLLEN -->
  <section id="provtagningsstallen" style="padding:60px 0;background:var(--blush);">
    <div class="wrap" style="max-width:860px;">
      <div class="eyebrow reveal" style="margin-bottom:14px;">Provtagningsställen</div>
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:26px;">Här lämnar du blodprovet</h2>
      <div class="reveal">
        <?php niptonline_clinic_list( 'malmo', 'Malmö' ); ?>
        <h3 class="nipt-cl-h" style="margin-top:32px;">Sydvästra Skåne <span><?php echo count( niptonline_clinics( 'malmo_region' ) ); ?> st</span></h3>
        <?php niptonline_clinic_list_by_ort( 'malmo_region' ); ?>
      </div>
      <p class="reveal" style="font-size:14px;line-height:1.7;margin-top:24px;color:var(--body-text);">
        Många tar emot drop-in, men vissa kräver tidsbokning — kontrollera innan du åker. Se <a href="<?php echo esc_url( home_url( '/har-finns-vi/' ) ); ?>" style="color:var(--rose-deep);font-weight:600;">kartan över samtliga provtagningsställen</a> för öppettider och besöksdagar.
      </p>
      <div class="reveal" style="margin-top:34px;"><?php niptonline_no_slots_notice( 'Malmö', true ); ?></div>
    </div>
  </section>

  <!-- SÅ GÖR DU -->
  <section style="padding:64px 0 60px;">
    <div class="wrap" style="max-width:760px;">
      <h2 class="heading-lg reveal" style="font-size:28px;line-height:1.24;margin-bottom:16px;">Så gör du i Malmö</h2>
      <div class="content reveal" style="font-size:15px;line-height:1.7;">
        <p>Du beställer NIPT direkt här på niptonline.se — ingen remiss från barnmorska eller vårdcentral behövs. Vi skickar provkitet inom 24 timmar efter beställningen, och det innehåller allt som behövs, inklusive förbetald returfrakt.</p>
        <p>Sedan tar du med kitet till något av <?php echo (int) niptonline_clinic_count( [ 'malmo', 'malmo_region' ] ); ?> provtagningsställen i Malmö och sydvästra Skåne. I Malmö finns MACC:s två mottagningar — vid Drottningtorget och på Jägersro — samt SYNLAB hos Scandinavian Gastro Clinic vid Hyllie Stationstorg (tidsbokning). Därutöver finns provtagning i Lund, Trelleborg, Svedala, Lomma, Staffanstorp, Löddeköpinge, Eslöv, Skurup, Sjöbo, Höör och Hörby. Blodprovet tas från graviditetsvecka 10+0, och du betalar ingenting på plats.</p>
        <p>Provet analyseras i Göteborg på ett laboratorium ackrediterat av Swedac enligt ISO 15189. Svaret levereras i din krypterade patientportal inom 6–10 arbetsdagar, och du har en egen ansvarig läkare genom hela processen.</p>
      </div>
    </div>
  </section>

  <!-- ALLT INGÅR -->
  <section style="padding:60px 0;">
    <div class="wrap" style="max-width:860px;"><div class="reveal"><?php niptonline_included_block(); ?></div></div>
  </section>


<?php
$nipt_local_faq = [
  'Var kan jag lämna blodprov för NIPT i Malmö?' => 'I Malmö finns MACC vid Drottningtorget på Östra Tullgatan, MACC Jägersro på Derbyvägen och SYNLAB hos Scandinavian Gastro Clinic på Hyllie Stationstorg 13 (tidsbokning). I sydvästra Skåne finns ytterligare ' . niptonline_clinic_count( [ 'malmo_region' ] ) . ' provtagningsställen, bland annat i Lund, Trelleborg, Lomma, Staffanstorp, Eslöv, Skurup, Sjöbo, Höör och Hörby. Flera av dem är mobila vårdenheter, där dagar och tider varierar — aktuella tider finns alltid i kartan.',
  'Vad kostar NIPT i Malmö?' => 'Från 4 290 kr, samma pris som i hela landet. Provtagning, frakt, returfrakt, analys och provsvar via läkare ingår — inga avgifter tillkommer och du betalar ingenting till provtagningsstället.',
  'Behöver jag remiss eller tidsbokning?' => 'Ingen remiss behövs — du beställer direkt själv. Många provtagningsställen tar emot drop-in, men vissa kräver tidsbokning. Kontrollera i kartan innan du åker.',
  'Var analyseras provet?' => 'I Göteborg, hos vår samarbetspartner Life Genomics — ett laboratorium ackrediterat av Swedac enligt ISO 15189.',
  'Från vilken graviditetsvecka kan jag ta NIPT?' => 'Från vecka 10+0. Beställ gärna några dagar innan, så att provkitet hinner komma hem.',
  'Hur snabbt får jag svar?' => 'Normalt 6–10 arbetsdagar från att provet kommit fram till laboratoriet. Svaret levereras i din krypterade patientportal.',
];
niptonline_places_schema( [ 'malmo', 'malmo_region' ], 'Malmö' );
niptonline_faq_section( $nipt_local_faq );
?>

<?php niptonline_landing_cta(); ?>
<?php get_footer(); ?>
