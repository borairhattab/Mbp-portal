<?php get_header(); ?>
<?php
$a_style  = 'color:var(--rose-deep);text-decoration:underline;font-weight:600;';
$link     = function ( $path, $text ) use ( $a_style ) {
    return '<a href="' . esc_url( home_url( $path ) ) . '" style="' . $a_style . '">' . $text . '</a>';
};
$steder   = (int) niptonline_n_total();
$orter    = (int) niptonline_n_orter();

$groups = [

  [ 'title' => 'NIPT i Sverige for norske kvinner', 'id' => 'nipt-i-sverige', 'items' => [
    [ 'q' => 'Er det lov for norske kvinner å ta NIPT i Sverige?',
      'a' => 'Ja. Du kan ta testen hos en svensk helsetjenesteyter, etter svensk lovgivning. <a href="https://eur-lex.europa.eu/legal-content/SV/TXT/?uri=CELEX:32011L0024" target="_blank" rel="noopener" style="' . $a_style . '">EUs pasientrettighetsdirektiv</a>, som også gjelder i Norge, gir deg rett til å søke helsehjelp i et annet EØS-land. Da er det reglene i behandlingslandet, altså Sverige, som gjelder.' ],
    [ 'q' => 'Hvorfor kan jeg ikke få utvidet NIPT i Norge?',
      'a' => 'I Norge er NIPT til gravide flest godkjent for trisomi 13, 18 og 21. Utvidet NIPT med analyse av kjønnskromosomer, kjønnsbestemmelse og mikrodelesjonene i prøvepakkene våre er ikke tillatt som tilbud til gravide flest i Norge.' ],
    [ 'q' => 'Hva får jeg vite hos dere som jeg ikke får vite i Norge?',
      'a' => 'Kjønnskromosomavvik, som Turners og Klinefelters syndrom (Standard og Pro), barnets kjønn (alle pakker), og i Pro også trisomi 9, 16 og 22 samt 92 mikrodelesjonssyndromer. Ved tvillingsvangerskap inngår ikke kjønnskromosomavvik. ' . $link( '/om-oss/#mer-informasjon', 'Les mer' ) . '.' ],
    [ 'q' => 'Kan jeg ta prøven i Norge med prøvesettet fra dere?',
      'a' => 'Nei, ikke hvis du vil ha utvidet NIPT. Blodprøven må tas hos en klinikk i Sverige. Vi samarbeider dessverre ikke med noen klinikk i Norge. Bruker du prøvesettet vårt til å ta prøven i Norge, kan vi etter gjeldende regelverk ikke tilby analyse utover trisomi 21, 18 og 13.' ],
    [ 'q' => 'Hvor tar jeg blodprøven?',
      'a' => 'På en klinikk i Sverige som du velger selv. I Strömstad tar vi prøver kun på mandager, og det finnes også prøvetakingssteder mange andre steder i Sverige. Noen klinikker har drop-in, andre krever timebestilling, så sjekk dette før du reiser. ' . $link( '/har-finns-vi/', 'Her finner du oss' ) . '.' ],
    [ 'q' => 'Hvordan får jeg prøvesettet?',
      'a' => 'Velger du Strömstad, ligger prøvesettet klart for deg på klinikken. Velger du en annen klinikk, får du det sendt gratis hjem til Norge. Husk å ta det med til prøvetakingen i Sverige.' ],
    [ 'q' => 'Hvordan kommer prøven til laboratoriet?',
      'a' => 'Etter prøvetakingen leverer du selv prøven hos et PostNord-ombud i Sverige før du reiser hjem. Fraktseddelen er allerede betalt, og prøven går direkte til laboratoriet i Gøteborg.' ],
    [ 'q' => 'Får jeg oppfølging hvis svaret er avvikende?',
      'a' => 'Ja. Din ansvarlige lege går gjennom svaret med deg i et digitalt videomøte og støtter deg til neste steg i kontakten med helsetjenesten der du bor. Prøvesvaret finner du i pasientportalen, så du kan ta det med deg dit.' ],
    [ 'q' => 'Må jeg fortelle jordmoren at jeg har tatt NIPT?',
      'a' => 'Du bestemmer selv, men det er en god idé. Jordmor eller fastlege har nytte av informasjonen videre i svangerskapet, særlig hvis resultatet viser økt sannsynlighet.' ],
  ] ],

  [ 'title' => 'Om testen', 'items' => [
    [ 'q' => 'Hva er NIPT?',
      'a' => 'NIPT (Non-Invasive Prenatal Testing) er en blodprøve som analyserer fritt føtalt DNA i den gravides blod for å vurdere sannsynligheten for visse kromosomavvik hos fosteret.' ],
    [ 'q' => 'Er NIPT en diagnostisk test?',
      'a' => 'Nei, NIPT er en screeningtest, ikke en diagnostisk test. Den erstatter ikke medisinsk rådgivning, diagnose, ultralyd eller behandling. Ved økt sannsynlighet bør svaret bekreftes med en diagnostisk prøve.' ],
    [ 'q' => 'Hva er forskjellen på prøvepakkene?',
      'a' => 'Basic dekker de tre vanligste trisomiene. Standard legger til kjønnskromosomavvik. Pro er den mest omfattende analysen, med flere kromosomavvik og mikrodelesjonssyndromer. Venter du tvillinger, velger du Twins Basic eller Twins Pro. ' . $link( '/jamfor-provpaket/', 'Sammenlign prøvepakkene' ) . '.' ],
  ] ],

  [ 'title' => 'Prøvetaking, betaling og levering', 'items' => [
    [ 'q' => 'Hvordan betaler jeg for testen?',
      'a' => 'Du betaler direkte når du bestiller, med kort eller Klarna.' ],
    [ 'q' => 'Hva inneholder prøvesettet?',
      'a' => 'Alt du trenger til besøket hos klinikken, inkludert en forhåndsbetalt fraktseddel for å sende inn prøven.' ],
    [ 'q' => 'Hvordan foregår prøvetakingen?',
      'a' => 'En vanlig blodprøve fra armen, tatt av helsepersonell på klinikken du har valgt i Sverige, fra svangerskapsuke 10+0.' ],
    [ 'q' => 'Hvor analyseres prøven?',
      'a' => 'Hos samarbeidspartneren vår Life Genomics i Gøteborg — Sveriges eneste privateide akkrediterte NIPT-laboratorium, akkreditert av Swedac etter ISO 15189.' ],
    [ 'q' => 'Hvor kan man ta prøven?',
      'a' => 'På over ' . $steder . ' prøvetakingssteder på over ' . $orter . ' steder i hele Sverige. ' . $link( '/har-finns-vi/', 'Finn en klinikk' ) . '.' ],
  ] ],

  [ 'title' => 'Pris', 'items' => [
    [ 'q' => 'Hva koster NIPT?',
      'a' => 'Fra 5 290 NOK: Basic 5 290 NOK, Standard 5 990 NOK og Pro 7 490 NOK. Tvillingpakkene koster 5 290 NOK (Twins Basic) og 7 490 NOK (Twins Pro). Prøvesett, blodprøvetaking, frakt av prøven til laboratoriet, analyse og prøvesvar via lege er inkludert. ' . $link( '/nipt-pris/', 'Se alle priser' ) . '.' ],
    [ 'q' => 'Tilkommer det noen avgifter utover prisen?',
      'a' => 'Prøvesettet sendes gratis hjem til deg i Norge hvis du velger en annen klinikk enn Strömstad. I Strömstad ligger det klart for deg på klinikken. Du betaler ingenting på prøvetakingsstedet. Reisen til Sverige dekker du selv, og ultralyd er ikke inkludert.' ],
    [ 'q' => 'Kan man få NIPT gratis i Norge?',
      'a' => 'Det offentlige tilbyr gratis NIPT for trisomi 13, 18 og 21 til dem som er 35 år eller eldre ved termin, eller som har en annen indikasjon. Alle gravide får tilbud om gratis tidlig ultralyd i uke 11–14. Spør jordmor eller fastlege om hva som gjelder for deg.' ],
    [ 'q' => 'Kan jeg dele opp betalingen?',
      'a' => 'Du betaler når du bestiller, og kan da dele opp betalingen med Klarna.' ],
    [ 'q' => 'Er ultralyd inkludert i prisen?',
      'a' => 'Nei. Ultralyd er en egen undersøkelse i svangerskapsomsorgen. En tidlig ultralyd anbefales før NIPT for å fastslå svangerskapsuke og antall fostre, men det er ikke et krav. Oppgi i bestillingen det du vet om svangerskapsuke og eventuelle tvillinger, så har legen din det grunnlaget. NIPT erstatter ikke de vanlige ultralydundersøkelsene.' ],
  ] ],

  [ 'title' => 'Etter at du har fått svaret', 'items' => [
    [ 'q' => 'Hva skjer hvis testen viser økt sannsynlighet?',
      'a' => esc_html( niptonline_text_avvikande_svar() ) ],
    [ 'id' => 'efter-provsvaret-vad-hander-sen', 'q' => 'Hva skjer hvis svaret viser lav risiko?',
      'a' => 'Det er det vanligste utfallet. Da trenger du ikke å gjøre noe mer — du fortsetter i den vanlige svangerskapsomsorgen.' ],
    [ 'q' => 'Kan jeg stole på svaret?',
      'a' => 'NIPT har svært høy treffsikkerhet — over 99 % for de vanligste trisomiene, med svært få falske positive svar. Det er likevel alltid et screeningresultat, ikke en endelig diagnose.' ],
    [ 'q' => 'Hvor lang tid tar det før jeg får svar?',
      'a' => 'Vanligvis 6–10 virkedager fra blodprøven er tatt. Deretter finner du svaret i pasientportalen. Det kan ta lengre tid hvis føtal fraksjon er for lav (da kan det trengs en ny blodprøve), ved tvillingsvangerskap, eller på grunn av transporttiden til laboratoriet i Gøteborg.' ],
  ] ],

  [ 'title' => 'Slik fungerer NIPT', 'items' => [
    [ 'q' => 'Hvordan fungerer NIPT?',
      'a' => 'Under svangerskapet inneholder morens blod korte DNA-biter fra fosteret og morkaken. NIPT analyserer dette DNA-et for å vurdere sannsynligheten for Downs syndrom (trisomi 21) og andre kromosomavvik, som Edwards syndrom (trisomi 18) og Pataus syndrom (trisomi 13). Før blodprøven bør det gjøres en ultralyd for å fastslå svangerskapsuke og antall fostre.' ],
    [ 'id' => 'hur-sakert-ar-nipt', 'q' => 'Hvor sikker er NIPT?',
      'a' => 'NIPT oppdager 99 % av tilfellene av Downs syndrom, og påvisningen for Edwards og Pataus syndrom er tilsvarende. Det er bare en vanlig blodprøve fra armen, uten risiko for fosteret eller svangerskapet. Life Genomics oppgir svært høy spesifisitet (over 99,9 %), og dermed færre falske prøvesvar enn enkelte andre NIPT-merker. NIPT stiller ikke en diagnose — et avvikende svar bekreftes alltid med en diagnostisk prøve.' ],
    [ 'q' => 'Er det forskjell på ulike NIPT-tester?',
      'a' => 'Ja, det finnes flere merker av NIPT med ulik spesifisitet og sensitivitet. Ikke alle tilbyr kjønnskromosomavvik, mikrodelesjoner eller måling av føtal fraksjon, noe som skiller merkene betydelig.' ],
    [ 'q' => 'Hva er føtal fraksjon?',
      'a' => 'Føtal fraksjon er andelen av fosterets DNA i forhold til kvinnens DNA i blodprøven. Den øker vanligvis gjennom svangerskapet og påvirkes av blant annet infeksjon, kroppsvekt og biologiske forskjeller. Life Genomics har kvalitetskontroller for føtal fraksjon for å sikre at det er nok foster-DNA til et pålitelig resultat. Ikke alle NIPT-merker måler føtal fraksjon, noe som kan gi feil resultater basert bare på morens eget DNA.' ],
    [ 'q' => 'Hvordan ser prøvesvaret ut?',
      'a' => 'De fleste får et resultat med «lav risiko for trisomi» og en risikoverdi, for eksempel 1/10 000, som tolkes som svært lav sannsynlighet for Downs, Pataus eller Edwards syndrom. Ved et avvikende resultat hjelper din ansvarlige lege deg med å tolke det.' ],
    [ 'q' => 'Hvor lenge lagres blodet mitt?',
      'a' => 'Henvisningen ved NIPT-prøvetaking kan inneholde et valg om å lagre blod for kvalitetssikring. Life Genomics garanterer at det ikke skjer forskning eller utvikling på innsamlet blod. Det meste av overskuddsblodet destrueres uansett, og alt destrueres etter at rapporten er gitt hvis lagring ikke er godkjent.' ],
  ] ],

  [ 'title' => 'Hvem kan ta NIPT, og når?', 'items' => [
    [ 'id' => 'fran-vilken-vecka-kan-man-ta-nipt', 'q' => 'Fra hvilken uke kan man ta NIPT?',
      'a' => 'Fra fullført svangerskapsuke 10 (10+0) og deretter gjennom resten av svangerskapet. Grunnen er den føtale fraksjonen, som vanligvis først når et tilstrekkelig nivå rundt 10+0. Får du prøvesettet sendt hjem, bør du bestille noen dager før du vil ta prøven, siden posttiden kommer i tillegg.' ],
    [ 'q' => 'Kan alle ta NIPT?',
      'a' => 'Fra uke 10+0 kan i prinsippet alle gravide ta NIPT. Unntak: trillinger eller flere, hvis ett tvillingfoster dør, blodoverføring siste året, donert organ eller stamceller, aktiv kreft, eller hvis en av foreldrene har et kromosomavvik. Ved pågående infeksjon bør du vente til du er frisk.' ],
    [ 'q' => 'Når passer det ikke med NIPT?',
      'a' => 'NIPT kan ikke utføres ved: svangerskapsuke under 10+0, svangerskap med 3 eller flere fostre, vanishing twin syndrome (kan godkjennes hvis utviklingsstansen skjedde før uke 8 og det har gått minst 8 uker), blodoverføring med hvite blodceller siste året, cellulær immunterapi med eksogent DNA hvis det har gått mindre enn 4 uker, stamcellebehandling, benmargs- eller organtransplantasjon, aktiv kreftsykdom, eller hvis en av foreldrene har en unormal karyotype. Testens pålitelighet kan bli lavere ved høy BMI.' ],
    [ 'q' => 'Kan man ta NIPT ved tvillingsvangerskap?',
      'a' => 'Ja. Vi har to egne prøvepakker for tvillinger, Twins Basic og Twins Pro, som begge analyserer trisomi 13, 18 og 21. To ting er annerledes enn ved ett foster: kjønnskromosomavvik kan ikke analyseres, og kjønnet kan bare oppgis som «bare jenter» eller «minst én gutt». Mikrodelesjonen 22q11.2 (DiGeorges syndrom) er med i Twins Pro. ' . ( niptonline_has_page( 'nipt-tvillingar' ) ? $link( '/nipt-tvillingar/', 'Les mer om NIPT ved tvillinger' ) . '.' : '' ) ],
    [ 'q' => 'Kan IVF påvirke NIPT?',
      'a' => 'Laboratoriet må vite om det er gjort IVF, særlig ved donert egg, siden det da er mer DNA involvert. Sikkerheten og kvaliteten på resultatet påvirkes ikke.' ],
    [ 'q' => 'Kan jeg ta NIPT hvis jeg er blitt gravid med eggdonasjon?',
      'a' => 'Ja, svangerskap med donerte egg kan analyseres med NIPT. Det er viktig at opplysningen står i henvisningen, slik at Life Genomics kan tilpasse analysen.' ],
    [ 'id' => 'spelar-aldern-roll-for-nipt', 'q' => 'Spiller alder noen rolle for treffsikkerheten?',
      'a' => 'Sannsynligheten for de fleste kromosomavvik øker med den gravides alder, men treffsikkerheten til NIPT er i hovedsak den samme uansett alder. Det som varierer, er utgangspunktet — et avvikende svar betyr statistisk litt forskjellige ting avhengig av alder.' ],
    [ 'id' => 'behover-jag-remiss-for-nipt', 'q' => 'Trenger jeg henvisning?',
      'a' => 'Nei. Du bestiller NIPT selv direkte hos oss — du trenger ingen henvisning fra lege eller jordmor. Gå likevel til de vanlige kontrollene; NIPT erstatter ikke svangerskapsomsorgen, men er et tillegg du velger selv.' ],
    [ 'q' => 'Hvordan går jeg frem hvis jeg vil ta NIPT?',
      'a' => 'Bestill hos Nipt Online og velg klinikk i Sverige. ' . $link( '/sa-gar-det-till/', 'Slik går det til' ) . '.' ],
    [ 'q' => 'Hva bør man tenke på før man tar NIPT?',
      'a' => 'Det er opp til deg om du vil ta testen. Valget kan vekke vanskelige følelser og etiske spørsmål om hva man gjør hvis svaret ikke blir som man håper.' ],
  ] ],

  [ 'title' => 'Hva NIPT kan vise', 'items' => [
    [ 'q' => 'Hva kan man oppdage med NIPT?',
      'a' => 'NIPT vurderer sannsynligheten for trisomi 13, 18 og 21 (Pataus, Edwards og Downs syndrom). Med Standard og Pro vurderes også kjønnskromosomavvik, som Turners og Klinefelters syndrom, og du kan få vite barnets kjønn. Pro omfatter i tillegg trisomi 9, 16 og 22 samt mikrodelesjoner.' ],
    [ 'q' => 'Kan NIPT analysere mikrodelesjoner?',
      'a' => 'Ja. Vi analyserer 92 ulike mikrodelesjons- og mikroduplikasjonssyndromer, inkludert 22q11.2 (DiGeorges syndrom). Velg da Pro-pakken.' ],
    [ 'id' => 'kan-nipt-visa-barnets-kon-2', 'q' => 'Kan NIPT vise barnets kjønn?',
      'a' => 'Ja. NIPT kan påvise om det finnes Y-kromosom-materiale i prøven, fra samme tidspunkt som de andre resultatene (10+0). Kjønnsbestemmelse er et gratis tilvalg i alle pakkene. Ved tvillingsvangerskap kan svaret bare oppgis som «bare jenter» eller «minst én gutt». ' . $link( '/nipt-barnets-kon/', 'Les mer' ) . '.' ],
    [ 'q' => 'Kan man se sannsynligheten for ADHD med NIPT?',
      'a' => 'Nei, testen er ikke laget for å oppdage ADHD.' ],
    [ 'q' => 'Hva er trisomi?',
      'a' => 'Trisomi betyr at det er tre i stedet for to kopier av et kromosom. Trisomi 21 (Downs syndrom) er den vanligste. Mindre vanlige er trisomi 13 (Pataus syndrom) og trisomi 18 (Edwards syndrom), som begge gir alvorlig utviklingshemming og misdannelser.' ],
    [ 'q' => 'Hva er Downs syndrom?',
      'a' => 'Downs syndrom (trisomi 21) innebærer tre eksemplarer av kromosom 21 i stedet for to, noe som gir utviklingshemming i ulik grad, fra lett til alvorlig. Det er det vanligste kromosomavviket. Sannsynligheten øker med morens alder: ved 35 år cirka 1/240, ved 40 år cirka 1/52.' ],
    [ 'q' => 'Hva er Edwards syndrom?',
      'a' => 'Edwards syndrom (trisomi 18) er et sjeldent kromosomavvik med et ekstra kromosom 18, som ofte fører til spontanabort. Nyfødte har ofte alvorlige medisinske utfordringer og forkortet levetid. Det anslås at cirka 1 av 5 000 nyfødte rammes.' ],
    [ 'q' => 'Hva er Pataus syndrom?',
      'a' => 'Pataus syndrom (trisomi 13) er et sjeldent kromosomavvik med tre eksemplarer av kromosom 13 i stedet for to. Det fører ofte til spontanabort, alvorlige hjertefeil og andre medisinske utfordringer. Det er sjelden å overleve det første året. Det anslås at cirka 1 av 16 000 nyfødte rammes.' ],
  ] ],

  [ 'title' => 'Fosterdiagnostikk og oppfølging', 'items' => [
    [ 'id' => 'fosterdiagnostik-i-sverige', 'q' => 'Hvilke fosterundersøkelser finnes i Norge?',
      'a' => 'Alle gravide får tilbud om tidlig ultralyd i uke 11–14 og ultralyd rundt uke 18. NIPT for trisomi 13, 18 og 21 er gratis for dem som er 35 år eller eldre ved termin, eller har en annen indikasjon. Morkakeprøve og fostervannsprøve er diagnostiske prøver som brukes for å bekrefte et funn.' ],
    [ 'id' => 'nipt-eller-fostervattenprov', 'q' => 'NIPT eller fostervannsprøve og morkakeprøve — hvordan henger de sammen?',
      'a' => 'NIPT er screening — en blodprøve uten risiko for svangerskapet, som gir en vurdering av sannsynlighet. Morkakeprøve (CVS, fra uke 11) og fostervannsprøve (amniocentese, fra uke 15) er diagnostikk — de gir et sikkert svar, men er inngrep med en liten, men reell risiko for spontanabort. Du starter med NIPT, og er resultatet avvikende, bekreftes eller avkreftes funnet med en diagnostisk prøve.' ],
    [ 'q' => 'Hva er invasiv prøvetaking?',
      'a' => 'Invasiv prøvetaking betyr vanligvis fostervannsprøve eller morkakeprøve. Ved fostervannsprøve stikkes en nål inn i livmoren gjennom magen for å hente ut vann med celler fra fosteret. Morkakeprøve fungerer på tilsvarende måte. Begge gir økt risiko for spontanabort (0,5–1 %) og bør derfor ikke være førstevalget, men tas etter et avvikende NIPT-svar.' ],
    [ 'q' => 'Når anbefales invasiv fosterdiagnostikk?',
      'a' => 'Viser NIPT høy sannsynlighet for et avvik, anbefales invasiv prøvetaking for å få et sikkert svar. Det kan forekomme trisomi-mosaikk (en blanding av normale og avvikende celler), som kan gi et falskt positivt NIPT-svar selv om fosteret er friskt. I omtrent 8 av 10 tilfeller viser svaret seg å stemme med den invasive prøven — andelen varierer blant annet med alder.' ],
    [ 'id' => 'genetisk-vagledning-vid-nipt', 'q' => 'Hva er genetisk veiledning, og når trengs det?',
      'a' => 'Genetisk veiledning er samtaler med en spesialisert rådgiver eller lege som hjelper deg å forstå hva et prøvesvar betyr, både før og etter en test. Hvis resultatet ditt er avvikende, går din ansvarlige lege hos oss gjennom det med deg i et digitalt videomøte og støtter deg videre til helsetjenesten der du bor. Du kan alltid nå legen din via meldingsfunksjonen i pasientportalen.' ],
    [ 'id' => 'orolig-infor-fostertest', 'q' => 'Er du urolig for fostertesten?',
      'a' => 'Prøvetakingen er enkel — en vanlig blodprøve uten risiko for svangerskapet. De aller fleste får et tydelig svar med lav risiko. Et avvikende svar er ikke en diagnose, bare et tegn som bør undersøkes videre. Du velger selv hva du vil vite, og jordmoren din kan gi støtte uansett hva testen viser.' ],
    [ 'id' => 'myter-om-nipt', 'q' => 'Myter om NIPT — hva stemmer, og hva stemmer ikke?',
      'a' => '«NIPT gir et hundre prosent sikkert svar» — nei, det er en screeningtest, ikke en diagnose. «NIPT finner alle genetiske tilstander» — nei, testen ser etter et bestemt utvalg. «Man må ha henvisning» — nei, du bestiller selv hos oss. «NIPT er et inngrep med risiko» — nei, det er en vanlig blodprøve uten risiko for spontanabort. «Det tar flere uker å få svar» — nei, du får svar innen 6–10 virkedager.' ],
  ] ],

  [ 'title' => 'Kromosomavvik — bakgrunn og støtte', 'items' => [
    [ 'q' => 'Hvordan oppstår Downs syndrom?',
      'a' => 'Downs syndrom skyldes et ekstra kromosom 21, som vanligvis kommer fra morens eggcelle. Med økende alder øker sannsynligheten for feilfordeling når eggcellene dannes. Det er ikke helt kjent hvorfor, men Downs syndrom har vært en del av menneskets natur i alle samfunn og til alle tider.' ],
    [ 'q' => 'Påvirker morens alder sannsynligheten for kromosomavvik?',
      'a' => 'Ja, sannsynligheten øker tydelig med alderen. Ved 35 år er den cirka 1/240 for Downs syndrom, ved 40 år cirka 1/52. Likevel fødes de fleste barn med Downs syndrom av unge mødre, fordi flertallet av mødre er unge.' ],
    [ 'q' => 'Er kromosomavvik arvelige?',
      'a' => 'Det kommer an på hvilket avvik det gjelder og slektskapet. Snakk med fastlegen din, som kan henvise deg til genetisk veiledning.' ],
    [ 'q' => 'Kan spontanabort skyldes kromosomavvik?',
      'a' => 'Ja, et kromosomavvik hos fosteret er en av de vanligste årsakene til spontanabort. Et enkelt tilfelle utredes vanligvis ikke, siden det vanligste er at neste svangerskap går fint. Ved gjentatte spontanaborter gjøres det utredning.' ],
    [ 'q' => 'Øker stress i svangerskapet sannsynligheten for kromosomavvik?',
      'a' => 'Nei, forskningen viser ingen sammenheng mellom stress eller depresjon i svangerskapet og kromosomavvik.' ],
    [ 'q' => 'Finnes det mat som påvirker sannsynligheten for kromosomavvik?',
      'a' => 'Nei, forskningen viser ingen sammenheng mellom kosthold i svangerskapet og kromosomavvik.' ],
    [ 'q' => 'Hvilken støtte får man etter NIPT?',
      'a' => 'Et avvikende NIPT-svar kan vekke uro og spørsmål. Du kan få tilbud om fostervannsprøve eller morkakeprøve for å få svaret bekreftet, og det er du som bestemmer om prøven skal tas. Jordmoren kan gi støtte og informasjon om funksjonsnedsettelser og hjelpetilbud. Pasientforeninger kan fortelle om livet med kromosomavvik.' ],
    [ 'q' => 'Kan man møte en familie med et barn som har Downs syndrom?',
      'a' => 'Det finnes norske foreninger for familier der noen har Downs syndrom. Jordmoren din kan hjelpe deg å komme i kontakt med dem.' ],
    [ 'q' => 'Hvordan forbereder jeg meg på å ta imot et barn med et kromosomavvik?',
      'a' => 'En slik beskjed kan vekke mange følelser. Norske foreninger for Downs syndrom og andre tilstander har mye kunnskap og kan støtte kommende foreldre. Jordmoren din kan vise vei.' ],
  ] ],

];
?>

<!-- HERO -->
  <section style="padding:40px 0 50px;text-align:center;">
    <div class="wrap" style="max-width:680px;margin:0 auto;">
      <div class="eyebrow hero-anim-1" style="justify-content:center;display:flex;margin-bottom:20px;">Vanlige spørsmål</div>
      <h1 class="display-h hero-anim-2" style="font-size:44px;line-height:1.15;letter-spacing:-0.01em;">
        Det du lurer på, samlet
      </h1>
      <p class="hero-anim-3" style="margin-top:20px;font-size:17px;line-height:1.6;">
        Finner du ikke svaret du leter etter? Ta kontakt, så hjelper vi deg.
      </p>
    </div>
  </section>

  <!-- FAQ GROUPS -->
  <section style="padding:0 0 90px;">
    <div class="wrap" style="max-width:760px;">
      <?php foreach ( $groups as $g ) : ?>
        <div<?php echo ! empty( $g['id'] ) ? ' id="' . esc_attr( $g['id'] ) . '"' : ''; ?> style="margin-bottom:44px;">
          <div class="eyebrow reveal" style="margin-bottom:8px;"><?php echo esc_html( $g['title'] ); ?></div>
          <div class="reveal">
          <?php foreach ( $g['items'] as $it ) : ?>
          <div class="faq-item"<?php echo ! empty( $it['id'] ) ? ' id="' . esc_attr( $it['id'] ) . '"' : ''; ?>>
            <div class="faq-q" style="display:flex;align-items:center;justify-content:space-between;padding:22px 2px;cursor:pointer;">
              <h3 style="font-size:16px;font-family:var(--font-sans);font-weight:600;color:var(--ink);margin:0;padding-right:20px;"><?php echo esc_html( $it['q'] ); ?></h3>
              <svg class="faq-chevron" width="18" height="18" viewBox="0 0 24 24" fill="none" style="flex-shrink:0;"><path d="M6 9L12 15L18 9" stroke="var(--body-text)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
            </div>
            <p class="faq-a" style="display:none;padding:0 2px 24px;font-size:14px;line-height:1.6;max-width:640px;color:var(--body-text);"><?php echo wp_kses_post( $it['a'] ); ?></p>
          </div>
          <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- CTA -->
  <section style="background:var(--rose-deep);padding:90px 0;">
    <div class="wrap" style="text-align:center;max-width:600px;margin:0 auto;">
      <div class="eyebrow" style="color:var(--rose-pale);margin-bottom:18px;justify-content:center;display:flex;">Klar?</div>
      <h2 class="heading-lg" style="font-size:32px;line-height:1.2;color:var(--white);">Bestill NIPT i dag</h2>
      <p style="margin-top:18px;font-size:16px;line-height:1.6;color:rgba(255,255,255,0.82);">Trygt, enkelt og pålitelig — hele veien til svaret.</p>
      <a href="<?php echo esc_url( home_url( '/' ) ); ?>#priser" class="pill-btn pill-white" style="margin-top:30px;">Se prøvepakker og priser</a>
    </div>
  </section>
<script>
  document.querySelectorAll('.faq-item').forEach(function(item) {
    var q = item.querySelector('.faq-q');
    q.addEventListener('click', function() {
      var isOpen = item.classList.contains('open');
      document.querySelectorAll('.faq-item.open').forEach(function(o) {
        if (o !== item) o.classList.remove('open');
      });
      item.classList.toggle('open', !isOpen);
    });
  });
</script>

<?php get_footer(); ?>
