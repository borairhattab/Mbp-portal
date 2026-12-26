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
        <img src="<?php echo NIPT_THEME_URL; ?>/assets/images/niptonline-logo.png" alt="NiptOnline" style="height:58px;width:auto;display:block;margin-bottom:16px;">
        <p style="font-size:13px;line-height:1.6;color:rgba(255,255,255,0.55);max-width:280px;">Trygg NIPT-testing for gravide, analysert hos vår samarbeidspartner Life Genomics i Gøteborg.</p>
      </div>

      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Tjenesten</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="<?php echo niptonline_page_href( 'sa-gar-det-till' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Slik fungerer det</a>
          <a href="<?php echo niptonline_page_href( 'har-finns-vi' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Her finner du oss</a>
          <a href="<?php echo niptonline_page_href( 'nipt-pris' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Pakker og priser</a>
          <a href="<?php echo niptonline_page_href( 'jamfor-provpaket' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Sammenlign pakker</a>
          <?php if ( niptonline_has_page( 'faktakollen' ) ) : ?>
          <a href="<?php echo niptonline_page_href( 'faktakollen' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Faktasjekken</a>
          <?php endif; ?>
          <?php if ( niptonline_has_page( 'var-analyseras-ditt-prov' ) ) : ?>
          <a href="<?php echo niptonline_page_href( 'var-analyseras-ditt-prov' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Hvor analyseres prøven din?</a>
          <?php endif; ?>
          <a href="<?php echo niptonline_page_href( 'vanliga-fragor' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Vanlige spørsmål</a>
        </div>
      </div>

      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Om oss</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="<?php echo niptonline_page_href( 'om-oss' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Om oss</a>
          <a href="<?php echo niptonline_page_href( 'cookie-policy' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Informasjonskapsler</a>
          <a href="<?php echo niptonline_page_href( 'om-nipt' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Om NIPT</a>
          <a href="<?php echo niptonline_page_href( 'integritetspolicy' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Personvernerklæring</a>
          <a href="<?php echo niptonline_page_href( 'kopvillkor' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Vilkår</a>
        </div>
      </div>

      <div>
        <div class="eyebrow" style="color:rgba(255,255,255,0.4);margin-bottom:16px;">Kontakt</div>
        <div style="display:flex;flex-direction:column;gap:11px;">
          <a href="<?php echo niptonline_page_href( 'kontakt' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Kontakt</a>
          <?php /* NO-SJEKK: norsk e-postadress? info@niptonline.no finns inte än. */ ?>
          <a href="mailto:info@niptonline.se" style="font-size:13px;color:rgba(255,255,255,0.75);">info@niptonline.se</a>
          <a href="<?php echo niptonline_page_href( 'patientportalen' ); ?>" style="font-size:13px;color:rgba(255,255,255,0.75);">Pasientportalen</a>
          <p style="font-size:12px;line-height:1.6;color:rgba(255,255,255,0.5);margin:0;font-style:italic;">Obs! Har du bestilt NIPT og trenger å komme i kontakt med oss, gjør du det enklest via pasientportalen. Der kan du skrive direkte til din ansvarlige lege.</p>
        </div>
      </div>
    </div>

    <div class="wrap" style="margin-top:48px;padding-top:20px;border-top:1px solid rgba(255,255,255,0.1);">
      <p style="font-size:12px;line-height:1.6;color:rgba(255,255,255,0.55);margin:0 0 8px;">NiptOnline er en del av Galenius Health AB, som er registrert som helsetjenesteyter hos Inspektionen för vård och omsorg (IVO) i Sverige.</p>
      <p style="font-size:12px;color:rgba(255,255,255,0.4);">© 2026 niptonline.no. Alle rettigheter forbeholdt.</p>
    </div>
  </footer>


</div>
<?php wp_footer(); ?>
</body>
</html>
