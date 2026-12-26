<?php get_header(); ?>

<!-- HERO -->
  <section style="padding:40px 0 30px;text-align:center;">
    <div class="wrap" style="max-width:700px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Integritet</div>
      <h1 class="display-h hero-anim-2" style="font-size:40px;line-height:1.15;letter-spacing:-0.01em;">
        Integritetspolicy
      </h1>
      <p class="hero-anim-3" style="margin-top:18px;font-size:16px;line-height:1.6;">
        Så behandlar vi dina personuppgifter när du använder niptonline.se.
      </p>
    </div>
  </section>

  <!-- INNEHÅLL -->
  <section style="padding:0 0 90px;">
    <div class="wrap" style="max-width:720px;margin:0 auto;font-size:15px;line-height:1.7;color:var(--body-text);">

      <p style="margin-bottom:32px;"><em>Senast uppdaterad: 2026-10-28</em></p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">1. Vem är personuppgiftsansvarig?</h2>
      <p style="margin-bottom:14px;">
        <strong>Galenius Health AB</strong> (org.nr 559522-9054) driver niptonline.se och är personuppgiftsansvarig för behandlingen av dina personuppgifter när du beställer eller genomför en NIPT-undersökning. Vi hanterar all information i enlighet med Dataskyddsförordningen (GDPR), Patientdatalagen (2008:355), Patientsäkerhetslagen (2010:659) samt övrig tillämplig svensk lagstiftning. Har du frågor om hur vi hanterar dina uppgifter, kontakta oss på <a href="mailto:info@niptonline.se">info@niptonline.se</a>.
      </p>
      <p style="margin-bottom:28px;">
        Vi har utsett ett dataskyddsombud som arbetar med frågor om vår efterlevnad av dataskyddsreglerna. Du når dataskyddsombudet på <a href="mailto:dpo@niptonline.se">dpo@niptonline.se</a>.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">2. Vilka uppgifter samlar vi in?</h2>
      <p style="margin-bottom:10px;">Beroende på hur du använder tjänsten samlar vi in:</p>
      <ul style="margin:0 0 28px;padding-left:20px;">
        <li style="margin-bottom:8px;"><strong>Kontaktuppgifter:</strong> namn, e-postadress, telefonnummer, leveransadress.</li>
        <li style="margin-bottom:8px;"><strong>Personnummer</strong> — krävs för korrekt provsvar och journalföring.</li>
        <li style="margin-bottom:8px;"><strong>Hälsouppgifter</strong> — dina svar i hälsodeklarationen (t.ex. graviditetsvecka, tidigare graviditeter, relevant sjukdomshistorik) samt resultatet av din NIPT-analys.</li>
        <li style="margin-bottom:8px;"><strong>Betalningsuppgifter</strong> — kortuppgifter hanteras direkt av vår betalningsleverantör Stripe och lagras aldrig av oss (se punkt 4).</li>
        <li style="margin-bottom:8px;"><strong>Meddelanden</strong> du skickar till oss via patientportalen, t.ex. frågor till ansvarig läkare.</li>
        <li style="margin-bottom:8px;"><strong>Enkätsvar</strong> — om du väljer att svara på vår enkät efter att du fått ditt provsvar: dina svar (betyg, valda alternativ och eventuella egna kommentarer) och datumet för svaret. Enkäten är frivillig och dina svar kopplas inte till din beställning. Vi noterar bara <em>att</em> du har besvarat enkäten, inte vad du svarat. Om du själv kryssar i att vi får visa ditt omdöme på webbplatsen sparar vi också den ålder du anger.</li>
        <li style="margin-bottom:8px;"><strong>Besök i patientportalen</strong> — tidpunkten för ditt senaste besök på din sida i patientportalen. Vi sparar bara den senaste tidpunkten, ingen historik över dina besök.</li>
        <li style="margin-bottom:8px;"><strong>Annonsuppgifter</strong> — om du kommer till oss via en Google Ads-annons och har godkänt cookies för marknadsföring: vilken annonskampanj, vilket annonssökord (det sökord vi valt för annonsen, inte vad du själv sökt på) och vilken sida du kom till, för ditt första och ditt senaste annonsklick, samt tidpunkten. Se punkt 3 och 7.</li>
        <li style="margin-bottom:0;"><strong>Tekniska uppgifter</strong> — anonym besöksstatistik: vilka sidor som besöks (via verktyget Umami) hur många gånger varje paket väljs i kassan (räknas på vår egen server som ett antal per timme, utan koppling till dig som person) samt vilka orter och provtagningsställen som visas eller väljs i kartan och listorna (via Umami, utan koppling till dig som person). Ingen cookie sätts för statistiken. Om du kommer till webbplatsen via en av våra annonser i Google sparar vi annonsens kampanjuppgifter (kampanj-ID, det sökord annonsen bygger på, matchningstyp och den sida du först kom till) tillfälligt i webbläsarens sessionslagring (sessionStorage) på din enhet och skickar dem till Umami, så att vi kan se vilka annonser och sökord som leder till besök. Uppgifterna innehåller inga personuppgifter och raderas automatiskt när du stänger fliken. Vi sparar annonsens sökord, aldrig vad du själv sökte efter. Statistiken kan inte kopplas till dig som person. Vi annonserar i Googles sökresultat (Google Ads). När du klickar på en av våra annonser lägger Google till ett annonsklicks-ID (gclid) i webbadressen. Det sparas — på din enhet i högst 90 dagar och tillsammans med din beställning — bara om du har godkänt cookies för marknadsföring. Vi rapporterar inga köp eller andra händelser tillbaka till Google. Ingen mätning sker på bekräftelsesidan efter köp. Övriga cookies styrs via vår cookiebanner, se vår <a href="<?php echo esc_url( home_url( '/cookie-policy/' ) ); ?>">cookiepolicy</a> för detaljer.</li>
      </ul>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">3. Varför behandlar vi dina uppgifter, och med vilket lagstöd?</h2>
      <ul style="margin:0 0 12px;padding-left:20px;">
        <li style="margin-bottom:8px;"><strong>Hantera och administrera din beställning</strong> (namn, kontaktuppgifter, leveransadress) — rättslig grund: <strong>fullgörande av avtal</strong>.</li>
        <li style="margin-bottom:8px;"><strong>Utfärda remiss, ta emot provsvar och föra journal enligt Patientdatalagen</strong> (personnummer, hälsodeklaration, provresultat) — rättslig grund: <strong>rättslig förpliktelse</strong> som vårdgivare. Ingen marknadsföringsbehandling sker utan ditt uttryckliga samtycke.</li>
        <li style="margin-bottom:8px;"><strong>Bokföring och skattelagstiftning</strong> (betalningshistorik) — rättslig grund: <strong>rättslig förpliktelse</strong>.</li>
        <li style="margin-bottom:8px;"><strong>Enkät för att utvärdera och förbättra tjänsten</strong> — när ditt provsvar levererats kan vår personal skicka dig ett mejl med en inbjudan till en frivillig enkät. Mejlet innehåller bara inbjudan. Dina svar sammanställs utan koppling till din beställning och ses bara av verksamhetens ägare. Rättslig grund: <strong>berättigat intresse</strong> att följa upp och förbättra kvaliteten på tjänsten.</li>
        <li style="margin-bottom:8px;"><strong>Visa ditt omdöme på webbplatsen</strong> — bara om du själv kryssar i att du godkänner det i enkäten. Då kan ditt svar på frågan ”Vad var bäst?” visas på niptonline.se tillsammans med din ålder, till exempel ”Kvinna, 40 år”, aldrig med namn eller något annat som pekar ut dig. Verksamhetens ägare läser och godkänner varje omdöme innan det visas. Rättslig grund: <strong>ditt uttryckliga samtycke</strong>, som du kan återkalla när som helst genom att mejla <a href="mailto:info@niptonline.se">info@niptonline.se</a>. Då tar vi bort omdömet från webbplatsen. Eftersom omdömet visas offentligt bör du inte skriva något du inte vill ska vara synligt för andra.</li>
        <li style="margin-bottom:8px;"><strong>Följa upp ditt ärende i patientportalen</strong> — vi sparar tidpunkten för ditt senaste besök på din sida så att vår personal kan se om du hunnit ta del av information, ditt provsvar eller enkäten innan vi eventuellt kontaktar dig. Tidpunkten ses bara av vår personal. Rättslig grund: <strong>berättigat intresse</strong> att kunna hantera och följa upp ärenden.</li>
        <li style="margin-bottom:8px;"><strong>Anonym besöksstatistik för att förbättra webbplatsen och utvärdera våra annonser</strong> — rättslig grund: <strong>berättigat intresse</strong>. Statistiken är aggregerad och kan inte kopplas till dig som person.</li>
        <li style="margin-bottom:8px;"><strong>Annonsklicks-ID från Google Ads (gclid, på iOS gbraid eller wbraid)</strong> — rättslig grund: <strong>ditt samtycke</strong> (cookies för marknadsföring). Du kan återkalla samtycket när som helst via cookieinställningarna.</li>
        <li style="margin-bottom:0;"><strong>Mäta resultatet av våra annonser (kampanj och sökord)</strong> — för att se vilka annonser som leder till beställningar sparar vi, kopplat till din beställning, de annonsuppgifter som beskrivs i punkt 2. Vi sparar inte vad du själv sökt på. Rättslig grund: <strong>ditt samtycke</strong> (cookies för marknadsföring), som du kan återkalla när som helst via cookieinställningarna. Uppgifterna ses bara av verksamhetens ägare och delas inte med någon annan. Godkänner du inte marknadsföringscookies sparas inget av detta.</li>
      </ul>
      <p style="margin-bottom:28px;">
        Personnummer och hälsouppgifter räknas som känsliga personuppgifter enligt GDPR artikel 9 och hanteras med extra skydd — se punkt 6.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">4. Vem delar vi dina uppgifter med?</h2>
      <p style="margin-bottom:10px;">Uppgifter delas endast vid behov, med två typer av mottagare:</p>
      <p style="margin-bottom:6px;"><strong>Personuppgiftsbiträden</strong> (agerar enbart på vår instruktion):</p>
      <ul style="margin:0 0 18px;padding-left:20px;">
        <li style="margin-bottom:8px;">Tekniska leverantörer (IT-system, journalföring, webbanalys),</li>
        <li style="margin-bottom:0;">Betalningsleverantörer (t.ex. Stripe).</li>
      </ul>
      <p style="margin-bottom:6px;"><strong>Gemensamt personuppgiftsansvariga</strong> (vi delar ansvaret för behandlingen tillsammans):</p>
      <ul style="margin:0 0 12px;padding-left:20px;">
        <li style="margin-bottom:0;">Laboratoriet som utför den medicinska analysen. För den delen av behandlingen är Galenius Health AB och laboratoriet gemensamt personuppgiftsansvariga enligt artikel 26 GDPR. Innan analysen påbörjas mailar laboratoriet ett eget samtyckesformulär till dig, separat från beställningen hos oss — analysen påbörjas inte förrän det är signerat. Samtycket beskriver ansvarsfördelningen mellan oss närmare, och laboratoriets egen integritetsinformation styr hur de i övrigt hanterar dina uppgifter under analysen. Du kan vända dig till oss eller till laboratoriet för att utöva dina rättigheter avseende denna behandling.</li>
      </ul>
      <p style="margin-bottom:28px;">
        All behandling sker under sekretess enligt dataskyddslagstiftningen.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">5. Överförs dina uppgifter utanför EU/EES?</h2>
      <p style="margin-bottom:28px;">
        Vissa av våra leverantörer kan behandla uppgifter i, eller överföra uppgifter till, länder utanför EU/EES. I dessa fall säkerställer vi att överföringen skyddas genom EU-kommissionens standardavtalsklausuler eller motsvarande skyddsåtgärder.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">6. Hur skyddar vi dina uppgifter?</h2>
      <p style="margin-bottom:28px;">
        Ditt personnummer och dina svar i hälsodeklarationen krypteras redan i kassan/portalen innan de sparas, och kan bara läsas av behörig personal. All trafik till webbplatsen sker krypterat (HTTPS), i linje med Socialstyrelsens och IVO:s krav. Kommunikation med laboratoriet sker via krypterade anslutningar och under personuppgiftsbiträdesavtal. Åtkomsten till känsliga uppgifter är begränsad till personal som behöver den för att utföra sitt arbete. Enkätsvar krypteras innan de sparas och kan bara läsas av verksamhetens ägare.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">7. Hur länge sparar vi dina uppgifter?</h2>
      <p style="margin-bottom:28px;">
        Vårddokumentation sparas enligt Patientdatalagen, normalt minst 10 år efter senaste anteckning. Övriga uppgifter (kontakt, beställningar) sparas endast så länge det krävs för ändamålet ovan eller enligt lag — bokföringsunderlag i sju år enligt bokföringslagen. Uppgifter som endast grundar sig på samtycke (t.ex. vissa cookies) sparas till dess du återkallar samtycket. Anonym besöksstatistik innehåller inget som identifierar dig och sparas hos Umami i högst sex månader. Annonsens kampanjuppgifter i webbläsarens sessionslagring raderas när du stänger fliken. Annonsklicks-ID (gclid) i din webbläsare sparas i högst 90 dagar. Annonsuppgifter som kopplats till din beställning (kampanj, sökord, landningssida) sparas i högst 24 månader och Googles annonsklicks-ID på beställningen i högst 90 dagar, och raderas därefter automatiskt; i din webbläsare sparas de i högst 90 dagar. Paketräknaren på vår egen server sparar endast antal per timme. Enkätsvar sparas så länge de behövs för att utvärdera och förbättra tjänsten. Ett omdöme som visas på webbplatsen visas tills du ber oss ta bort det eller tills vi själva tar bort det. Tidpunkten för ditt senaste besök i patientportalen sparas på din beställning och hanteras som övriga beställningsuppgifter.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">8. Dina rättigheter</h2>
      <p style="margin-bottom:10px;">Du har rätt att:</p>
      <ul style="margin:0 0 12px;padding-left:20px;">
        <li style="margin-bottom:8px;">få veta vilka uppgifter vi har om dig och begära ett registerutdrag,</li>
        <li style="margin-bottom:8px;">begära rättelse av felaktiga uppgifter,</li>
        <li style="margin-bottom:8px;">begära radering, i den mån vi inte är skyldiga att spara uppgifterna (t.ex. enligt patientdatalagen eller bokföringslagen),</li>
        <li style="margin-bottom:8px;">begära begränsning av behandlingen eller invända mot den,</li>
        <li style="margin-bottom:8px;">få ut dina uppgifter i ett maskinläsbart format (dataportabilitet), och</li>
        <li style="margin-bottom:0;">återkalla ett lämnat samtycke när som helst, utan att det påverkar behandling som redan skett.</li>
      </ul>
      <p style="margin-bottom:28px;">
        Eftersom enkätsvaren inte är kopplade till din beställning kan vi inte på egen hand hitta just dina svar. Vill du att ett enkätsvar eller ett omdöme på webbplatsen tas bort, mejla oss och beskriv det (till exempel vad du skrev och ungefär när), så tar vi bort det.
      </p>
      <p style="margin-bottom:28px;">
        Du har också rätt att lämna klagomål till <strong>Integritetsskyddsmyndigheten (IMY)</strong> om du anser att vi behandlar dina uppgifter felaktigt.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">9. Automatiserat beslutsfattande</h2>
      <p style="margin-bottom:28px;">
        Vi använder inget automatiserat beslutsfattande. Alla beslut som rör din undersökning och ditt provsvar fattas av vårdpersonal — provsvar bedöms alltid manuellt, och vid avvikande resultat erbjuds du alltid uppföljande rådgivning.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">10. Cookies</h2>
      <p style="margin-bottom:28px;">
        Läs mer om vilka cookies vi använder och hur du styr ditt samtycke i vår <a href="<?php echo esc_url( home_url( '/cookie-policy/' ) ); ?>">cookiepolicy</a>.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">11. Ändringar av policyn</h2>
      <p style="margin-bottom:28px;">
        Vi kan uppdatera den här policyn, exempelvis vid ändrad lagstiftning eller nya leverantörer. Väsentliga ändringar meddelas på webbplatsen. Datumet högst upp visar när policyn senast uppdaterades.
      </p>

      <h2 class="heading-lg" style="font-size:22px;margin-bottom:14px;">12. Kontakt</h2>
      <p style="margin-bottom:0;">
        Har du frågor om den här policyn eller vill utöva någon av dina rättigheter, kontakta oss på <a href="mailto:info@niptonline.se">info@niptonline.se</a> eller vårt dataskyddsombud på <a href="mailto:dpo@niptonline.se">dpo@niptonline.se</a>.
      </p>

    </div>
  </section>

<?php get_footer(); ?>
