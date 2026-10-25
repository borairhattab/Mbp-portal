<?php
/** Self-referencing footer link: "#" on its own page, real permalink elsewhere. */
function niptonline_page_href( $slug ) {
    return is_page( $slug ) ? '#' : esc_url( home_url( '/' . $slug . '/' ) );
}
?>
  <!-- FOOTER -->
  <footer dir="ltr" style="background:var(--ink);padding:64px 0 32px;text-align:left;">
    <div class="wrap footer-grid" style="display:grid;grid-template-columns:1.3fr 1fr 1fr 1fr;gap:40px;">
      <div>
        <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/niptonline-logo.png" alt="niptonline.se" style="height:58px;width:auto;display:block;margin-bottom:16px;">
        <p style="font-size:13px;line-height:1.6;color:rgba(255,255,255,0.55);max-width:280px;">Trygg och tillgänglig NIPT-testning för gravida i hela Sverige, analyserad hos vår samarbetspartner Life Genomics i Göteborg.</p>
      </div>

      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Tjänsten</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="<?php echo niptonline_page_href( 'sa-gar-det-till' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Så går det till</a>
          <a href="<?php echo niptonline_page_href( 'har-finns-vi' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Här finns vi</a>
          <a href="<?php echo niptonline_page_href( 'nipt-goteborg' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">NIPT Göteborg</a>
          <a href="<?php echo niptonline_page_href( 'nipt-stockholm' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">NIPT Stockholm</a>
          <a href="<?php echo niptonline_page_href( 'nipt-malmo' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">NIPT Malmö</a>
          <a href="<?php echo niptonline_page_href( 'nipt-pris' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Provpaket &amp; pris</a>
          <a href="<?php echo niptonline_page_href( 'jamfor-provpaket' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Jämför provpaket</a>
          <a href="<?php echo niptonline_page_href( 'faktakollen' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Faktakollen</a>
          <a href="<?php echo niptonline_page_href( 'var-analyseras-ditt-prov' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Var analyseras ditt prov?</a>
          <a href="<?php echo niptonline_page_href( 'prismatchning' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Prismatchning</a>
          <a href="<?php echo niptonline_page_href( 'vanliga-fragor' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Vanliga frågor</a>
        </div>
      </div>

      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Om oss</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="<?php echo niptonline_page_href( 'om-oss' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Om oss</a>
          <a href="<?php echo niptonline_page_href( 'cookie-policy' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Cookie Policy</a>
          <a href="<?php echo niptonline_page_href( 'om-nipt' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Om NIPT</a>
          <a href="<?php echo niptonline_page_href( 'integritetspolicy' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Integritetspolicy</a>
          <a href="<?php echo niptonline_page_href( 'kopvillkor' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Villkor</a>
        </div>
      </div>

      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Kontakt</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="<?php echo niptonline_page_href( 'kontakt' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Kontakt</a>
          <a href="mailto:info@niptonline.se" style="font-size:13px;color:rgba(255,255,255,0.75);">info@niptonline.se</a>
          <a href="<?php echo niptonline_page_href( 'patientportalen' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Patientportalen</a>
          <p style="font-size:12px;line-height:1.6;color:rgba(255,255,255,0.5);margin:0;font-style:italic;">Obs! Har du beställt NIPT och behöver komma i kontakt med oss gör du det smidigast via patientportalen. Där kan du skriva meddelande direkt till din ansvariga läkare.</p>
        </div>
      </div>
    </div>

    <div class="wrap" style="margin-top:48px;padding-top:20px;border-top:1px solid rgba(255,255,255,0.1);">
      <p style="font-size:12px;line-height:1.6;color:rgba(255,255,255,0.55);margin:0 0 8px;">NiptOnline är en del av Galenius Health AB som är registrerad vårdgivare hos Inspektionen för Vård och Omsorg, IVO.</p>
      <p style="font-size:12px;color:rgba(255,255,255,0.4);">© 2026 niptonline.se. Alla rättigheter förbehållna.</p>
    </div>
  </footer>


</div>
<?php wp_footer(); ?>
</body>
</html>
